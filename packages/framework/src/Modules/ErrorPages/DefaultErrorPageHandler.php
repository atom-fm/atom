<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages;

use Atom\Di\Exception\CircularDependencyException;
use Atom\Di\Exception\DependencyResolutionException;
use Atom\Di\Exception\ScopedDependencyException;
use Atom\Http\AccessFailure;
use Atom\Http\ErrorPageHandlerInterface;
use Atom\Http\HttpException;
use Atom\Http\HttpExceptionInterface;
use Atom\Http\HttpStatus;
use Atom\Http\MiddlewareRegistry;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Http\RequestIdOptions;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Modules\ErrorPages\Views\ErrorDiagnostics;
use Atom\Modules\ErrorPages\Views\ErrorPageView;
use Atom\Modules\ErrorPages\Views\ErrorSource;
use Atom\Modules\ErrorPages\Views\ErrorStyles;
use Atom\Modules\ErrorPages\Views\ErrorSummary;
use Atom\Modules\ErrorPages\Views\Layout;
use Atom\Page\PageRenderer;
use Atom\Router\MatchedRoute;
use Atom\Support\Paths;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Parser\ViewParseException;
use Atom\View\Render\ViewRenderException;
use Atom\View\Render\ViewRenderer;
use Psr\Log\LoggerInterface;
use Throwable;
use WeakMap;

