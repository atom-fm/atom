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
    public array $contributors = [
        ["src" => "/activity-avatars/001m.jpg", "alt" => "Sam Rivera"],
        ["src" => "/activity-avatars/001f.jpg", "alt" => "Jamie Chen"],
        ["src" => "/activity-avatars/002m.jpg", "alt" => "Alex Morgan"],
    ];
}
