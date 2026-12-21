<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages\Views;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\TemplateComponent;
use Atom\View\Html;
use Atom\View\Render\HtmlString;

final class ErrorDiagnostics extends TemplateComponent
{
    /** @var array<string, mixed> */
    public array $fields;
    public bool $cause = false;
    /** @var array<int, string|HtmlString> */
    public array $source = [];
    /** @var list<array{call: string, location: string, file: string, line: int, source: array<int, string|HtmlString>, application: bool}> */
    public array $frames = [];
    public AttributeBag $attributes;

    public function frameLocation(int $index): string|HtmlString
    {
        $frame = $this->frames[$index];
        if ($frame["file"] === "" || $frame["line"] < 1) {
            return $frame["location"];
        }
        return new HtmlString(Html::tag("a", [
            "data-file" => $frame["file"],
            "data-line" => $frame["line"],
        ], Html::escape($frame["location"])));
    }

    /** @return array<string, mixed> */
    public function diagnosticRows(): array
    {
        $rows = $this->fields;
        if (isset($rows["request"]["route"])) {
            unset($rows["path"]);
        }
        if ($this->cause) {
            unset($rows["exception"]);
        }
        unset($rows["request"], $rows["suggestion"], $rows["resolutionPath"], $rows["template"]);
        return $rows;
    }

    /** @return array<string, string> */
    public function requestRows(): array
    {
        $request = $this->fields["request"];
        $rows = [
            "Matched route" => $request["route"] ?? "No matched route",
            "Route name" => $request["name"] ?? null,
            "Controller" => $request["controller"] ?? null,
        ];
        foreach ($request["middleware"] as $scope => $names) {
            if ($names !== []) {
                $rows[ucfirst($scope) . " middleware"] = implode("\n", $names);
            }
        }
        foreach ($request["parameters"] as $source => $parameters) {
            if ($parameters !== []) {
                $rows[ucfirst($source) . " parameters"] = json_encode(
                    $parameters,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                );
            }
        }
        return array_filter($rows, is_string(...));
    }

    /** @return list<array{application: bool, label: string, indices: list<int>}> */
    public function groups(): array
    {
        $groups = [];
        $previous = null;
        foreach ($this->frames as $index => $frame) {
            if ($frame["application"] !== $previous) {
                $previous = $frame["application"];
                $groups[] = [
                    "application" => $previous,
                    "label" => $previous ? "Application" : "Framework and vendor",
                    "indices" => [],
                ];
            }
            $groups[count($groups) - 1]["indices"][] = $index;
        }
        return $groups;
    }
}
