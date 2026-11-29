<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/text-shimmer", name: "showcase.components.text-shimmer")]
final class TextShimmerPage extends AppPage
{
    public string $title = "Text Shimmer - Atom Components";
}
