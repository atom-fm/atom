<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/signal", name: "showcase.components.signal")]
final class SignalPage extends AppPage
{
    public string $title = "Signal - Atom Components";
}
