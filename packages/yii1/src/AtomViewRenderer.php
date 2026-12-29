<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Components\Components;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;
use CApplicationComponent;
use IViewRenderer;
use Yii;

final class AtomViewRenderer extends CApplicationComponent implements IViewRenderer
{
    public string $fileExtension = ".atom.html";

    /** @var array<string, class-string<ComponentInterface>> */
    public array $components = [];

    private ViewRenderer $renderer;

    public function init(): void
    {
        $registry = (new ComponentRegistry())->import(Components::definitions());
        foreach ($this->components as $name => $class) {
            $registry->register($name, $class);
        }
        $this->renderer = new ViewRenderer(components: $registry->seal());
        parent::init();
    }

    public function renderFile($context, $file, $data, $return): ?string
    {
        // Atom probes tag names as classes. Yii would otherwise try to include e.g. div.php.
        $includePath = Yii::$enableIncludePath;
        Yii::$enableIncludePath = false;
        try {
            Yii::import("system.base.*"); // Initializes the path list even in apps with no wildcard imports.
            $html = $this->renderer->renderFile($file, $data ?? []);
        } finally {
            Yii::$enableIncludePath = $includePath;
        }

        if ($return) {
            return $html;
        }
        echo $html;
        return null;
    }
}
