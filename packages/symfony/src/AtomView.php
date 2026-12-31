<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Components\FormCsrf;
use Atom\Components\Components;
use Atom\Page\PageViewLocator;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;
use InvalidArgumentException;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Response;

final readonly class AtomView
{
    private ViewRenderer $renderer;

    /** @param array<string, class-string<ComponentInterface>> $components */
    public function __construct(
        private string $directory,
        array $components = [],
        ?string $componentDirectory = null,
        bool $strictComponents = false
    )
    {
        $registry = (new ComponentRegistry())->import(Components::definitions());
        foreach ($components as $name => $class) {
            $registry->register($name, $class);
        }
        if ($componentDirectory !== null) {
            $registry->discover($componentDirectory);
        }
        $registry->seal();

        $this->renderer = $strictComponents
            ? new ViewRenderer(components: $registry, strictComponents: true)
            : new ViewRenderer(components: $registry);
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], int $status = 200): Response
    {
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $template)) {
            throw new InvalidArgumentException("Invalid view name: {$template}");
        }

        return $this->renderFile("{$this->directory}/{$template}.atom.html", $data, $status);
    }

    public function renderPage(ControllerPage $page, string $csrfToken): Response
    {
        $data = [
            "this" => $page,
            "page" => $page,
            "csrfToken" => $csrfToken,
            "formCsrf" => new FormCsrf("_csrf", $csrfToken),
        ] + $page->viewData();
        if ($page instanceof Page) {
            $file = (new PageViewLocator())->locate($page, $this->directory);
            return $this->renderFile($file, $data, $page->status);
        }
        if ($page::TEMPLATE !== null) {
            return $this->render($page::TEMPLATE, $data, $page->status);
        }

        $type = new ReflectionClass($page);
        $file = dirname($type->getFileName()) . "/" . $type->getShortName() . ".atom.html";
        return $this->renderFile($file, $data, $page->status);
    }

    /** @param array<string, mixed> $data */
    private function renderFile(string $file, array $data, int $status): Response
    {
        return new Response($this->renderer->renderFile($file, $data), $status, [
            "Content-Type" => "text/html; charset=UTF-8",
        ]);
    }
}
