<?php

declare(strict_types=1);

namespace Atom\Console\Commands;

use Atom\Application;
use Atom\Console\Attributes\ConsoleCommand;
use Atom\Console\ConsoleOutput;
use Atom\Http\HttpStatus;
use Atom\Page\PageRouteMetadata;
use Atom\Router\RouteConflictChecker;
use Atom\Router\RouteEntry;
use Atom\Router\RouteMatcher;

final readonly class RouteCommands
{
    private const HEADERS = ["METHOD", "PATH", "NAME", "HANDLER"];

    public function __construct(private Application $application, private ConsoleOutput $output)
    {
    }

    #[ConsoleCommand("routes:list", "List registered routes by HTTP method and path prefix")]
    public function list(?string $method = null, ?string $path = null): int
    {
        $method = strtoupper(trim($method ?? ""));
        $prefix = "/" . ltrim($path ?? "", "/");
        $rows = [];

        foreach ($this->application->getRouter()->routes() as $route) {
            if ($method !== "" && !in_array($method, $route->getMethods(), true)) {
                continue;
            }

            $fullPath = $route->getFullPath();
            if (!str_starts_with($fullPath, $prefix)) {
                continue;
            }

            $rows[] = [$route->getMethodList(), $fullPath, $route->getName(), self::handler($route)];
        }

        if ($rows === []) {
            $this->output->line("No routes found.");
        } else {
            $this->output->table(self::HEADERS, $rows);
        }

        return 0;
    }

    #[ConsoleCommand("routes:check", "Check for duplicate routes, conflicting names and shadowed routes")]
    public function check(): int
    {
        $issues = RouteConflictChecker::check($this->application->getRouter());
        if ($issues === []) {
            $this->output->line("No route conflicts found.");
            return 0;
        }

        $this->output->table(["ISSUE", "METHOD", "PATH", "NAME", "EARLIER PATH"], $issues);
        return 1;
    }

    #[ConsoleCommand("routes:match", "Match an HTTP method and path or URL without running the handler")]
    public function match(string $method, string $path): int
    {
        $method = strtoupper(trim($method));
        if (preg_match('~^https?://~i', $path)) {
            $url = parse_url($path);
            if (!isset($url["host"])) {
                $this->output->errorLine("Invalid URL. Provide a path or a full HTTP or HTTPS URL.");
                return 1;
            }
            $path = $url["path"] ?? "/";
        } else {
            $path = substr($path, 0, strcspn($path, "?#"));
        }
        $result = (new RouteMatcher($this->application->getRouter()))->match($method, $path);
        $match = $result->matchedRoute;
        if ($match === null) {
            $status = $result->isMethodNotAllowed() ? HttpStatus::MethodNotAllowed : HttpStatus::NotFound;
            $this->output->errorLine("{$status->value} {$status->reasonPhrase()} for {$method} {$path}");
            if ($result->isMethodNotAllowed()) {
                $this->output->errorLine("Allow: " . implode(", ", $result->allowedMethods));
            }
            return 1;
        }

        $route = $match->getRouteEntry();
        $this->output->table(self::HEADERS, [
            [$method, $route->getFullPath(), $route->getName(), self::handler($route)],
        ]);

        $parameters = [];
        foreach ($match->getRouteParams() as $name => $value) {
            $parameters[] = [$name, addcslashes($value, "\0..\37\177")];
        }
        if ($parameters !== []) {
            $this->output->line();
            $this->output->table(["PARAMETER", "VALUE"], $parameters);
        }

        $scopes = [
            "Global" => $this->application->getMiddlewares()->all(),
            "Route" => $match->getMiddlewares(),
        ];
        $middlewares = [];
        foreach ($scopes as $scope => $definitions) {
            foreach ($definitions as $definition) {
                $middlewares[] = [$scope, self::shortName(is_string($definition) ? $definition : $definition::class)];
            }
        }
        if ($middlewares !== []) {
            $this->output->line();
            $this->output->table(["SCOPE", "MIDDLEWARE"], $middlewares);
        }

        return 0;
    }

    private static function handler(RouteEntry $route): string
    {
        $page = $route->getMetadataOfType(PageRouteMetadata::class);
        if ($page instanceof PageRouteMetadata) {
            return self::shortName($page->pageClass);
        }

        $action = $route->getRouteAction();
        if ($action->controllerType === null) {
            return "Closure";
        }

        $class = self::shortName($action->controllerType);
        return $action->methodName === "__invoke" ? $class : $class . "::" . $action->methodName;
    }

    private static function shortName(string $class): string
    {
        return basename(str_replace("\\", "/", $class));
    }
}
