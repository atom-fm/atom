<?php

declare(strict_types=1);

namespace Atom\Slim;

use Atom\Components\Components;
use Atom\Components\FormCsrf;
use Atom\Page\PageViewLocator;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use ReflectionClass;

final readonly class AtomView
{
    private ViewRenderer $renderer;

    /** @param array<string, class-string<ComponentInterface>> $components */
    public function __construct(private string $directory, array $components = [], ?string $componentDirectory = null)
    {
        $registry = (new ComponentRegistry())->import(Components::definitions());
        foreach ($components as $name => $class) {
            $registry->register($name, $class);
        }
        if ($componentDirectory !== null) {
            $registry->discover($componentDirectory);
        }
        $this->renderer = new ViewRenderer(components: $registry->seal());
    }

    /** @param array<string, mixed> $data */
    public function render(ResponseInterface $response, string $name, array $data = [], ?\Closure $finish = null): ResponseInterface
    {
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $name)) {
            throw new InvalidArgumentException("Invalid view name: {$name}");
        }

        return $this->renderFile($response, "{$this->directory}/{$name}.atom.html", $data, $finish);
    }

    public function renderPage(ResponseInterface $response, ControllerPage $page, string $csrfToken, ?\Closure $finish = null): ResponseInterface
    {
        $data = [
            "this" => $page,
            "page" => $page,
            "csrfToken" => $csrfToken,
            "formCsrf" => new FormCsrf("_csrf", $csrfToken),
        ] + $page->viewData();
        if ($page instanceof Page) {
            $file = (new PageViewLocator())->locate($page, $this->directory);
            return $this->renderFile($response, $file, $data, $finish);
        }
        if ($page::TEMPLATE !== null) {
            return $this->render($response, $page::TEMPLATE, $data, $finish);
        }

        $type = new ReflectionClass($page);
        $path = dirname($type->getFileName()) . "/" . $type->getShortName() . ".atom.html";
        return $this->renderFile($response, $path, $data, $finish);
    }

    /** @param array<string, mixed> $data */
    private function renderFile(ResponseInterface $response, string $file, array $data, ?\Closure $finish = null): ResponseInterface
    {
        $html = $this->renderer->renderFile($file, $data);
        $response->getBody()->write($finish === null ? $html : $finish($html));
        return $response->withHeader("Content-Type", "text/html; charset=UTF-8");
    }
}
