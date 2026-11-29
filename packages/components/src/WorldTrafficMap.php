<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class WorldTrafficMap implements ComponentInterface
{
    public AttributeBag $attributes;
    /** @var array<string, int|float> */
    public array $values = [];
    public ?float $max = null;
    public string $label = "World traffic map";
    public string $legendLabel = "Visits";
    public string $class = "";

    public function render(): string
    {
        $regions = $this->regions();
        $values = [];
        foreach ($this->values as $country => $value) {
            $code = strtoupper((string) $country);
            if (isset($regions[$code]) && ChartValue::isFinite($value) && $value >= 0) {
                $values[$code] = $value;
            }
        }
        $max = $this->max !== null && is_finite($this->max) && $this->max > 0
            ? $this->max
            : (max([0, ...array_values($values)]) ?: 1);

        $paths = "";
        foreach ($regions as $code => $region) {
            $value = $values[$code] ?? null;
            $paths .= Html::tag("path", [
                "d" => $region["path"],
                "fill" => $value === null ? "#94a3b8" : $this->color(min(1, $value / $max)),
                "data-country" => $code,
                "data-name" => $region["name"],
                "data-visits" => $value === null ? "No traffic data" : $this->format($value) . " visits",
            ]);
        }

        $map = Html::tag("svg", [
            "class" => "atom-traffic-map__plot d-block w-100",
            "viewBox" => "0 0 1000 489",
            "role" => "img",
            "aria-label" => $this->label,
        ], $paths);
        $tooltip = Html::tag("div", [
            "class" => "atom-pointer-tooltip atom-traffic-map__tooltip rounded border shadow-sm px-2 py-1 small",
            "hidden" => true,
            "aria-hidden" => "true",
        ], Html::tag("div", ["class" => "fw-semibold", "data-country-name" => true])
            . Html::tag("div", ["class" => "text-secondary", "data-country-visits" => true]));

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("atom-traffic-map", $this->class),
        ], $this->attributes->all()), $map . $tooltip . $this->legend($max));
    }

    /** @return array<string, array{name: string, path: string}> */
    private function regions(): array
    {
        /** @var array<string, array{name: string, path: string}>|null $regions */
        static $regions;
        return $regions ??= json_decode(file_get_contents(__DIR__ . "/Data/world-map.json") ?: "{}", true, flags: JSON_THROW_ON_ERROR);
    }

    private function color(float $ratio): string
    {
        return sprintf("#%02x%02x%02x", (int) round(219 - 187 * $ratio), (int) round(234 - 127 * $ratio), (int) round(254 - 58 * $ratio));
    }

    private function legend(float $max): string
    {
        $scale = Html::tag("div", ["class" => "fw-semibold mb-1"], Html::escape($this->legendLabel));
        $scale .= Html::tag("div", ["class" => "atom-traffic-map__scale rounded-pill", "aria-hidden" => "true"]);
        $scale .= Html::tag("div", ["class" => "d-flex justify-content-between"], "<span>0</span><span>" . $this->format($max) . "</span>");
        $noData = Html::tag("span", ["class" => "atom-traffic-map__no-data rounded-circle", "aria-hidden" => "true"]);

        return Html::tag("div", ["class" => "d-flex flex-wrap align-items-end justify-content-between gap-2 mt-3 small text-secondary"],
            Html::tag("div", ["class" => "flex-grow-1"], $scale)
            . Html::tag("span", ["class" => "d-inline-flex align-items-center gap-1"], $noData . "No data"));
    }

    private function format(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), "0"), ".");
    }
}
