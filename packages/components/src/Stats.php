<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;
use Atom\Support\Paths;
use Atom\View\Icons\IconRegistry;

final class Stats implements ComponentInterface
{
    public Fragment|string|null $icon = null;
    public ?Fragment $details = null;
    public bool $detailsFlush = false;
    public bool $detailsCenter = false;
    public ?Fragment $actions = null;
    public AttributeBag $attributes;
    public string $label = "";
    public string $value = "";
    public string $description = "";
    public string $trend = "";
    public string $trendVariant = "success";
    public bool $compact = false;
    public string $href = "";
    public string $class = "";

    public function __construct(
        private ?Paths $paths = null,
        private ?IconRegistry $icons = null
    )
    {
    }

    public function render(): string
    {
        $main = Html::tag("div", [
            "class" => Html::classes($this->compact ? "flex-grow-1" : "d-grid gap-1", [
                "flex-grow-1" => $this->actions !== null && $this->href === "",
            ]),
        ], $this->main());
        $icon = $this->icon();
        $icon = $icon === "" ? "" : Html::tag("div", ["class" => "flex-shrink-0"], $icon);
        $content = $this->compact ? $icon . $main : $main . $icon;

        $tag = $this->href === "" ? "article" : "a";
        $centerDetails = $this->details !== null && $this->detailsCenter;
        $body = Html::tag("div", ["class" => Html::classes(
            "card-body d-flex",
            $this->compact || $this->details === null ? "align-items-center" : "align-items-start",
            "justify-content-between gap-3",
            ["flex-grow-0" => $centerDetails],
        )], $content);
        if ($this->details !== null) {
            $detailsClass = Html::classes(
                $this->detailsFlush ? "" : ($centerDetails ? "p-3" : "px-3 pb-3"),
                ["d-flex flex-grow-1 align-items-center justify-content-center" => $centerDetails],
            );
            $body .= Html::tag("div", ["class" => $detailsClass ?: null], $this->details->render());
        }

        return Html::tag($tag, Html::mergeAttributes([
            "href" => $tag === "a" ? $this->href : null,
            "class" => Html::classes("card", ["card-sm" => $this->compact, "text-reset text-decoration-none" => $tag === "a"], $this->class),
        ], $this->attributes->all()), $body);
    }

    private function icon(): string
    {
        if ($this->icon instanceof Fragment) {
            return $this->icon->render();
        }

        if ($this->icon === null || $this->icon === "") {
            return "";
        }

        return Icon::from($this->icon, $this->paths, $this->icons)->render();
    }

    private function main(): string
    {
        $content = "";
        $value = "";

        if ($this->compact) {
            $headline = trim($this->value . " " . $this->label);
            if ($headline !== "") {
                $value = Html::tag("div", ["class" => "fw-medium"], Html::escape($headline));
            }
        } else {
            $label = $this->label === "" ? "" : Html::tag("div", ["class" => "subheader"], Html::escape($this->label));
            if ($this->actions !== null && $this->href === "") {
                $actions = Html::tag("div", ["class" => "flex-shrink-0 ms-auto"], $this->actions->render());
                $label = Html::tag("div", ["class" => "d-flex align-items-center justify-content-between gap-1"], $label . $actions);
            }
            $content .= $label;

            if ($this->value !== "") {
                $value = Html::tag("div", ["class" => "h1 mb-0"], Html::escape($this->value));
            }
        }

        if ($this->trend !== "") {
            $color = match ($this->trendVariant) {
                "danger" => "text-danger-emphasis",
                "neutral" => "text-secondary",
                default => "text-success-emphasis",
            };
            $trend = Html::tag("span", ["class" => $color . " fw-semibold"], Html::escape($this->trend));
            $value = Html::tag("div", ["class" => "d-flex flex-wrap align-items-baseline gap-2"], $value . $trend);
        }
        $content .= $value;

        if ($this->description !== "") {
            $content .= Html::tag("div", ["class" => "text-secondary"], Html::tag("span", [], Html::escape($this->description)));
        }

        return $content;
    }
}
