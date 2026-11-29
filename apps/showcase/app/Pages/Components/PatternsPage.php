<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/patterns", name: "showcase.components.patterns")]
final class PatternsPage extends AppPage
{
    public string $title = "Patterns - Atom Components";

    /** @var list<string> */
    public array $patterns = [
        "diagonal", "diagonal-2", "dots", "rectangles", "lines", "lines-vertical",
        "grid", "grid-diagonal", "blueprint", "circles", "diagonal-stripes",
        "diagonal-stripes-2", "zigzag", "vertical-stripes", "horizontal-stripes",
    ];
}
