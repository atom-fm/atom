<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/dropdowns", name: "showcase.components.dropdowns")]
final class DropdownsPage extends AppPage
{
    use ReportDropdownState;

    public string $title = "Dropdowns - Atom Components";
}
