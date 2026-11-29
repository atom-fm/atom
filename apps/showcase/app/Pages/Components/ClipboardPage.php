<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/clipboard", name: "showcase.components.clipboard")]
final class ClipboardPage extends AppPage
{
    public string $title = "Clipboard - Atom Components";
}
