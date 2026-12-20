<?php

declare(strict_types=1);

namespace Atom\Tests\View;

use Atom\View\Ast\TextNode;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\Fragment;
use Atom\View\Component\ComponentTemplateContext;
use Atom\View\Component\TemplateFragment;
use Atom\View\Templates;
use Atom\View\ViewObserverInterface;
use Atom\View\Render\ViewRenderer;
use PHPUnit\Framework\TestCase;

final class TemplateComponentTest extends TestCase
{
    protected function tearDown(): void
    {
        Templates::reset();
    }

    public function testRendersAtomHtmlTemplateNextToComponentClass(): void
    {
        $component = new TestTemplateComponent();
        $component->title = "Hello <Atom>";

        $html = (new ViewRenderer())->render($component->render(), [
            "this" => $component,
            "context" => new ComponentTemplateContext(),
        ]);

        $this->assertSame("<section><h1>Hello &lt;Atom&gt;</h1></section>\n", $html);
    }

    public function testRendersTemplateComponentByClassWithSuppliedProperties(): void
    {
        $html = (new ViewRenderer())->renderComponent(TestTemplateComponent::class, [
            "title" => "Hello <Atom>",
        ]);

        $this->assertSame("<section><h1>Hello &lt;Atom&gt;</h1></section>\n", $html);
    }

    public function testTemplateComponentCanRenderFragmentAsHtml(): void
    {
        $component = new TestShellTemplateComponent();
        $component->content = new Fragment(static fn(): string => "<strong>Body</strong>");

        $html = (new ViewRenderer())->render($component->render(), [
            "this" => $component,
            "context" => new ComponentTemplateContext(),
        ]);

        $this->assertSame("<main><strong>Body</strong></main>\n", $html);
    }

    public function testTemplateComponentCanRenderTemplateFragmentAsHtml(): void
    {
        $component = new TestShellTemplateComponent();
        $component->content = new TemplateFragment(
            [new TextNode("<strong>Body</strong>")],
            static fn(): string => "<strong>Body</strong>"
        );

        $html = (new ViewRenderer())->render($component->render(), [
            "this" => $component,
            "context" => new ComponentTemplateContext(),
        ]);

        $this->assertSame("<main><strong>Body</strong></main>\n", $html);
    }

    public function testTemplateComponentCachesParsedTemplate(): void
    {
        $component = new TestTemplateComponent();
        $this->assertSame($component->render(), $component->render());
    }

    public function testObserverMeasuresRendersAndRestoresAfterFailure(): void
    {
        $observer = new class implements ViewObserverInterface {
            /** @var list<string> */
            public array $events = [];

            public function cacheLookup(string $path, bool $hit): void
            {
                $this->events[] = $hit ? "hit" : "miss";
            }

            public function templateRendered(string $path, float $ms): void
            {
                TestCase::assertGreaterThanOrEqual(0, $ms);
                $this->events[] = basename($path);
            }

            public function componentRendered(string $class, float $ms): void
            {
                TestCase::assertGreaterThanOrEqual(0, $ms);
                $this->events[] = $class;
            }
        };
        $renderer = new ViewRenderer();
        try {
            Templates::withObserver($observer, static function () use ($renderer): void {
                $renderer->renderComponent(TestTemplateComponent::class);
                $renderer->renderComponent(TestTemplateComponent::class);
                $renderer->renderFile(__DIR__ . "/TestTemplateComponent.atom.html", ["this" => new TestTemplateComponent()]);
                throw new \RuntimeException("Stop");
            });
        } catch (\RuntimeException $error) {
            self::assertSame("Stop", $error->getMessage());
        }
        $renderer->renderComponent(TestTemplateComponent::class);
        self::assertSame([
            "miss", "TestTemplateComponent.atom.html", TestTemplateComponent::class,
            "hit", "TestTemplateComponent.atom.html", TestTemplateComponent::class,
            "TestTemplateComponent.atom.html",
        ], $observer->events);
        self::assertNull(Templates::observer());
    }
}

final class TestTemplateComponent extends TemplateComponent
{
    public string $title = "";
}

final class TestShellTemplateComponent extends TemplateComponent
{
    public Fragment|TemplateFragment|null $content = null;
}
