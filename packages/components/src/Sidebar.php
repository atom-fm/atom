<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Component\FromContext;
use Atom\View\Html;

final class Sidebar implements ComponentInterface
{
    public ?Fragment $content = null;
    public ?Fragment $footer = null;
    public AttributeBag $attributes;
    public string $brand = "";
    public string $label = "Sidebar";
    public string $href = "";
    public string $current = "";
    #[FromContext("currentPath")]
    public string $currentPath = "";
    public string $class = "";

    public function render(): string
    {
        $content = "";

        if ($this->brand !== "") {
            $brand = Html::escape($this->brand);
            if ($this->href !== "") {
                $brand = Html::tag("a", ["href" => $this->href, "class" => "link-primary"], $brand);
            }

            $content .= Html::tag("div", ["class" => "px-3 pt-3 pb-2 fw-bold"], $brand);
        }

        $content .= Html::tag(
            "nav",
            ["class" => "nav nav-pills flex-column flex-grow-1 flex-nowrap gap-3 p-2 overflow-auto", "aria-label" => $this->label],
            $this->content?->render(["currentPath" => $this->resolvedCurrentPath()]) ?? ""
        );

        if ($this->footer !== null) {
            $content .= Html::tag("footer", ["class" => "border-top p-2"], $this->footer->render());
        }

        return Html::tag("section", Html::mergeAttributes([
            "class" => Html::classes("d-flex flex-column h-100", $this->class),
        ], $this->attributes->all()), $content);
    }

    private function resolvedCurrentPath(): string
    {
        if ($this->current === "auto") {
            return $this->currentPath;
        }

        return $this->current;
    }
}
