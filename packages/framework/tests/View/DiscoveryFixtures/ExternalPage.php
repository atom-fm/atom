<?php

declare(strict_types=1);

namespace Atom\Tests\View\DiscoveryFixtures;

use Atom\Page\Page;
use Atom\Page\PageRoute;

#[PageRoute("/outside")]
abstract class ExternalPage extends Page {}
