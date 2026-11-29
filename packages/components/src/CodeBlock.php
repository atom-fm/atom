<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class CodeBlock implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $code = "";
    public string $language = "";
    public string $class = "";

    public function render(): string
    {
        $language = trim($this->language);
        $code = Html::tag("code", [
            "class" => $language === "" ? null : "language-" . $language,
        ], Html::escape($this->code));

        return Html::tag("pre", Html::mergeAttributes([
            "class" => Html::classes("mb-0", $this->class),
        ], $this->attributes->all()), $code);
    }
}
