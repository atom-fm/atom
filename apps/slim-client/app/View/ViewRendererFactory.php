<?php

declare(strict_types=1);

namespace App\View;

use App\Components\Layout;
use Atom\Components\Components;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;

final class ViewRendererFactory
{
    public static function create(): ViewRenderer
    {
        $components = new ComponentRegistry();
        $components->import(Components::definitions());
        $components->register("NotesLayout", Layout::class);

        return new ViewRenderer(components: $components->seal());
    }
}
