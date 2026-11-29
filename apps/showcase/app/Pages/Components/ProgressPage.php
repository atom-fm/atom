<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/progress", name: "showcase.components.progress")]
final class ProgressPage extends AppPage
{
    public string $title = "Progress - Atom Components";

    /** @var list<array{value: int, color: string}> */
    public array $storage = [
        ["value" => 44, "color" => "primary"],
        ["value" => 19, "color" => "info"],
        ["value" => 9, "color" => "success"],
    ];
}
