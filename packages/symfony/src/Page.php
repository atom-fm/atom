<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Page\PageActionException;
use Atom\Page\PageParameters;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

abstract class Page extends ControllerPage
{
    private PageParameters $parameters;
    private UrlGeneratorInterface $router;
    private string $routeName;

    public function init(): void {}

    public function pageTitle(): ?string
    {
        return $this->title ?? $this->parameters->route->descriptor->title ?? null;
    }

    public function template(): ?string
    {
        return null;
    }

    /** @internal */
    final public function useRoute(PageParameters $parameters, UrlGeneratorInterface $router, string $routeName): void
    {
        $this->parameters = $parameters;
        $this->router = $router;
        $this->routeName = $routeName;
    }

    final public function url(array $overrides = []): string
    {
        if (!isset($this->parameters)) {
            throw new PageActionException("Page URL requires a matched route.");
        }
        return $this->router->generate($this->routeName, $this->parameters->urlValues($this, $overrides));
    }

    protected function notFound(string $message = ""): never
    {
        throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException($message);
    }
}
