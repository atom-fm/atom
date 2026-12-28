<?php

declare(strict_types=1);

namespace Atom\Mail;

use Atom\Application;
use Atom\View\Ast\ElementNode;
use Atom\View\Ast\TemplateNode;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentTemplateContext;
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ViewRenderer;
use Atom\View\Render\ViewRenderException;
use Atom\View\Templates;
use ReflectionObject;

abstract class TemplateMailable extends Mailable implements ComponentInterface
{
    /** @var class-string<ComponentInterface>|null */
    public ?string $layout = null;

    final public function render(): string
    {
        $class = new ReflectionObject($this);
        $file = $class->getFileName();
        if ($file === false) {
            throw new ViewRenderException("Cannot locate mail template for '{$class->getName()}'.");
        }

        $path = dirname($file) . DIRECTORY_SEPARATOR . $class->getShortName() . ".atom.html";
        if (!is_file($path)) {
            throw new ViewRenderException("Cannot find mail template '{$path}'.");
        }

        $template = Templates::rememberComponent(
            $path,
            $class->getName(),
            static fn(): TemplateNode => (new ViewParser())->parseFile($path)
        );
        if ($this->layout !== null) {
            $template = new TemplateNode([
                new ElementNode($this->layout, children: $template->children),
            ], $path);
        }

        $renderer = Application::$app?->getViewRenderer() ?? new ViewRenderer();
        return $renderer->render($template, [
            "this" => $this,
            "component" => $this,
            "context" => new ComponentTemplateContext(),
        ]);
    }
}
