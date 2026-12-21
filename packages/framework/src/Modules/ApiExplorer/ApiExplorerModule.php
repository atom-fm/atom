<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer;

use Atom\Api\ApiHidden;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Router\RouteEntry;

final readonly class ApiExplorerModule implements ModuleInterface
{
    public function __construct(
        private ?string $apiPathPrefix = null
    ) {
    }

    public function register(ModuleContext $context): void
    {
        $this->registerRoutes($context);
    }

    /** @internal */
    public function registerRoutes(ModuleContext $context): RouteEntry
    {
        $resourcePath = $context->resourcePath();
        $pagePath = $context->mountedPath("/explorer");
        $options = new ApiExplorerOptions($resourcePath, $pagePath, $this->apiPathPrefix);
        foreach ($context->resources("/resources", __DIR__ . "/Resources") as $entry) {
            $entry->metadata(new ApiHidden());
        }

        foreach ([
            RouteEntry::get($pagePath, [ApiExplorerController::class, "index"]),
            RouteEntry::get($pagePath . "/catalog", [ApiExplorerController::class, "catalog"]),
            RouteEntry::post($pagePath . "/try", [ApiExplorerController::class, "tryRequest"]),
        ] as $entry) {
            $context->route($entry->metadata($options)->metadata(new ApiHidden()));
        }

        return $context->route(
            RouteEntry::get($context->mountedPath(), [ApiExplorerRedirectHandler::class, "redirect"])
                ->name("atom.api-explorer")
                ->title("API Explorer")
                ->description("Inspect registered API routes.")
                ->metadata($options)
                ->metadata(new ApiHidden())
        );
    }
}
