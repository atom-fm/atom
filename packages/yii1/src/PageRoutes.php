<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Page\PageDiscovery;
use Atom\Page\PageDiscoveryException;
use Atom\Page\PageRouteCompiler;

final class PageRoutes
{
    public static function discover(string ...$directories): self
    {
        $discovery = new PageDiscovery();
        $descriptors = [];
        foreach ($directories as $directory) {
            array_push($descriptors, ...$discovery->discover($directory, Page::class));
        }
        return new self((new PageRouteCompiler())->compile($descriptors));
    }

    private array $actions = [];
    private array $rules = [];

    private function __construct(array $plans)
    {
        foreach ($plans as $plan) {
            $page = $plan->descriptor;
            if ($page->middlewares !== []) {
                throw new PageDiscoveryException("Use Yii filters for {$page->path}.");
            }
            $pattern = trim($page->path, "/");
            foreach ($plan->placeholders as $key => $type) {
                $pattern = str_replace("{{$key}}", $type === "int" ? "<{$key}:\\d+>" : "<{$key}:[^/]+>", $pattern);
            }
            $id = "page" . sha1($page->name ?? $page->path);
            if (isset($this->actions[$id])) {
                throw new PageDiscoveryException("Duplicate page route name for {$page->path}.");
            }
            $this->actions[$id] = ["class" => PageEndpoint::class, "plan" => $plan];
            $this->rules[$pattern] = "atom/{$id}";
        }
    }

    public function rules(): array
    {
        return $this->rules;
    }

    /** @param (callable(class-string<Page>): Page)|null $pageFactory */
    public function controllerMap(?string $templateDirectory = null, ?callable $pageFactory = null): array
    {
        return ["atom" => [
            "class" => PageController::class,
            "pages" => $this->actions,
            "pageFactory" => $pageFactory === null ? null : $pageFactory(...),
            "templateDirectory" => $templateDirectory,
        ]];
    }
}
