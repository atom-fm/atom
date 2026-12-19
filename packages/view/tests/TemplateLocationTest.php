<?php

declare(strict_types=1);

namespace Atom\Tests\View;

use Atom\View\Component\ComponentRegistry;
use Atom\View\Component\TemplateComponent;
use Atom\View\Parser\ViewParseException;
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ViewRenderer;
use Atom\View\Render\ViewRenderException;
use Atom\View\Templates;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TemplateLocationTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . "/atom-view-" . bin2hex(random_bytes(8)) . ".atom.html";
    }

    protected function tearDown(): void
    {
        Templates::reset();
        @unlink($this->path);
    }

    #[TestWith(["<div>\r\n  <p>Text\r\n  </div>", 3])]
    #[TestWith(["<main>\n  <section>\n    content", 2])]
    #[TestWith(["<div>\n@if(true)\nHi\n</div>", 2])]
    #[TestWith(["\n@foreach(broken)\n@endforeach", 2])]
    #[TestWith(["\n@if(false)\n@elseif\n@endif", 3])]
    #[TestWith(["<div>\n    {{ broken\n</div>", 2])]
    #[TestWith(["<div\n    :title\n    class=\"test\">", 2])]
    #[TestWith(["<p>\n    <span\n        :else>Hi</span>\n</p>", 3])]
    public function testParseErrorLocation(string $source, int $line): void
    {
        $parser = new ViewParser();
        file_put_contents($this->path, $source);
        try {
            $parser->parseFile($this->path);
            self::fail("Expected a template parse error.");
        } catch (ViewParseException $error) {
            self::assertSame($this->path, $error->getFile());
            self::assertSame($line, $error->getLine());
            self::assertStringEndsWith($this->path . ":" . $line, $error->getMessage());
        }
        self::assertSame("ok", (new ViewRenderer())->render($parser->parse("ok")));
    }

    #[TestWith(["<main>\n{{ 1 + }}\n</main>", 2])]
    #[TestWith(["<main>\r\n{{\r\n  1 +\r\n  missingFunction()\r\n}}\r\n</main>", 4])]
    #[TestWith(["@if(false)\n{{ missingFunction() }}\n@endif\n{{ missingFunction() }}", 4])]
    #[TestWith(["@if(false)\n  text\n@elseif(missingFunction())\n@endif", 3])]
    #[TestWith(["<main>\n@foreach(123 as \$item)\n@endforeach\n</main>", 2])]
    #[TestWith(["<p\n  :title=\"missingFunction()\">Text</p>", 2])]
    #[TestWith(["<p\n  title=\"first\n  {{ missingFunction() }}\">Text</p>", 3])]
    #[TestWith(["<p\n  title=\n  \"first\n  {{ missingFunction() }}\">Text</p>", 4])]
    #[TestWith(["<p\n  :if=\"missingFunction()\">Text</p>", 2])]
    #[TestWith(["<p\n  {{ missingFunction() }}>Text</p>", 2])]
    public function testRenderErrorUsesLocationOfFailingExpression(string $source, int $line): void
    {
        file_put_contents($this->path, $source);
        try {
            (new ViewRenderer())->renderFile($this->path);
            self::fail("Expected a template render error.");
        } catch (ViewRenderException $error) {
            self::assertSame($this->path, $error->getFile());
            self::assertSame($line, $error->getLine());
        }
    }

    public function testUnknownComponentAttributeHighlightsItsOwnLine(): void
    {
        file_put_contents($this->path, "<main>\n<Broken\n  unknown=\"value\" />\n</main>");
        $registry = (new ComponentRegistry())->register("Broken", BrokenLocationComponent::class);
        try {
            (new ViewRenderer(components: $registry))->renderFile($this->path);
            self::fail("Expected unknown attribute.");
        } catch (ViewRenderException $error) {
            self::assertStringContainsString("Unknown attribute", $error->getMessage());
            self::assertSame($this->path, $error->getFile());
            self::assertSame(3, $error->getLine());
        }
    }

    public function testNestedComponentPreservesItsOwnFileOnCacheHits(): void
    {
        file_put_contents($this->path, "<div><Broken /></div>");
        $registry = (new ComponentRegistry())->register("Broken", BrokenLocationComponent::class);
        $renderer = new ViewRenderer(components: $registry);
        for ($i = 0; $i < 2; $i++) {
            try {
                $renderer->renderFile($this->path);
                self::fail("Expected a component error.");
            } catch (ViewRenderException $error) {
                self::assertSame("BrokenLocationComponent.atom.html", basename($error->getFile()));
                self::assertSame(3, $error->getLine());
                self::assertInstanceOf(\Error::class, $error->getPrevious());
            }
        }
    }
}

final class BrokenLocationComponent extends TemplateComponent {}
