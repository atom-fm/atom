<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/nav-overflow", name: "showcase.components.nav-overflow")]
final class NavOverflowPage extends AppPage
{
    public string $title = "Nav Overflow - Atom Components";

    /** @var list<array{label: string, href: string, active?: bool, disabled?: bool}> */
    public array $items = [
        ["label" => "Overview", "href" => "#navigation-examples", "active" => true],
        ["label" => "Revenue reports", "href" => "#revenue"],
        ["label" => "Traffic sources", "href" => "#traffic"],
        ["label" => "Subscription activity", "href" => "#subscriptions"],
        ["label" => "Scheduled exports", "href" => "#exports"],
        ["label" => "Workspace settings", "href" => "#settings"],
        ["label" => "Archived reports", "href" => "#archived", "disabled" => true],
    ];

    /** @return list<array{label: string, href: string, active?: bool, disabled?: bool, keep: bool}> */
    public function pinnedItems(): array
    {
        return array_map(static fn (array $item): array => [
            ...$item,
            "keep" => in_array($item["href"], ["#navigation-examples", "#settings"], true),
        ], $this->items);
    }
}
