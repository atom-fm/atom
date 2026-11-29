<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Support\Paths;
use Atom\View\Icons\IconRegistry;
use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class ListItem implements ComponentInterface
{
    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public Fragment|string|null $icon = null;
    public AttributeBag $attributes;
    public string $title = "";
    public string $description = "";
    public string $href = "";
    public string $class = "";
    public bool $active = false;
    public bool $disabled = false;

    public function __construct(
        private ?Paths $paths = null,
        private ?IconRegistry $icons = null
    )
    {
    }

    public function render(): string
    {
        $content = $this->iconHtml() . Html::tag("div", ["class" => "flex-grow-1"], $this->main());

        if ($this->actions !== null) {
            $content .= Html::tag("div", ["class" => "d-flex flex-wrap flex-shrink-0 align-items-center gap-2"], $this->actions->render());
        }

        return Html::tag("li", Html::mergeAttributes([
            "class" => Html::classes("list-group-item d-flex align-items-center gap-3", [
                "active" => $this->active,
                "disabled" => $this->disabled,
            ], $this->class),
            "aria-current" => $this->active ? "true" : null,
            "aria-disabled" => $this->disabled ? "true" : null,
        ], $this->attributes->all()), $content);
    }

    private function main(): string
    {
        $content = "";

        if ($this->title !== "") {
            $title = Html::escape($this->title);
            if ($this->href !== "" && !$this->disabled) {
                $title = Html::tag("a", ["href" => $this->href, "class" => $this->active ? "text-reset" : "link-primary"], $title);
            }

            $content .= Html::tag("div", ["class" => "fw-semibold"], $title);
        }

        if ($this->description !== "") {
            $content .= Html::tag("div", ["class" => "text-secondary"], Html::escape($this->description));
        }

        if ($this->content !== null) {
            $content .= Html::tag("div", ["class" => "text-secondary"], $this->content->render());
        }

        return $content;
    }

    private function iconHtml(): string
    {
        if ($this->icon instanceof Fragment) {
            return Html::tag("div", ["class" => "flex-shrink-0"], $this->icon->render());
        }

        if ($this->icon === null || $this->icon === "") {
            return "";
        }

        return Html::tag("div", ["class" => "flex-shrink-0"], Icon::from($this->icon, $this->paths, $this->icons)->render());
    }
}
