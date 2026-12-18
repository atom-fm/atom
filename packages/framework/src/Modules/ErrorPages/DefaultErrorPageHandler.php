<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages;

use Atom\Http\AccessFailure;
use Atom\Http\ErrorPageHandlerInterface;
use Atom\Http\HttpExceptionInterface;
use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Http\RequestIdOptions;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Modules\ErrorPages\Views\ErrorDiagnostics;
use Atom\Modules\ErrorPages\Views\ErrorPageView;
use Atom\Modules\ErrorPages\Views\ErrorStyles;
use Atom\Modules\ErrorPages\Views\ErrorSummary;
use Atom\Modules\ErrorPages\Views\Layout;
use Atom\Page\PageRenderer;
use Atom\Router\MatchedRoute;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderException;
use Atom\View\Render\ViewRenderer;
use Psr\Log\LoggerInterface;
use Throwable;
use WeakMap;

final readonly class DefaultErrorPageHandler implements ErrorPageHandlerInterface
{
    /** @var WeakMap<Throwable, bool> */
    private WeakMap $logged;

    public function __construct(
        private ErrorPagesOptions $options,
        private ?LoggerInterface $logger = null,
        private ?InjectionContext $context = null,
        private ?RequestIdOptions $requestIds = null
    ) {
        $this->logged = new WeakMap();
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
        $status = $exception instanceof HttpExceptionInterface ? $exception->status() : HttpStatus::InternalServerError->value;
        if ($status < HttpStatus::BadRequest->value || $status > 599) {
            $status = HttpStatus::InternalServerError->value;
        }

        $headers = $exception instanceof HttpExceptionInterface ? $exception->headers() : [];
        [$title, $message] = $this->description($status);
        if ($exception instanceof HttpExceptionInterface && trim($exception->getMessage()) !== "") {
            $message = $exception->getMessage();
        }

        $page = new ErrorPage(
            $status,
            $title,
            $message,
            $this->errorId(),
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
        }

        return ["error" => $error];
    }

    private function html(ErrorPage $page): string
    {
        $components = (new ComponentRegistry())
            ->register("ErrorPages.Layout", Layout::class)
            ->register("ErrorPages.Styles", ErrorStyles::class)
            ->register("ErrorPages.Summary", ErrorSummary::class)
            ->register("ErrorPages.Diagnostics", ErrorDiagnostics::class)
            ->seal();

        $renderer = new PageRenderer(
            Injector::create(),
            new InjectionContext(),
            renderer: new ViewRenderer(components: $components)
        );
        $view = new ErrorPageView($page, $this->options->debug ? $this->diagnostics($page) : []);
        $html = $renderer->renderPage($view, invokeGet: false);
        if (!is_string($html)) {
            throw new ViewRenderException("The error page did not render HTML.");
        }

        return $html;
    }

    /**
     * @return array<string, int|string>
     */
    private function diagnostics(ErrorPage $page): array
    {
        $diagnostics = [
            "method" => $page->request->getMethod(),
            "path" => $page->request->getPath(),
        ];

        $allow = $page->headers["Allow"] ?? $page->headers["allow"] ?? null;
        if ($allow !== null) {
            $diagnostics["allowed methods"] = $allow;
        }

        if ($page->exception !== null) {
            $diagnostics["exception"] = $page->exception::class;
            $diagnostics["exception message"] = $page->exception->getMessage();
            $diagnostics["file"] = $page->exception->getFile();
            $diagnostics["line"] = $page->exception->getLine();
            $diagnostics["trace"] = $page->exception->getTraceAsString();
        }

        return $diagnostics;
    }

    private function log(ErrorPage $page): void
    {
        if ($this->logger === null || $page->exception === null || isset($this->logged[$page->exception])) {
            return;
        }
        $this->logged[$page->exception] = true;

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
