<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

/** @internal */
trait CssImage
{
    private function renderCssImage(string $baseClass, string $imagePrefix, string $image, string $suffix = ""): string
    {
        $image = strtolower(trim($image));
        $attributes = $this->attributes->all();
        $named = ($attributes["aria-label"] ?? $this->label) !== "" || isset($attributes["aria-labelledby"]);

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes(
                $baseClass,
                preg_match('/^[a-z0-9_-]+$/D', $image) === 1 ? $imagePrefix . $image . $suffix : "",
                in_array($this->size, ["xxs", "xs", "sm", "md", "lg", "xl", "2xl"], true) ? $baseClass . "-" . $this->size : "",
                $this->class,
            ),
            "role" => $named ? "img" : null,
            "aria-label" => $this->label,
            "aria-hidden" => $named ? null : "true",
        ], $attributes));
    }
}
