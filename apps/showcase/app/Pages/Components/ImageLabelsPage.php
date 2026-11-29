<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/image-labels", name: "showcase.components.image-labels")]
final class ImageLabelsPage extends AppPage
{
    public string $title = "Image Labels - Atom Components";
}
