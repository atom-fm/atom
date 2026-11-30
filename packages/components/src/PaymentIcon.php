<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;

final class PaymentIcon implements ComponentInterface
{
    use CssImage;

    public AttributeBag $attributes;
    public string $payment;
    public string $label = "";
    public string $size = "";
    public bool $dark = false;
    public string $class = "";

    public function render(): string
    {
        return $this->renderCssImage("payment", "payment-provider-", $this->payment, $this->dark ? "-dark" : "");
    }
}
