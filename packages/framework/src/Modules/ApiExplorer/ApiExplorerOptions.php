<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer;

use Atom\Router\MatchedRoute;
use RuntimeException;

final readonly class ApiExplorerOptions
{
    public function __construct(
        public string $resourcePath,
        public string $pagePath,
        public ?string $apiPathPrefix = null
    ) {
    }

    /** @internal */
    public static function fromRoute(MatchedRoute $route): self
    {
        $options = $route->getRouteEntry()->getMetadataOfType(self::class);
        if (!$options instanceof self) {
            throw new RuntimeException("API Explorer route is missing configuration.");
        }

        return $options;
    }
}
