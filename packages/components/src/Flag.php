<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class Flag implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $flag;
    public string $label = "";
    public string $size = "";
    public string $class = "";

    public function render(): string
    {
        $flag = strtolower(trim($this->flag));
        $attributes = $this->attributes->all();
        $named = ($attributes["aria-label"] ?? $this->label) !== "" || isset($attributes["aria-labelledby"]);

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes(
                "flag",
                preg_match('/^[a-z0-9_-]+$/D', $flag) === 1 ? "flag-country-" . $flag : "",
                in_array($this->size, ["xxs", "xs", "sm", "md", "lg", "xl", "2xl"], true) ? "flag-" . $this->size : "",
                $this->class,
            ),
            "role" => $named ? "img" : null,
            "aria-label" => $this->label,
            "aria-hidden" => $named ? null : "true",
        ], $attributes));
    }
}
