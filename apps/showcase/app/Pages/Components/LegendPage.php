<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/legend", name: "showcase.components.legend")]
final class LegendPage extends AppPage
{
    public string $title = "Legend - Atom Components";

    /** @var list<array{label: string, color: string}> */
    public array $series = [
        ["label" => "Organic search", "color" => "primary"],
        ["label" => "Referral", "color" => "purple"],
        ["label" => "Email", "color" => "green"],
    ];

    /** @var list<int> */
    #[State]
    public array $hidden = [2];

    #[PageAction]
    public function toggleSeries(int $index): void
    {
        if (!isset($this->series[$index])) {
            return;
        }

        if (in_array($index, $this->hidden, true)) {
            $this->hidden = array_values(array_diff($this->hidden, [$index]));
        } else {
            $this->hidden[] = $index;
        }
    }
}
