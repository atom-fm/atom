<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Legend implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $text = "";
    public string $color = "";
    public ?string $value = null;
    public string $unit = "";
    public string $size = "";
    public string $href = "";
    public bool $button = false;
    public bool $active = false;
    public bool $off = false;
    public string $class = "";

    public function render(): string
    {
        $tag = $this->href !== "" ? "a" : ($this->button ? "button" : "span");
        $text = Html::escape($this->text);
        $content = Html::tag("span", ["class" => "legend-dot", "aria-hidden" => "true"]);
        $content .= $this->content?->renderOr($text) ?? $text;
        if ($this->value !== null) {
            $unit = $this->unit === "" ? "" : Html::tag("span", ["class" => "legend-unit"], Html::escape($this->unit));
            $content .= Html::tag("span", ["class" => "legend-value"], Html::escape($this->value) . $unit);
        }

        return Html::tag($tag, Html::mergeAttributes([
            "class" => Html::classes("legend", $this->color === "" ? "" : "legend-" . $this->color, [
                "legend-lg" => $this->size === "lg",
                "active" => $this->active,
                "legend-off" => $this->off,
            ], $this->class),
            "href" => $this->href,
            "type" => $tag === "button" ? "button" : null,
        ], $this->attributes->all()), $content);
    }
}