final readonly class DefaultErrorPageHandler implements ErrorPageHandlerInterface
{
    /** @var WeakMap<Throwable, string> */
    private WeakMap $loggedIds;

    public function __construct(
        private ErrorPagesOptions $options,
        private ?LoggerInterface $logger = null,
        private ?InjectionContext $context = null,
        private ?RequestIdOptions $requestIds = null,
        private ?Paths $paths = null,
        private ?MiddlewareRegistry $middlewares = null
    ) {
        $this->loggedIds = new WeakMap();
    }

    public function forStatus(int $status, Request $request, array $headers = []): Response
    {
        [$title, $message] = $this->description($status);

        return $this->render(new ErrorPage(
            $status,
            $title,
            $message,
            null,
            $request,
            $headers
        ));
    }

    public function forException(Throwable $exception, Request $request): Response
    {
        $status = HttpException::statusFor($exception);

        $headers = $exception instanceof HttpExceptionInterface ? $exception->headers() : [];
        [$title, $message] = $this->description($status);
        if ($exception instanceof HttpExceptionInterface && trim($exception->getMessage()) !== "") {
            $message = $exception->getMessage();
        }

        $page = new ErrorPage(
            $status,
            $title,
            $message,
            $this->loggedIds[$exception] ?? $this->errorId(),
            $request,
            $headers,
            $exception
        );

        $this->log($page);

        return $this->render($page);
    }

    private function render(ErrorPage $page): Response
    {
        $response = (new Response())
            ->status($page->status)
            ->withHeaders($page->headers)
            ->header("Cache-Control", "no-store");

        $code = $response->headers()->get(AccessFailure::HEADER) ?? match (HttpStatus::tryFrom($page->status)) {
            HttpStatus::Unauthorized => AccessFailure::AuthenticationRequired->value,
            HttpStatus::Forbidden => AccessFailure::PermissionDenied->value,
            default => null,
        };
        if ($code !== null) {
            $response->header(AccessFailure::HEADER, $code)->addHeader("Vary", "Accept");
        }

        if ($page->request->acceptsJson()) {
            return $response->json($this->json($page, $code));
        }

        return $response
            ->header("Content-Type", "text/html; charset=utf-8")
            ->content($this->html($page));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function description(int $status): array
    {
        return match (HttpStatus::tryFrom($status)) {
            HttpStatus::BadRequest => ["Bad request", "The request could not be understood."],
            HttpStatus::Unauthorized => ["Authentication required", "Please sign in to continue."],
            HttpStatus::Forbidden => ["Access denied", "You do not have permission to view this page."],
            HttpStatus::NotFound => ["Page not found", "The page you were looking for could not be found."],
            HttpStatus::MethodNotAllowed => ["Method not allowed", "This request method is not available for this page."],
            HttpStatus::UnprocessableContent => ["Unable to process request", "The submitted information could not be processed."],
            HttpStatus::TooManyRequests => ["Too many requests", "Please wait a moment and try again."],
            HttpStatus::ServiceUnavailable => ["Service unavailable", "The service is temporarily unavailable."],
            default => ["Something went wrong", "An unexpected error occurred. Please try again."],
        };
    }

    /**
     * @return array{error: array<string, mixed>}
     */
    private function json(ErrorPage $page, ?string $code): array
    {
        $error = [
            "status" => $page->status,
            "title" => $page->title,
            "message" => $page->message,
        ];
        if ($code !== null) {
            $error["code"] = $code;
        }

        if ($page->id !== null) {
            $error["id"] = $page->id;
        }

        if ($this->options->debug) {
            $error["debug"] = $this->diagnostics($page);
            if ($page->exception !== null) {
                $error["debug"]["trace"] = $this->traceWithoutArguments($page->exception);
                foreach ($page->causes() as $cause) {
                    $error["debug"]["causes"][] = [
                        "exception" => $cause::class,
                        "message" => $cause->getMessage(),
                        "file" => $cause->getFile(),
                        "line" => $cause->getLine(),
                    ];
                }
            }
        }

        return ["error" => $error];
    }

    private function traceWithoutArguments(Throwable $exception): string
    {
        $lines = [];
        foreach ($exception->getTrace() as $index => $frame) {
            $location = isset($frame["file"]) ? $frame["file"] . "(" . ($frame["line"] ?? 0) . ")" : "[internal function]";
            $call = ($frame["class"] ?? "") . ($frame["type"] ?? "") . $frame["function"];
            $lines[] = "#{$index} {$location}: {$call}()";
        }
        $lines[] = "#" . count($lines) . " {main}";
        return implode("\n", $lines);
    }

    private function html(ErrorPage $page): string
    {
        $components = (new ComponentRegistry())
            ->register("ErrorPages.Layout", Layout::class)
            ->register("ErrorPages.Styles", ErrorStyles::class)
            ->register("ErrorPages.Summary", ErrorSummary::class)
            ->register("ErrorPages.Diagnostics", ErrorDiagnostics::class)
            ->register("ErrorPages.Source", ErrorSource::class)
            ->seal();

        $renderer = new PageRenderer(
            Injector::create(),
            new InjectionContext(),
            renderer: new ViewRenderer(components: $components)
        );
        if (!$this->options->debug) {
            $specific = $this->options->pages[$page->status] ?? null;
            foreach ([$specific, $this->options->defaultPage] as $class) {
                if ($class === null) {
                    continue;
                }
                try {
                    $custom = new $class($page->status, $page->title, $page->message, $page->id);
                    $html = $renderer->renderPage($custom, invokeGet: false);
                    if (is_string($html)) {
                        return $html;
                    }
                } catch (Throwable) {
                    // A broken page or layout must not mask the original error.
                }
            }
        }

        $view = new ErrorPageView(
            $page,
            $this->options->debug ? $this->diagnostics($page) : [],
            $this->paths?->has("root") ? $this->paths->get("root") : null
        );
        $html = $renderer->renderPage($view, invokeGet: false);
        if (!is_string($html)) {
            throw new ViewRenderException("The error page did not render HTML.");
        }

        return $html;
    }

    /**
     * @return array<string, mixed>
     */
    private function diagnostics(ErrorPage $page): array
    {
        $route = $this->context?->get(MatchedRoute::class);
        $match = $route instanceof MatchedRoute ? $route : null;
        $request = (new RequestDiagnostics())->describe($page->request, $match, $this->middlewares);
        // A concrete URL can expose a redacted route parameter or query string.
        $path = $request["route"] ?? explode("?", $page->request->getPath(), 2)[0];
        $diagnostics = [
            "method" => $page->request->getMethod(),
            "path" => $path,
            "request" => $request,
        ];

        $allow = array_change_key_case($page->headers)["allow"] ?? null;
        if ($allow !== null) {
            $diagnostics["allowed methods"] = $allow;
        }

        $suggestion = $this->suggestion($page, $allow);
        if ($suggestion !== null) {
            $diagnostics["suggestion"] = $suggestion;
        }

        if ($page->exception !== null) {
            for ($failure = $page->exception; $failure !== null; $failure = $failure->getPrevious()) {
                if (($failure instanceof ViewParseException || $failure instanceof ViewRenderException)
                    && str_ends_with($failure->getFile(), ".atom.html")) {
                    $diagnostics["template"] = ["file" => $failure->getFile(), "line" => $failure->getLine()];
                }
                if ($failure instanceof DependencyResolutionException && $failure->resolutionPath !== []) {
                    $diagnostics["resolutionPath"] ??= $failure->resolutionPath;
                }
            }
            $diagnostics["exception"] = $page->exception::class;
            $diagnostics["exception message"] = $page->exception->getMessage();
            $diagnostics["file"] = $page->exception->getFile();
            $diagnostics["line"] = $page->exception->getLine();
        }

        return $diagnostics;
    }

    private function suggestion(ErrorPage $page, ?string $allow): ?string
    {
        foreach ([...$page->causes(), $page->exception] as $cause) {
            if ($cause instanceof CircularDependencyException) {
                return "Find the repeated service in the resolution chain. Break the cycle by moving shared work into a separate service.";
            }
            if ($cause instanceof ScopedDependencyException) {
                return "Make the consuming service scoped or pass the request-specific value to a method on the singleton.";
            }
            if ($cause instanceof DependencyResolutionException) {
                return "Run php atom services:list and check the binding for the missing dependency. "
                    . "Verify that its service provider is registered.";
            }
            if ($cause instanceof ViewParseException) {
                return "Check the highlighted template line and its matching tag or directive. A missing closing tag points to its opener.";
            }
            if ($cause instanceof ViewRenderException) {
                return "Check the failing template expression against the data passed to the view. "
                    . "For a component tag, verify its registered name and attributes.";
            }
        }

        return match (HttpStatus::tryFrom($page->status)) {
            HttpStatus::NotFound => $page->exception === null
                ? "Run php atom routes:list and compare the path with the registered routes, including group and module prefixes."
                : "Check that the requested resource exists and that the handler received the expected identifier.",
            HttpStatus::MethodNotAllowed => $allow !== null && trim($allow) !== ""
                ? "Use one of the allowed methods ($allow) or register the intended method for this path."
                : "Run php atom routes:list to check which methods are registered for this path.",
            HttpStatus::BadRequest => $page->request->hasInvalidJsonBody()
                ? "Send a valid JSON object or array. Check for trailing commas and double-quote property names."
                : "Compare route, query and form values with the handler’s parameter names and types.",
            HttpStatus::Unauthorized => "Check that the request includes the credentials or session cookie required by the authentication middleware.",
            HttpStatus::Forbidden => "Check the route’s authorization middleware and the permissions granted to the current user.",
            HttpStatus::UnprocessableContent => "Compare the submitted fields with the request model’s required fields, types and validation rules.",
            default => null,
        };
    }

    private function log(ErrorPage $page): void
    {
        if ($this->logger === null || $page->exception === null || $page->id === null || isset($this->loggedIds[$page->exception])) {
            return;
        }
        $this->loggedIds[$page->exception] = $page->id;

        try {
            $context = [
                "error_id" => $page->id,
                "method" => $page->request->getMethod(),
                "path" => $page->request->getPath(),
                "exception" => $page->exception,
            ];

            $requestIdHeader = $this->requestIds === null
                ? "X-Request-Id"
                : $this->requestIds->headerName;
            $requestId = $page->request->headers()->get($requestIdHeader, "") ?? "";
            if ($requestId !== "") {
                $context["request_id"] = $requestId;
            }
            if ($page->request->getClientIp() !== "") {
                $context["client_ip"] = $page->request->getClientIp();
            }
            if ($page->exception->getPrevious() !== null) {
                $context["previous_exception"] = $page->exception->getPrevious();
            }

            $route = $this->context?->get(MatchedRoute::class);
            if ($route instanceof MatchedRoute) {
                $entry = $route->getRouteEntry();
                $context["route_path"] = $entry->getFullPath();
                $context["route_methods"] = $entry->getMethodList();
                if ($entry->getName() !== null) {
                    $context["route_name"] = $entry->getName();
                }
                if ($entry->getController() !== null) {
                    $context["controller"] = $entry->getController();
                }
                if ($entry->getMethodName() !== null) {
                    $context["controller_method"] = $entry->getMethodName();
                }
            }

            $this->logger->error("Unhandled exception", $context);
        } catch (Throwable) {
        }
    }

    private function errorId(): string
    {
        try {
            return "err_" . bin2hex(random_bytes(6));
        } catch (Throwable) {
            return "err_" . str_replace(".", "", uniqid("", true));
        }
    }
}
