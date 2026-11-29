<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class TextShimmer implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $text = "";
    public bool $loader = false;
    public string $class = "";

    public function render(): string
    {
        $text = Html::escape($this->text);
        $loader = $this->loader ? Html::tag("span", ["class" => "text-shimmer-loader", "aria-hidden" => "true"]) : "";

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes("text-shimmer", $this->class),
        ], $this->attributes->all()), $loader . ($this->content?->renderOr($text) ?? $text));
    }
}
