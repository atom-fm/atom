<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/data-grid", name: "showcase.components.data-grid")]
final class DataGridPage extends AppPage
{
    public string $title = "Data Grid - Atom Components";
}
