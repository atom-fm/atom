<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/hover-gallery", name: "showcase.components.hover-gallery")]
final class HoverGalleryPage extends AppPage
{
    public string $title = "Hover Gallery - Atom Components";

    /** @var list<array{src: string, alt: string}> */
    public array $naturePhotos = [
        ["src" => "/nature/moraine-lake.jpg", "alt" => "Moraine Lake surrounded by mountain peaks"],
        ["src" => "/nature/forest-waterfall.jpg", "alt" => "Waterfall flowing through a forest"],
        ["src" => "/nature/alpine-lake.jpg", "alt" => "Alpine lake reflecting snow-capped peaks"],
    ];
}
