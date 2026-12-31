<?php

declare(strict_types=1);

namespace Atom\Tests\Browser;

use Atom\Page\Page;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;

#[PageRoute("/counter")]
final class CounterPage extends Page
{
    #[State]
    public int $count = 0;

    #[PageAction("increment")]
    public function increment(): void
    {
        $this->count++;
    }

    public function template(): string
    {
        return "CounterPage.atom.html";
    }
}
