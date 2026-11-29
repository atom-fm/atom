<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/switch-icons", name: "showcase.components.switch-icons")]
final class SwitchIconsPage extends AppPage
{
    public string $title = "Switch Icons - Atom Components";

    #[State]
    public bool $favorite = false;

    #[PageAction]
    public function toggleFavorite(): void
    {
        $this->favorite = !$this->favorite;
    }
}
