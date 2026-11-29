<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/steps", name: "showcase.components.steps")]
final class StepsPage extends AppPage
{
    public string $title = "Steps - Atom Components";

    /** @var list<string> */
    public array $steps = ["Draft", "Review", "Approve", "Publish"];

    #[State]
    public int $currentStep = 2;

    #[PageAction]
    public function changeStep(int $step): void
    {
        $this->currentStep = min(count($this->steps), max(1, $step));
    }
}
