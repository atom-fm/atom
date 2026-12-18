<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Support\Paths;
use Atom\View\Icons\IconRegistry;
use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Button implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $text = "";
    public string $type = "button";
    public ?string $href = null;
    public string $variant = "";
    public string $appearance = "";
    public string $size = "";
    public string $shape = "";
    public string $icon = "";
    public string $iconRight = "";
    public bool $disabled = false;
    public bool $loading = false;
    public string $class = "";

    public function __construct(
        private ?Paths $paths = null,
        private ?IconRegistry $icons = null
    )
    {
    }

    public function render(): string
    {
        $tag = $this->href === null ? "button" : "a";
        $disabled = $this->disabled || $this->loading;
        $attributes = Html::mergeAttributes([
            "href" => $tag === "a" && !$disabled ? $this->href : null,
            "type" => $tag === "button" ? $this->type : null,
            "class" => Html::classes("btn", $this->variantClass(), match ($this->size) {
                "sm" => "btn-sm",
                "lg" => "btn-lg",
                default => "",
            }, match ($this->shape) {
                "square" => "btn-icon btn-square",
                "rounded" => "btn-icon",
                "circle" => "btn-icon rounded-circle",
                "pill" => "btn-pill",
                default => "",
            }, ["disabled" => $tag === "a" && $disabled], $this->class),
            "data-variant" => $this->variant,
            "data-appearance" => $this->appearance,
            "data-size" => $this->size,
            "data-shape" => $this->shape,
            "data-loading" => $this->loading ? "true" : null,
            "disabled" => $tag === "button" && $disabled ? true : null,
            "aria-disabled" => $tag === "a" && $disabled ? "true" : null,
            "aria-busy" => $this->loading ? "true" : null,
            "tabindex" => $tag === "a" && $disabled ? "-1" : null,
        ], $this->attributes->all());

        if ($tag === "button" && strtolower($this->type) === "submit"
            && isset($attributes["atom:action"]) && !isset($attributes["name"]) && !isset($attributes["value"])) {
            $attributes["name"] = "_action";
            $attributes["value"] = $attributes["atom:action"];
        }

        return Html::tag($tag, $attributes, $this->content());
    }

    private function variantClass(): string
    {
        $variant = match ($this->variant) {
            "primary", "secondary", "success", "danger", "warning", "info", "light", "dark",
            "blue", "azure", "indigo", "purple", "pink", "red", "orange", "yellow", "lime", "green", "teal", "cyan" => $this->variant,
            default => "secondary",
        };

        return match ($this->variant) {
            "link" => "btn-link",
            "link-danger" => "btn-link link-danger",
            "ghost" => "btn-ghost-secondary",
            default => match ($this->appearance) {
                "outline" => "btn-outline-" . $variant,
                "ghost" => "btn-ghost-" . $variant,
                "soft" => "btn-ghost-" . $variant . " atom-button-soft",
                default => in_array($this->variant, ["", "default"], true) ? "" : "btn-" . $variant,
            },
        };
    }

    private function content(): string
    {
        $content = "";

        if ($this->loading) {
            $content .= Html::tag("span", ["class" => "atom-button__spinner", "aria-hidden" => "true"]);
        } elseif ($this->icon !== "") {
            $content .= $this->renderIcon($this->icon);
        }

        if ($this->content !== null) {
            $content .= $this->content->renderOr(Html::escape($this->text));
        } else {
            $content .= Html::escape($this->text);
        }

        if (!$this->loading && $this->iconRight !== "") {
            $content .= $this->renderIcon($this->iconRight);
        }

        return $content;
    }

    private function renderIcon(string $icon): string
    {
        return Icon::from($icon, $this->paths, $this->icons)->render();
    }

}
