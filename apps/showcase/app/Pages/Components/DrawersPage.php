<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Components\DrawerModel;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/drawers", name: "showcase.components.drawers")]
final class DrawersPage extends AppPage
{
    public string $title = "Drawers - Atom Components";

    #[State]
    public DrawerModel $detailsDrawer;

    #[State]
    public DrawerModel $filtersDrawer;

    #[State]
    public DrawerModel $edgeDrawer;

    #[State]
    public bool $floatingEdge = false;

    public function __construct()
    {
        $this->detailsDrawer = new DrawerModel();
        $this->filtersDrawer = new DrawerModel();
        $this->edgeDrawer = new DrawerModel();
    }

    #[PageAction]
    public function openEdge(string $position, bool $floating = false): void
    {
        if (!in_array($position, ["start", "end", "top", "bottom"], true)) {
            return;
        }

        $this->floatingEdge = $floating;
        $this->edgeDrawer->open($position);
    }
}
