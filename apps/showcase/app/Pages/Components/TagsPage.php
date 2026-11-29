<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/tags", name: "showcase.components.tags")]
final class TagsPage extends AppPage
{
    public string $title = "Tags - Atom Components";
}
