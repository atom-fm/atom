<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/segmented-control", name: "showcase.components.segmented-control")]
final class SegmentedControlPage extends AppPage
{
    public string $title = "Segmented Control - Atom Components";

    /** @var list<array{value: string, label: string}> */
    public array $density = [
        ["value" => "compact", "label" => "Compact"],
        ["value" => "comfortable", "label" => "Comfortable"],
        ["value" => "spacious", "label" => "Spacious"],
    ];

    /** @var list<array{value: string, label: string, disabled?: bool}> */
    public array $formats = [
        ["value" => "pdf", "label" => "PDF"],
        ["value" => "csv", "label" => "CSV"],
        ["value" => "xlsx", "label" => "XLSX", "disabled" => true],
    ];
}
