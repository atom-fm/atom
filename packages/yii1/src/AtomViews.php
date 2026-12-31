<?php

declare(strict_types=1);

namespace Atom\Yii1;

use CException;
use ReflectionClass;
use Yii;

/** Use on a CController to support compound template extensions and adjacent pages. */
trait AtomViews
{
    public function getViewFile($viewName)
    {
        if ($viewName === "@page" && $this->getAction() instanceof ControllerPage) {
            $type = new ReflectionClass($this->getAction());
            $template = dirname($type->getFileName()) . "/" . $type->getShortName() . ".atom.html";
            return is_file($template) ? Yii::app()->findLocalizedFile($template) : false;
        }

        return parent::getViewFile($viewName);
    }

    public function renderFile($viewFile, $data = null, $return = false)
    {
        // CBaseController compares only the final suffix, which would send .atom.html to PHP.
        if (str_ends_with($viewFile, ".atom.html")) {
            $renderer = Yii::app()->getViewRenderer();
            if (!$renderer instanceof AtomViewRenderer) {
                throw new CException("Configure AtomViewRenderer as the Yii viewRenderer component.");
            }
            return $renderer->renderFile($this, $viewFile, $data, $return);
        }

        return parent::renderFile($viewFile, $data, $return);
    }
}
