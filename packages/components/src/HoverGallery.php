<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class HoverGallery implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $label = "Image gallery";
    public bool $indicators = false;
    public string $class = "";

    /** @var list<array{src: string, alt: string}> */
    public array $images = [];

    public function render(): string
    {
        if ($this->images === []) {
            return "";
        }

        $items = "";
        foreach ($this->images as $image) {
            $items .= Html::tag("div", [
                "class" => "hover-gallery-item",
                "tabindex" => count($this->images) > 1 ? "0" : null,
            ], Html::voidTag("img", ["src" => $image["src"], "alt" => $image["alt"]]));
        }

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("hover-gallery atom-hover-gallery", [
                "hover-gallery-indicators" => $this->indicators,
            ], $this->class),
            "role" => "group",
            "aria-label" => $this->label,
        ], $this->attributes->all()), $items);
    }
}
