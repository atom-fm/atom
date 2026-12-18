<?php

declare(strict_types=1);

namespace Atom\Tests\Page;

use Atom\Page\Page;
use Atom\Page\PageAction;
use Atom\Page\PageActionDiscovery;
use Atom\Page\PageDescriptor;
use Atom\Page\PageRouteRegistrar;
use Atom\Router\Router;
use PHPUnit\Framework\TestCase;

final class PageActionDiscoveryTest extends TestCase
{
    public function testShorterPathToSharedModelRevealsItsChildren(): void
    {
        self::assertSame(['PATCH'], (new PageActionDiscovery(1))->methods(DiscoveryPage::class));
        self::assertSame(['PATCH', 'DELETE'], (new PageActionDiscovery())->methods(DiscoveryPage::class));
    }

    public function testRegistrationKeepsInputOrderForEquallySpecificRoutes(): void
    {
        $entries = (new PageRouteRegistrar())->register(new Router(), [
            7 => new PageDescriptor('/articles/{id}', DiscoveryPage::class),
            3 => new PageDescriptor('/articles/new', DiscoveryPage::class),
            9 => new PageDescriptor('/articles/archive', DiscoveryPage::class),
        ], actionMethods: [DiscoveryPage::class => []]);

        self::assertSame(
            ['/articles/new', '/articles/archive', '/articles/{id}'],
            array_map(static fn($entry) => $entry->getFullPath(), $entries)
        );
    }

    public function testRegisteredPathsRespectManifestOverridesAndOnlyNameTheRenderRoute(): void
    {
        $entries = (new PageRouteRegistrar())->register(
            new Router(),
            [new PageDescriptor('/', DiscoveryPage::class, 'dashboard')],
            '/admin/',
            actionMethods: [DiscoveryPage::class => ['POST', 'PUT']]
        );

        self::assertCount(3, $entries);
        foreach (['GET', 'POST', 'PUT'] as $index => $method) {
            self::assertSame('/admin', $entries[$index]->getFullPath());
            self::assertSame([$method], $entries[$index]->getMethods());
            self::assertSame($index === 0 ? 'dashboard' : null, $entries[$index]->getName());
        }
    }
}

final class DiscoveryPage extends Page
{
    public DiscoverySection $section;
    public DiscoveryEditor $editor;
}

final class DiscoverySection
{
    public DiscoveryEditor $editor;
}

final class DiscoveryEditor
{
    public DiscoveryPage $parent;
    public DiscoveryItem $item;

    #[PageAction(method: 'patch')]
    public function update(): void {}
}

final class DiscoveryItem
{
    #[PageAction(method: 'DELETE')]
    public function remove(): void {}
}
