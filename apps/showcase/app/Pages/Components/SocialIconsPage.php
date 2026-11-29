<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/social-icons", name: "showcase.components.social-icons")]
final class SocialIconsPage extends AppPage
{
    public string $title = "Social Icons - Atom Components";

    /** @var list<array{name: string, icon: string, color: string}> */
    public array $brands = [
        ["name" => "GitHub", "icon" => "github", "color" => "github"],
        ["name" => "LinkedIn", "icon" => "linkedin-in", "color" => "linkedin"],
        ["name" => "YouTube", "icon" => "youtube", "color" => "youtube"],
        ["name" => "Instagram", "icon" => "instagram", "color" => "instagram"],
        ["name" => "Facebook", "icon" => "facebook-f", "color" => "facebook"],
        ["name" => "X", "icon" => "x-twitter", "color" => "x"],
    ];
}
