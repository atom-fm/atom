<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/blank", name: "showcase.components.blank")]
final class BlankPage extends AppPage
{
    public string $title = "Blank Page - Atom Components";
}
