<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Support\Paths;
use Atom\View\Component\AttributeBag;
use Atom\View\Html;
use Atom\View\Icons\IconRegistry;

final class TextField extends FieldEntry
{
    public string $type = "text";
    public ?string $value = null;
    public bool $inferMaxLength = false;
    public string $icon = "";
    public bool $iconStart = false;
    public bool $loading = false;
    public bool $floating = false;
    public string $mask = "";

    public function __construct(
        private ?Paths $paths = null,
        private ?IconRegistry $icons = null,
    ) {
    }

    public function render(): string
    {
        return $this->usesFloatingLabel() ? $this->floatingField($this->renderControl()) : parent::render();
    }

    private function usesFloatingLabel(): bool
    {
        return $this->floating && $this->label !== "" && $this->icon === "" && !$this->loading;
    }

    protected function renderControl(): string
    {
        $mask = in_array(strtolower($this->type), ["text", "search", "tel"], true)
            && str_contains($this->mask, "0") && preg_match("/[1-9]/", $this->mask) === 0
            ? $this->mask
            : "";

        $input = Html::voidTag("input", Html::mergeAttributes([
            "type" => $this->type,
            "id" => $this->fieldId(),
            "name" => $this->name,
            "value" => $this->fieldValue(),
            "class" => Html::classes("form-control", $this->fieldClass()),
            "placeholder" => $mask !== "" ? $mask : ($this->usesFloatingLabel() ? " " : null),
            "inputmode" => $mask !== "" ? "numeric" : null,
            "data-atom-input-mask" => $mask,
            "aria-busy" => $this->loading ? "true" : null,
            ...$this->validationAttributes(),
            "maxlength" => $this->inferMaxLength && in_array(strtolower($this->type), ["text", "search", "tel", "url", "email", "password"], true)
                ? $this->inferredMaxLength()
                : null,
        ], $this->attributes->all()));

        if (!$this->loading && $this->icon === "") {
            return $input;
        }

        $addon = Html::tag("span", [
            "class" => "input-icon-addon",
            "aria-hidden" => "true",
        ], $this->adornment());

        return Html::tag("span", ["class" => "input-icon d-block"], $this->iconStart ? $addon . $input : $input . $addon);
    }

    private function adornment(): string
    {
        if (!$this->loading) {
            return Icon::from($this->icon, $this->paths, $this->icons)->render();
        }

        $spinner = new Spinner();
        $spinner->attributes = new AttributeBag();
        $spinner->size = "sm";
        $spinner->variant = "neutral";

        return $spinner->render();
    }

    protected function fieldValue(): string
    {
        if ($this->value !== null) {
            return $this->value;
        }

        return parent::fieldValue();
    }
}
