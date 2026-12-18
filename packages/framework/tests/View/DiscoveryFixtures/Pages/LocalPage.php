<?php

declare(strict_types=1);

namespace Atom\Tests\View\DiscoveryFixtures\Pages;

use Atom\Http\RequestIdMiddleware;
use Atom\Http\RequestIdOptions;
use Atom\Page\PageRoute;
use Atom\Tests\View\DiscoveryFixtures\ExternalPage;

require_once dirname(__DIR__) . "/ExternalPage.php";

#[PageRoute("/local", middleware: new RequestIdMiddleware(new RequestIdOptions()))]
final class LocalPage extends ExternalPage {}

class_alias(LocalPage::class, __NAMESPACE__ . "\\LegacyLocalPage");
