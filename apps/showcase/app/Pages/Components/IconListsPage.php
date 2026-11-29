<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/icon-lists", name: "showcase.components.icon-lists")]
final class IconListsPage extends AppPage
{
    public string $title = "Icon Lists - Atom Components";

    /** @var list<string> */
    public array $features = ["Scheduled reports", "CSV exports", "Shared dashboards", "Custom domains"];

    /** @var list<string> */
    public array $formats = ["PDF", "CSV", "JSON", "XLSX", "HTML"];

    /** @var list<array{icon: string, markerClass: string, text: string}> */
    public array $onboarding = [
        ["icon" => "lucide:circle-check", "markerClass" => "text-green", "text" => "Account created"],
        ["icon" => "lucide:circle-check", "markerClass" => "text-green", "text" => "Email confirmed"],
        ["icon" => "lucide:loader-circle", "markerClass" => "text-blue", "text" => "Profile in progress"],
        ["icon" => "lucide:circle-dashed", "markerClass" => "text-secondary", "text" => "Payment method pending"],
    ];
}
