<?php

declare(strict_types=1);

use Atom\Page\PageAction;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Yii2\ControllerPage;
use yii\web\Response;

final class CounterPage extends ControllerPage
{
    #[Uri]
    public int $item;

    #[State]
    public int $count = 0;

    public function run(int $item): string|Response
    {
        $this->item = $item;
        return $this->respond();
    }

    #[PageAction]
    public function increment(): void
    {
        ++$this->count;
    }
}
