<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/colors", name: "showcase.components.colors")]
final class ColorsPage extends AppPage
{
    public string $title = "Colors - Atom Components";

    /** @var array<string, list<string>> */
    public array $palettes = [
        "Theme colors" => ["primary", "secondary", "success", "info", "warning", "danger", "light", "dark", "muted"],
        "Extended colors" => ["blue", "azure", "indigo", "purple", "pink", "red", "orange", "yellow", "lime", "green", "teal", "cyan"],
        "Light tints" => ["blue-lt", "azure-lt", "indigo-lt", "purple-lt", "pink-lt", "red-lt", "orange-lt", "yellow-lt", "lime-lt", "green-lt", "teal-lt", "cyan-lt"],
        "Grays" => ["gray-50", "gray-100", "gray-200", "gray-300", "gray-400", "gray-500", "gray-600", "gray-700", "gray-800", "gray-900", "gray-950"],
        "Social colors" => ["facebook", "twitter", "x", "linkedin", "google", "youtube", "vimeo", "dribbble", "github", "instagram", "pinterest", "vk", "rss", "flickr", "bitbucket", "tabler"],
    ];
}
