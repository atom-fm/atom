<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;

final class Badge implements ComponentInterface
{
    use LabelRendering;

    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $text = "";
    public string $variant = "primary";
    public string $appearance = "";
    public string $size = "";
    public string $class = "";

    public function render(): string
    {
        $variant = $this->colorVariant() ?? match ($this->variant) {
            "secondary", "neutral" => "secondary",
            default => "primary",
        };
        $color = "text-" . $variant . "-emphasis";

        return $this->renderLabel(
            "badge",
            match ($this->appearance) {
                "outline" => "badge-outline " . $color,
                "soft" => $this->softColorClasses($variant),
                "solid" => "bg-" . $variant . " text-" . $variant . "-fg",
                default => "bg-transparent " . $color,
            },
            match ($this->size) {
                "xs" => "atom-badge-xs",
                "sm" => "badge-sm",
                "lg" => "badge-lg",
                "xl" => "atom-badge-xl",
                default => "",
            },
        );
    }
}
