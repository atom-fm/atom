<?php

declare(strict_types=1);

namespace Showcase\Pages\Examples;

use Atom\Http\Request;
use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/examples/error-pages", name: "showcase.examples.error-pages")]
final class ErrorPagesPage extends AppPage
{
    public string $title = "Error Pages - Atom Components";

    /** @var array<string, array{id: string, heading: string, code: string, title: string, description: string}> */
    public array $examples = [
        "not-found" => [
            "id" => "not-found",
            "heading" => "404",
            "code" => "404",
            "title" => "Page not found",
            "description" => "The page may have moved or the address may be incorrect.",
        ],
        "server-error" => [
            "id" => "server-error",
            "heading" => "500",
            "code" => "500",
            "title" => "Something went wrong",
            "description" => "The server couldn’t load this page. Please try again in a moment.",
        ],
        "maintenance" => [
            "id" => "maintenance",
            "heading" => "Maintenance",
            "code" => "",
            "title" => "Scheduled maintenance",
            "description" => "We’re making updates. Check back shortly.",
        ],
    ];

    public string $contentWidth = "full";
    public string $tab = "not-found";

    public function get(Request $request): void
    {
        $tab = $request->query()->string("tab", "not-found");
        $this->tab = in_array($tab, ["not-found", "server-error", "maintenance"], true) ? $tab : "not-found";
    }
}
