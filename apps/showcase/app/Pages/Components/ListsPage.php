<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/lists", name: "showcase.components.lists")]
final class ListsPage extends AppPage
{
    public string $title = "Lists - Atom Components";
}
