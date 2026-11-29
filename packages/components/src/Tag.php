<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;

final class Tag implements ComponentInterface
{
    use LabelRendering;

    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $text = "";
    public string $variant = "neutral";
    public string $size = "md";
    public string $class = "";

    public function render(): string
    {
        $variant = $this->colorVariant();

        return $this->renderLabel(
            "tag",
            $variant === null ? "" : $this->softColorClasses($variant),
            match ($this->size) {
                "sm" => "atom-tag-sm",
                "lg" => "atom-tag-lg",
                default => "",
            },
        );
    }
}
