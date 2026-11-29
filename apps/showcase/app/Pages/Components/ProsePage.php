<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/prose", name: "showcase.components.prose")]
final class ProsePage extends AppPage
{
    public string $title = "Prose - Atom Components";
}
