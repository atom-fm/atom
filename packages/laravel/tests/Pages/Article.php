<?php

declare(strict_types=1);

namespace Atom\Laravel\Tests;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Laravel\RoutedPage;

#[PageRoute("/articles/{slug}", name: "article")]
final class Article extends RoutedPage
{
    #[Uri("slug")]
    public string $key;

    #[State]
    public int $count = 0;

    public string $heading;

    public function init(): void
    {
        $this->heading = $this->key . " " . $this->count;
    }

    #[PageAction]
    public function advance(): void
    {
        ++$this->count;
        $this->key = "second";
    }
}
