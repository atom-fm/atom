<?php

declare(strict_types=1);

use Atom\Page\PageAction;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Laravel\ControllerPage;

final class CounterPage extends ControllerPage
{
    #[State]
    public int $count = 0;

    public function __construct(#[Uri] public int $item) {}

    #[PageAction]
    public function increment(): void
    {
        ++$this->count;
    }
}
