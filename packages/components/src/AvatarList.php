<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class AvatarList implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public bool $stacked = false;
    public string $size = "";
    public string $class = "";

    public function render(): string
    {
        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes(
                "avatar-list",
                ["avatar-list-stacked" => $this->stacked],
                match ($this->size) {
                    "xxs", "xs", "sm", "md", "lg", "xl", "2xl" => "avatar-list-" . $this->size,
                    default => "",
                },
                $this->class,
            ),
            "role" => "group",
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
