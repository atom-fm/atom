<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Support\Paths;
use Atom\View\Icons\IconRegistry;
use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Alert implements ComponentInterface
{
    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public AttributeBag $attributes;
    public string $title = "";
    public string $description = "";
    public string $text = "";
    public string $variant = "neutral";
    public string $appearance = "soft";
    public string $size = "";
    public string $icon = "";
    public string $role = "status";
    public string $class = "";
    public bool $dismissible = false;

    public function __construct(
        private ?Paths $paths = null,
        private ?IconRegistry $icons = null
    )
    {
    }

    public function render(): string
    {
        $variant = match ($this->variant) {
            "primary", "secondary", "success", "info", "warning", "danger" => $this->variant,
            default => "secondary",
        };

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes(
                "alert",
                "alert-" . $variant,
                match ($this->appearance) {
                    "outline", "ghost", "soft" => "",
                    "minor" => "alert-minor",
                    default => "alert-important text-" . $variant . "-fg",
                },
                ["alert-dismissible" => $this->dismissible],
                $this->class,
            ),
            "data-variant" => $this->variant,
            "data-appearance" => $this->appearance,
            "data-size" => $this->size,
            "role" => $this->role,
            "data-atom-dismissible-alert" => $this->dismissible,
        ], $this->attributes->all()), $this->body() . $this->dismissButton());
    }

    private function dismissButton(): string
    {
        return $this->dismissible ? Html::tag("button", [
            "type" => "button",
            "class" => "btn-close",
            "aria-label" => "Dismiss alert",
            "data-atom-alert-dismiss" => true,
        ]) : "";
    }

    private function body(): string
    {
        if ($this->title === "" && $this->description === "" && $this->actions === null && $this->icon === "") {
            return $this->content();
        }

        $content = $this->renderIcon();
        $content .= Html::tag("div", ["class" => "atom-alert__content"], $this->structuredContent());

        if ($this->actions !== null) {
            $content .= Html::tag("div", ["class" => "atom-alert__actions"], $this->actions->render());
        }

        return $content;
    }

    private function structuredContent(): string
    {
        $content = "";

        if ($this->title !== "") {
            $content .= Html::tag("strong", ["class" => "atom-alert__title alert-heading"], Html::escape($this->title));
        }

        if ($this->description !== "") {
            $content .= Html::tag("p", ["class" => "atom-alert__description"], Html::escape($this->description));
        }

        if ($this->content !== null || $this->text !== "") {
            $content .= Html::tag("div", ["class" => "atom-alert__body"], $this->content());
        }

        return $content;
    }

    private function content(): string
    {
        if ($this->content !== null) {
            return $this->content->renderOr(Html::escape($this->text));
        }

        return Html::escape($this->text);
    }

    private function renderIcon(): string
    {
        if ($this->icon === "") {
            return "";
        }

        $icon = Icon::from($this->icon, $this->paths, $this->icons);
        $icon->variant = $this->variant === "neutral" ? "" : $this->variant;

        return Html::tag("span", ["class" => "atom-alert__icon"], $icon->render());
    }

}
