<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Components\Components;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;
use yii\base\InvalidConfigException;

final class AtomViewRenderer extends \yii\base\ViewRenderer
{
    /** @var array<string, class-string<ComponentInterface>> */
    public array $components = [];

    public ?string $componentDirectory = null;
    public bool $strictComponents = false;

    private ViewRenderer $renderer;

    public function init(): void
    {
        parent::init();

        $registry = (new ComponentRegistry())->import(Components::definitions());
        foreach ($this->components as $name => $class) {
            $registry->register($name, $class);
        }

        if ($this->componentDirectory !== null) {
            $registry->discover($this->componentDirectory);
        }
        $registry->seal();

        $this->renderer = $this->strictComponents
            ? new ViewRenderer(components: $registry, strictComponents: true)
            : new ViewRenderer(components: $registry);
    }

    public function render($view, $file, $params): string
    {
        if (!str_ends_with($file, ".atom.html")) {
            throw new InvalidConfigException("Atom views must end in .atom.html: {$file}");
        }

        return $this->renderer->renderFile($file, $params);
    }
}
