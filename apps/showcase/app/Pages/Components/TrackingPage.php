<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/tracking", name: "showcase.components.tracking")]
final class TrackingPage extends AppPage
{
    public string $title = "Tracking - Atom Components";

    /** @return list<array{label: string, variant?: string}> */
    public function uptime(): array
    {
        $entries = [];
        for ($day = 17; $day <= 28; $day++) {
            [$status, $variant] = match ($day) {
                21 => ["Degraded performance", "warning"],
                24 => ["Service interrupted", "danger"],
                default => ["Operational", "success"],
            };
            $entries[] = ["label" => "November $day · $status", "variant" => $variant];
        }

        return $entries;
    }
}
