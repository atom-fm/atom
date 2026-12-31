<?php

declare(strict_types=1);

namespace Atom\Page\Tests\Routes;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;

#[PageRoute("/abstract")]
abstract class BasePage {}

#[PageRoute("/articles", name: "articles", actions: false)]
#[PageRoute("/articles/{id}", title: "Article")]
final class Article extends BasePage
{
    public Editor $editor;
}

final class Editor
{
    #[PageAction]
    public function save(): void {}
}

#[PageRoute("/unrelated")]
final class Unrelated {}
