<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Hydrator\Attributes\FromBody;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/number-input", name: "showcase.components.number-input")]
final class NumberInputPage extends AppPage
{
    public string $title = "Number Input - Atom Components";

    #[State]
    #[FromBody]
    public int $seats = 2;

    #[PageAction]
    public function updateSeats(): void
    {
        $this->seats = max(1, min(10, $this->seats));
    }
}
