<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Support\Paths;
use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;
use Atom\View\Icons\IconRegistry;

final class TimelineItem implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public Fragment|string|null $icon = null;
    public string $title = "";
    public string $description = "";
    public string $time = "";
    public string $datetime = "";
    public string $variant = "";
    public string $class = "";

    public function __construct(
        private ?Paths $paths = null,
        private ?IconRegistry $icons = null,
    ) {
    }

    public function render(): string
    {
        $variant = match ($this->variant) {
            "primary", "secondary", "success", "info", "warning", "danger" => "bg-" . $this->variant . " text-" . $this->variant . "-fg",
            default => "",
        };
        $marker = Html::tag("div", [
            "class" => Html::classes("timeline-event-icon", $variant),
            "aria-hidden" => "true",
        ], $this->marker());

        $heading = $this->title === "" ? "" : Html::tag("h3", ["class" => "h4 mb-0"], Html::escape($this->title));
        if ($this->time !== "") {
            $heading .= Html::tag($this->datetime === "" ? "span" : "time", [
                "class" => "text-secondary small",
                "datetime" => $this->datetime === "" ? null : $this->datetime,
            ], Html::escape($this->time));
        }
        $body = $heading === "" ? "" : Html::tag("div",
            ["class" => "d-flex flex-wrap align-items-baseline justify-content-between gap-2"], $heading);
        if ($this->description !== "") {
            $body .= Html::tag("p", ["class" => "text-secondary mt-2 mb-0"], Html::escape($this->description));
        }
        $body .= $this->content?->render() ?? "";

        $card = Html::tag("div", ["class" => "card timeline-event-card"], Html::tag("div", ["class" => "card-body"], $body));

        return Html::tag("li", Html::mergeAttributes([
            "class" => Html::classes("timeline-event", $this->class),
        ], $this->attributes->all()), $marker . $card);
    }

    private function marker(): string
    {
        if ($this->icon instanceof Fragment) {
            return $this->icon->render();
        }

        if ($this->icon === null || $this->icon === "") {
            return Html::tag("span", ["class" => "fs-2"], "•");
        }

        return Icon::from($this->icon, $this->paths, $this->icons)->render();
    }
}
