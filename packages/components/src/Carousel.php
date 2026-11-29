<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class Carousel implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $label = "Slides";
    public string $class = "";
    public bool $controls = true;
    public bool $captions = true;
    public bool $indicators = true;
    public bool $indicatorDots = false;
    public bool $indicatorThumbnails = false;
    public bool $verticalIndicators = false;

    /** @var list<array{title: string, description?: string, image?: string, alt?: string}> */
    public array $slides = [];

    public function render(): string
    {
        $count = count($this->slides);
        if ($count === 0) {
            return "";
        }

        $items = "";
        $indicators = "";
        $thumbnails = $this->indicatorThumbnails && count(array_filter(array_column($this->slides, "image"))) === $count;
        foreach ($this->slides as $index => $slide) {
            $current = $index === 0;
            $number = $index + 1;
            $items .= Html::tag("div", [
                "class" => Html::classes("carousel-item", ["active" => $current]),
                "role" => "group",
                "aria-roledescription" => "slide",
                "aria-label" => "$number of $count",
            ], $this->renderSlide($slide));

            if ($this->indicators && $count > 1) {
                $indicators .= Html::tag("button", [
                    "type" => "button",
                    "class" => Html::classes(["active" => $current, "ratio ratio-1x1 overflow-hidden" => $thumbnails]),
                    "data-target" => true,
                    "data-atom-carousel-to" => $index,
                    "aria-label" => "Slide $number",
                    "aria-current" => $current ? "true" : null,
                ], $thumbnails ? Html::voidTag("img", [
                    "src" => $slide["image"],
                    "alt" => "",
                    "class" => "object-fit-cover",
                ]) : "");
            }
        }

        $content = $indicators === "" ? "" : Html::tag("div", [
            "class" => Html::classes("carousel-indicators", [
                "carousel-indicators-dot" => !$thumbnails && $this->indicatorDots,
                "carousel-indicators-thumb" => $thumbnails,
                "carousel-indicators-vertical" => $this->verticalIndicators,
            ]),
        ], $indicators);
        $content .= Html::tag("div", ["class" => "carousel-inner", "aria-live" => "polite", "aria-atomic" => "true"], $items);
        if ($this->controls && $count > 1) {
            $content .= $this->renderControl("prev", "Previous slide") . $this->renderControl("next", "Next slide");
        }

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("carousel", $this->class),
            "role" => "group",
            "aria-roledescription" => "carousel",
            "aria-label" => $this->label,
            "data-atom-carousel" => true,
        ], $this->attributes->all()), $content);
    }

    /** @param array{title: string, description?: string, image?: string, alt?: string} $slide */
    private function renderSlide(array $slide): string
    {
        $title = Html::tag("div", ["class" => "h2 mb-1"], Html::escape($slide["title"]));
        $description = Html::tag("p", ["class" => "mb-0"], Html::escape($slide["description"] ?? ""));
        if (empty($slide["image"])) {
            return Html::tag("div", ["class" => "bg-dark text-white text-center px-6 py-6"],
                $title . (isset($slide["description"]) ? $description : ""));
        }

        $image = Html::voidTag("img", [
            "class" => "d-block w-100",
            "src" => $slide["image"],
            "alt" => $slide["alt"] ?? ($this->captions ? "" : $slide["title"]),
        ]);
        return $this->captions ? $image . Html::tag("div", ["class" => "carousel-caption-background"])
            . Html::tag("div", ["class" => "carousel-caption"], $title . (isset($slide["description"]) ? $description : "")) : $image;
    }

    private function renderControl(string $direction, string $label): string
    {
        $class = "carousel-control-" . $direction;
        return Html::tag("button", [
            "type" => "button",
            "class" => $class,
            "data-atom-carousel-step" => $direction === "prev" ? "-1" : "1",
            "aria-label" => $label,
        ], Html::tag("span", ["class" => $class . "-icon", "aria-hidden" => "true"]));
    }
}
