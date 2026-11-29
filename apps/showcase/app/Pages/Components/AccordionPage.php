<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/accordion", name: "showcase.components.accordion")]
final class AccordionPage extends AppPage
{
    public string $title = "Accordion - Atom Components";

    /** @var list<array{id: string, title: string, class: string}> */
    public array $examples = [
        ["id" => "default", "title" => "Default", "class" => ""],
        ["id" => "flush", "title" => "Flush", "class" => "accordion-flush"],
        ["id" => "tabs", "title" => "Tabs", "class" => "accordion-tabs"],
        ["id" => "inverted", "title" => "Inverted", "class" => "accordion-inverted"],
        ["id" => "plus", "title" => "Inverted with plus icon", "class" => "accordion-inverted"],
        ["id" => "icons", "title" => "With icons", "class" => ""],
    ];

    /** @var list<array{title: string, body: string, icon: string}> */
    public array $panels = [
        ["title" => "Report contents", "body" => "The report includes revenue, conversion rates, and new subscriptions.", "icon" => "lucide:chart-bar"],
        ["title" => "Sharing", "body" => "Share the report with your workspace or export a copy.", "icon" => "lucide:share-2"],
        ["title" => "Update frequency", "body" => "Metrics refresh every morning.", "icon" => "lucide:clock"],
    ];
}
