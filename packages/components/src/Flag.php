<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;

final class Flag implements ComponentInterface
{
    use CssImage;

    public AttributeBag $attributes;
    public string $flag;
    public string $label = "";
    public string $size = "";
    public string $class = "";

    public function render(): string
    {
        return $this->renderCssImage("flag", "flag-country-", $this->flag);
    }
}
