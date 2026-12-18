<?php

declare(strict_types=1);

namespace App\View;

use Atom\Components\Components;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;
use Symfony\Component\HttpFoundation\Response;

final readonly class AtomView
{
    private ViewRenderer $renderer;

    public function __construct()
    {
        $components = (new ComponentRegistry())->import(Components::definitions());
        $components->register('CatalogueLayout', CatalogueLayout::class);
        $this->renderer = new ViewRenderer(components: $components->seal());
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], int $status = 200): Response
    {
        return new Response($this->renderer->renderFile(__DIR__ . "/{$template}.atom.html", $data), $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
