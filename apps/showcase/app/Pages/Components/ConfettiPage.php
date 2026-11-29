<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/confetti", name: "showcase.components.confetti")]
final class ConfettiPage extends AppPage
{
    public string $title = "Confetti - Atom Components";
}
