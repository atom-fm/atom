<?php

declare(strict_types=1);

namespace Atom\Yii1\Tests;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Yii1\Page;

final readonly class Site
{
    public function __construct(public string $name) {}
}

#[PageRoute("/articles/{slug}", name: "article")]
final class Article extends Page
{
    #[Uri("slug")]
    public string $key;

    #[State]
    public int $count = 0;

    public string $heading;

    public function __construct(private readonly Site $site) {}

    public function init(): void
    {
        $this->heading = $this->site->name . " " . $this->key . " " . $this->count;
    }

    #[PageAction]
    public function advance(): void
    {
        ++$this->count;
        $this->key = "second";
    }
}
