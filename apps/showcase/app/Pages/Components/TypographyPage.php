<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/typography", name: "showcase.components.typography")]
final class TypographyPage extends AppPage
{
    public string $title = "Typography - Atom Components";
}
