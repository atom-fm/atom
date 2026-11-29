<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Details implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $summary = "";
    public bool $open = false;
    public string $class = "";

    public function render(): string
    {
        $summary = Html::tag("summary", ["class" => "atom-disclosure-summary px-3 py-2 fw-semibold cursor-pointer"], Html::escape($this->summary));
        $content = Html::tag("div", ["class" => "card-body border-top"], $this->content?->render() ?? "");

        return Html::tag("details", Html::mergeAttributes([
            "class" => Html::classes("card d-block", $this->class),
            "open" => $this->open,
        ], $this->attributes->all()), $summary . $content);
    }
}
