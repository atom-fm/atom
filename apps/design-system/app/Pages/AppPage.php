<?php

declare(strict_types=1);

namespace DesignSystem\Pages;

use Atom\Page\Page;
use DesignSystem\Components\Layout;

abstract class AppPage extends Page
{
    public ?string $layout = Layout::class;

    public string $title;
}
