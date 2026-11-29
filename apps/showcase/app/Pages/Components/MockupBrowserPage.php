<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/mockup-browser", name: "showcase.components.mockup-browser")]
final class MockupBrowserPage extends AppPage
{
    public string $title = "Mockup Browser - Atom Components";
}
