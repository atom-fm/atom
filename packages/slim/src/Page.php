<?php

declare(strict_types=1);

namespace Atom\Slim;

use Atom\Page\PageParameters;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Routing\RouteContext;

abstract class Page extends ControllerPage
{
    private ServerRequestInterface $request;
    private PageParameters $parameters;

    public function template(): ?string
    {
        return null;
    }

    public function init(): void {}

    public function pageTitle(): ?string
    {
        return $this->title ?? $this->parameters->route->descriptor->title ?? null;
    }

    /** @internal */
    final public function attachRoute(ServerRequestInterface $request, PageParameters $parameters): void
    {
        $this->request = $request;
        $this->parameters = $parameters;
    }

    final public function url(array $overrides = []): string
    {
        $context = RouteContext::fromRequest($this->request);
        $values = $this->parameters->urlValues($this, $overrides);
        $keys = $this->parameters->route->placeholders;
        return $context->getRouteParser()->urlFor(
            $context->getRoute()->getName(),
            array_map(rawurlencode(...), array_map(strval(...), array_intersect_key($values, $keys))),
            array_diff_key($values, $keys),
        );
    }

    protected function notFound(string $message = ""): never
    {
        throw new HttpNotFoundException($this->request, $message === "" ? null : $message);
    }
}
