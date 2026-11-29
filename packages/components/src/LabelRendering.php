<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

/** @internal */
trait LabelRendering
{
    private function colorVariant(): ?string
    {
        return match ($this->variant) {
            "primary", "success", "info", "warning", "danger" => $this->variant,
            default => null,
        };
    }

    private function softColorClasses(string $variant): string
    {
        return "bg-" . $variant . "-subtle text-" . $variant . "-emphasis";
    }

    private function renderLabel(string $baseClass, string $colorClasses, string $sizeClass): string
    {
        $text = Html::escape($this->text);

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes($baseClass, $colorClasses, $sizeClass, $this->class),
        ], $this->attributes->all()), $this->content?->renderOr($text) ?? $text);
    }
}
