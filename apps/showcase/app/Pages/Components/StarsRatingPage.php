<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Hydrator\Attributes\FromBody;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/stars-rating", name: "showcase.components.stars-rating")]
final class StarsRatingPage extends AppPage
{
    public string $title = "Stars Rating - Atom Components";

    #[State]
    #[FromBody]
    public int $rating = 4;

    #[PageAction]
    public function rateReport(): void
    {
        $this->rating = max(1, min(5, $this->rating));
    }
}
