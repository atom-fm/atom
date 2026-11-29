<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/shape", name: "showcase.components.shape")]
final class ShapePage extends AppPage
{
    public string $title = "Shape - Atom Components";
}
