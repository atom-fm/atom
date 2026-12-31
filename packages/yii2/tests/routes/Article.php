<?php

declare(strict_types=1);

namespace Tests\Routes;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Yii2\RoutedPage;

final class Site
{
    public string $name = "Example";
}

#[PageRoute("/articles/{slug}", name: "article")]
#[PageRoute("/articles/new", name: "create")]
final class Article extends RoutedPage
{
    #[Uri("slug")]
    public ?string $key = null;
    #[State]
    public int $visits = 0;

    public string $heading;

    public function __construct(private readonly Site $site) {}

    public function init(): void
    {
        $this->heading = $this->site->name . " " . ($this->key ?? "create") . " " . $this->visits;
    }

    #[PageAction]
    public function advance(): void
    {
        ++$this->visits;
        $this->key = "second";
    }
}
