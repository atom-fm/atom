<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Card implements ComponentInterface
{
    use CardSections;

    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public ?Fragment $headerActions = null;
    public AttributeBag $attributes;
    public string $title = "";
    public string $description = "";
    public ?string $href = null;
    public string $class = "";
    public string $bodyClass = "";

    public function render(): string
    {
        $content = "";

        $header = $this->headerText("h3", $this->href);
        if ($this->headerActions !== null) {
            $header = Html::tag("div", [], $header)
                . Html::tag("div", ["class" => "card-actions d-flex flex-wrap align-items-center gap-2"], $this->headerActions->render());
            $content .= Html::tag("header", ["class" => "card-header gap-3"], $header);
        } elseif ($header !== "") {
            $content .= Html::tag("header", ["class" => "card-header d-block"], $header);
        }

        if ($this->content !== null) {
            $content .= $this->renderBody($this->bodyClass);
        }

        $content .= $this->renderFooter($this->actions);

        return Html::tag("article", Html::mergeAttributes([
            "class" => Html::classes("card", $this->class),
        ], $this->attributes->all()), $content);
    }
}
