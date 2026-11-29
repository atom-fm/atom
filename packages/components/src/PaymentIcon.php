<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class PaymentIcon implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $payment;
    public string $label = "";
    public string $size = "";
    public bool $dark = false;
    public string $class = "";

    public function render(): string
    {
        $payment = strtolower(trim($this->payment));
        $attributes = $this->attributes->all();
        $named = ($attributes["aria-label"] ?? $this->label) !== "" || isset($attributes["aria-labelledby"]);

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes(
                "payment",
                preg_match('/^[a-z0-9_-]+$/D', $payment) === 1 ? "payment-provider-" . $payment . ($this->dark ? "-dark" : "") : "",
                in_array($this->size, ["xxs", "xs", "sm", "md", "lg", "xl", "2xl"], true) ? "payment-" . $this->size : "",
                $this->class,
            ),
            "role" => $named ? "img" : null,
            "aria-label" => $this->label,
            "aria-hidden" => $named ? null : "true",
        ], $attributes));
    }
}
