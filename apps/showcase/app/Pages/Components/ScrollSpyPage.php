<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/scroll-spy", name: "showcase.components.scroll-spy")]
final class ScrollSpyPage extends AppPage
{
    public string $title = "Scroll Spy - Atom Components";

    /** @var list<array{id: string, label: string, description: string}> */
    public array $sections = [
        ["id" => "report-summary", "label" => "Summary", "description" => "Summarize the changes that need a decision. Start with the biggest shift, then explain how it compares with the previous period."],
        ["id" => "report-sales", "label" => "Sales", "description" => "Review revenue and orders by region. Check whether the overall change comes from order volume or a change in average order value."],
        ["id" => "report-traffic", "label" => "Traffic", "description" => "Compare visits by channel, and call out new referral sources or unusual changes in traffic."],
        ["id" => "report-delivery", "label" => "Delivery", "description" => "Confirm the date range, export format, and recipient list before sending the report."],
    ];
}
