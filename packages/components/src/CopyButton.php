<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class CopyButton implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $icon = null;
    public ?Fragment $successIcon = null;
    public ?string $value = null;
    public string $target = "";
    public string $text = "Copy";
    public string $copied = "Copied";
    public string $failed = "Copy failed";
    public int $delay = 2000;
    public bool $flat = false;
    public string $class = "";

    public function render(): string
    {
        $label = Html::tag("span", ["data-atom-copy-label" => true, "aria-hidden" => "true"],
            $this->icon?->render() ?? Html::escape($this->text));
        $success = Html::tag("span", ["data-atom-copy-success" => true, "hidden" => true, "aria-hidden" => "true"],
            $this->successIcon?->render() ?? Html::escape($this->copied));
        $failure = Html::tag("span", ["data-atom-copy-error" => true, "hidden" => true, "aria-hidden" => "true"],
            Html::escape($this->failed));
        $status = Html::tag("span", ["class" => "visually-hidden", "role" => "status", "data-atom-copy-status" => true]);

        return $status . Html::tag("button", Html::mergeAttributes([
            "type" => "button",
            "class" => Html::classes(
                $this->flat ? "link-secondary input-group-link border-0 bg-transparent p-0" : "btn",
                ["btn-icon" => !$this->flat && $this->icon !== null],
                $this->class,
            ),
            "aria-label" => $this->text,
            "data-atom-copy" => true,
            "data-atom-copy-target" => $this->target,
            "data-atom-copy-delay" => max(0, $this->delay),
            "data-atom-copy-copied" => $this->copied,
        ], ["data-atom-copy-value" => $this->value, ...$this->attributes->all()]), $label . $success . $failure);
    }
}
