<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Blockquote implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $attribution = "";
    public string $source = "";
    public string $class = "";

    public function render(): string
    {
        $quote = Html::tag("blockquote", Html::mergeAttributes([
            "class" => Html::classes("blockquote mb-0", $this->class),
        ], $this->attributes->all()), $this->content?->render() ?? "");

        if ($this->attribution === "" && $this->source === "") {
            return $quote;
        }

        $attribution = Html::escape($this->attribution);
        if ($this->source !== "") {
            $attribution .= ($attribution === "" ? "" : ", ") . Html::tag("cite", [], Html::escape($this->source));
        }

        $caption = Html::tag("figcaption", ["class" => "blockquote-footer mt-2 mb-0"], $attribution);
        return Html::tag("figure", ["class" => "mb-0"], $quote . $caption);
    }
}
