<?php

declare(strict_types=1);

namespace Atom\Tests\View;

use Atom\Tests\View\Fixtures\Discovery\Label;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Component\ComponentRegistryException;
use Atom\View\Component\Slot;
use Atom\View\Render\ViewRenderer;
use Atom\View\Render\ViewRenderException;
use Atom\View\Templates;
use PHPUnit\Framework\TestCase;

final class TemplateOnlyTest extends TestCase
{
    private const string DIRECTORY = __DIR__ . "/Fixtures/Discovery";

    private function registry(): ComponentRegistry
    {
        return new ComponentRegistry();
    }

    public function testDiscoveryPairsClassesAndTemplates(): void
    {
        $registry = $this->registry()->discover(__DIR__ . "/Fixtures", __NAMESPACE__ . "\\Fixtures");
        self::assertSame(Label::class, $registry->get("Label"));
        self::assertNull($registry->templatePath("Label"));
        self::assertSame(realpath(self::DIRECTORY . "/Panel.atom.html"), $registry->templatePath("Panel"));
        $view = new ViewRenderer(components: $registry->seal());
        self::assertSame(
            "<section>&lt;A&gt;<b>Edit!</b>caller &lt;A&gt;</section>",
            $view->renderString(
                '<Panel :heading="$value"><Panel.Actions><Label text="Edit">!</Label></Panel.Actions>{{ $heading }} {{ $label }}</Panel>',
                ["value" => "<A>", "heading" => "caller"]
            )
        );
        self::assertSame("<section>Bempty</section>", $view->renderString('<Panel heading="B" />'));
    }

    public function testExplicitTemplateIsIsolatedAndFragmentsKeepCallerScope(): void
    {
        $file = sys_get_temp_dir() . "/atom-" . bin2hex(random_bytes(6)) . ".atom.html";
        try {
            file_put_contents($file, '{{ $private ?? "hidden" }} {{ $itemPrice * 2 }}<FragmentOutlet :fragment="$content" />');
            $registry = (new ComponentRegistry())->registerTemplate("Price", $file);
            $view = new ViewRenderer(components: new ComponentRegistry($registry));
            self::assertSame("hidden 6!", $view->renderString('<Price :item-price="3">{{ $private }}</Price>', ["private" => "!"]));
            self::assertSame("hidden 8", $view->renderString('<Price :item-price="4" />'));
            $child = (new ComponentRegistry($registry))->register("Price", Label::class);
            self::assertNull($child->templatePath("Price"));
        } finally {
            Templates::reset();
            unlink($file);
        }
    }

    public function testDiscoveryDoesNotPartiallyRegisterOnCollision(): void
    {
        $registry = (new ComponentRegistry())->register("Panel", Label::class);
        try {
            $registry->discover(self::DIRECTORY, __NAMESPACE__ . "\\Fixtures\\Discovery");
            self::fail("Duplicate tag accepted.");
        } catch (ComponentRegistryException $e) {
            self::assertStringContainsString("Panel", $e->getMessage());
            self::assertFalse($registry->has("Label"));
        }
    }

    public function testTemplateDiscoverySkipsBackedFilesAndRespectsSealing(): void
    {
        $registry = (new ComponentRegistry())->discover(self::DIRECTORY)->seal();
        self::assertFalse($registry->has("Label"));
        self::assertTrue($registry->has("Panel"));
        $this->expectException(ComponentRegistryException::class);
        $registry->registerTemplate("Other", self::DIRECTORY . "/Panel.atom.html");
    }

    public function testSlotIsBuiltInAndNativeSlotsPassThrough(): void
    {
        $native = '<my-card><slot name="title">Fallback</slot><span slot="title">Title</span></my-card>';
        $view = new ViewRenderer(components: $this->registry(), strictComponents: true);
        self::assertSame($native, $view->renderString($native));
        $registry = $this->registry()->register("Slot", Slot::class)->register("Label", Label::class);
        self::assertSame("<b>Hi!</b>", (new ViewRenderer(components: $registry))->renderString('<Label text="Hi">!</Label>'));
        self::assertSame("<TextFeild />", (new ViewRenderer())->renderString("<TextFeild />"));
    }

    public function testStrictErrorsCarrySourceAndSuggestion(): void
    {
        $view = (new ViewRenderer(strictComponents: true))->withComponents($this->registry()->register("TextField", Label::class));
        foreach ([
            "<div>\n<TextFeild /></div>" => "TextField",
            "<TextField\n txt='value' />" => "text",
            "<TextField text='a'>\n<TextField.Contnt /></TextField>" => "content",
        ] as $template => $name) {
            $file = sys_get_temp_dir() . "/atom-" . bin2hex(random_bytes(6)) . ".atom.html";
            try {
                file_put_contents($file, $template);
                $view->renderFile($file);
                self::fail("Expected a diagnostic.");
            } catch (ViewRenderException $e) {
                self::assertStringContainsString("Did you mean '{$name}'?", $e->getMessage());
                self::assertSame($file, $e->getFile());
                self::assertSame(2, $e->getLine());
            } finally {
                unlink($file);
            }
        }
    }
}
