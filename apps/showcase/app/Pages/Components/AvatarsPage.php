<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/avatars", name: "showcase.components.avatars")]
final class AvatarsPage extends AppPage
{
    public string $title = "Avatars - Atom Components";
}
