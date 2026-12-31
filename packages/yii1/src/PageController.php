<?php

declare(strict_types=1);

namespace Atom\Yii1;

use CController;

/** @internal */
final class PageController extends CController
{
    use AtomViews { getViewFile as private resolveView; }

    public function getViewFile($viewName)
    {
        if (str_ends_with($viewName, ".atom.html") && is_file($viewName)) {
            return \Yii::app()->findLocalizedFile($viewName);
        }
        return $this->resolveView($viewName);
    }

    public array $pages;
    public ?string $templateDirectory = null;

    public function actions(): array
    {
        return $this->pages;
    }
}
