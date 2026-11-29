<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class PasswordStrength implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $target;
    public int $segments = 4;
    public string $hint = "Use a long, unique password.";
    public string $class = "";

    public function render(): string
    {
        $segment = Html::tag("span", ["class" => "strength-segment"]);
        $bar = Html::tag("span", ["class" => "strength", "aria-hidden" => "true"],
            str_repeat($segment, max(1, min(10, $this->segments))));
        $text = Html::tag("div", [
            "class" => "strength-text",
            "role" => "status",
        ], Html::escape($this->hint));

        return Html::tag("atom-password-strength", Html::mergeAttributes([
            "class" => Html::classes("d-block mt-2", $this->class),
            "data-atom-strength-target" => $this->target,
            "data-atom-strength-hint" => $this->hint,
        ], $this->attributes->all()), $bar . $text);
    }
}
