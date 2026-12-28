<?php

declare(strict_types=1);

namespace App\Pages;

use App\Layout;
use App\Notes;
use Atom\Page\Page;
use Atom\Page\PageRoute;

#[PageRoute("/")]
final class HomePage extends Page
{
    public ?string $layout = Layout::class;
    public string $title = "Starter notes";
    public array $notes = Notes::ALL;
}
