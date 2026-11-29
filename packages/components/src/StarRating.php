<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

final class StarRating extends FieldEntry
{
    public ?int $value = null;
    public int $max = 5;
    public string $change = "";
    public string $size = "";
    public string $variant = "";

    public function render(): string
    {
        $legend = Html::tag("legend", ["class" => "form-label float-none"], Html::escape($this->label ?: "Rating"));

        $attributes = $this->attributes->all();
        $color = match ($this->variant) {
            "primary", "info", "success", "warning", "danger" => $this->variant,
            default => "",
        };
        if ($color !== "") {
            $custom = $attributes["style"] ?? "";
            $attributes["style"] = "--atom-star-rating-color: var(--tblr-$color); " . (is_string($custom) ? $custom : "");
        }

        return Html::tag("fieldset", Html::mergeAttributes([
            "id" => $this->fieldId(),
            "class" => Html::classes("atom-star-rating", match ($this->size) {
                "sm", "lg" => "atom-star-rating-" . $this->size,
                default => "",
            }, $this->class),
            "aria-describedby" => $this->describedBy(),
        ], $attributes), $legend . $this->renderControl() . $this->help() . $this->error());
    }

    protected function renderControl(): string
    {
        $selected = $this->value ?? (int) $this->fieldValue();
        $content = "";
        for ($score = 1, $max = max(1, $this->max); $score <= $max; $score++) {
            $id = $this->fieldId() . "-" . $score;
            $content .= Html::voidTag("input", [
                "id" => $id,
                "type" => "radio",
                "class" => "visually-hidden",
                "name" => $this->name,
                "value" => $score,
                "checked" => $selected === $score,
                "aria-invalid" => $this->hasError() ? "true" : null,
                "atom:change" => $this->change ?: null,
            ]);
            $content .= Html::tag("label", ["for" => $id],
                Html::tag("span", ["aria-hidden" => "true"], "★")
                . Html::tag("span", ["class" => "visually-hidden"], $score . ($score === 1 ? " star" : " stars")));
        }

        return Html::tag("div", ["class" => "atom-star-rating__options d-inline-flex flex-wrap gap-1"], $content);
    }
}
