<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/sparkline", name: "showcase.components.sparkline")]
final class SparklinePage extends AppPage
{
    public string $title = "Sparkline - Atom Components";

    /** @var list<int> */
    public array $visits = [14, 18, 16, 24, 21, 25, 34, 30, 39, 42, 36, 45];

    /** @var list<int> */
    public array $previousVisits = [12, 16, 14, 19, 22, 20, 25, 26, 25, 30, 29, 32];

    /** @var list<int> */
    public array $orders = [5, 8, 6, 12, 11, 15, 9, 16, 20, 17, 23, 21];
}
