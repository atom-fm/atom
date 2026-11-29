<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/placeholder", name: "showcase.components.placeholder")]
final class PlaceholderPage extends AppPage
{
    public string $title = "Placeholder - Atom Components";
}
