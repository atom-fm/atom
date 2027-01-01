<?php

declare(strict_types=1);

namespace Atom\Yii3;

use Atom\Components\Components;
use Atom\Page\PageViewLocator;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;
use InvalidArgumentException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use ReflectionClass;
use Yiisoft\Aliases\Aliases;

final readonly class AtomView
{
    public function __construct(
        private ViewRenderer $renderer,
        private ResponseFactoryInterface $responses,
        private Aliases $aliases,
        private ?string $directory = null,
    ) {}

    /** @param array<string, class-string<ComponentInterface>> $components */
    public static function renderer(
        array $components = [],
        ?string $componentDirectory = null,
        bool $strictComponents = false
    ): ViewRenderer
    {
        $registry = (new ComponentRegistry())->import(Components::definitions());
        foreach ($components as $name => $class) {
            $registry->register($name, $class);
        }

        if ($componentDirectory !== null) {
            $registry->discover($componentDirectory);
        }
        $registry->seal();

        return $strictComponents
            ? new ViewRenderer(components: $registry, strictComponents: true)
            : new ViewRenderer(components: $registry);
    }

    public function relativeTo(object $owner): self
    {
        $file = (new ReflectionClass($owner))->getFileName();
        $directory = $file === false ? null : dirname($file);

        return new self($this->renderer, $this->responses, $this->aliases, $directory);
    }

    /** @param array<string, mixed> $data */
    public function render(string $name, array $data = [], int $status = 200, ?\Closure $finish = null): ResponseInterface
    {
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $name)) {
            throw new InvalidArgumentException("Invalid view name: {$name}");
        }

        $template = "{$name}.atom.html";
        $adjacent = $this->directory === null ? null : "{$this->directory}/{$template}";
        $path = $adjacent !== null && is_file($adjacent)
            ? $adjacent
            : $this->aliases->get("@src/Web/{$template}");
        return $this->renderFile($path, $data, $status, $finish);
    }

    public function renderPage(Page $page, array $data, ?\Closure $finish = null): ResponseInterface
    {
        $directory = $this->directory === null ? null : $this->aliases->get($this->directory);
        return $this->renderFile((new PageViewLocator())->locate($page, $directory), $data, $page->status, $finish);
    }

    private function renderFile(string $path, array $data, int $status, ?\Closure $finish = null): ResponseInterface
    {
        $response = $this->responses->createResponse($status);
        $html = $this->renderer->renderFile($path, $data);
        $response->getBody()->write($finish === null ? $html : $finish($html));

        return $response->withHeader("Content-Type", "text/html; charset=UTF-8");
    }
}
