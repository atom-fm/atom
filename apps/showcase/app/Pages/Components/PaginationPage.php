<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Http\Request;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/pagination", name: "showcase.components.pagination")]
final class PaginationPage extends AppPage
{
    public string $title = "Pagination - Atom Components";

    public int $page = 1;

    #[State]
    public int $localPage = 2;

    public int $total = 8;

    public int $compactPage = 6;

    public int $compactTotal = 12;
    public int $chapter = 2;

    /** @var array<int, string> */
    public array $chapters = [1 => "Choose a report", 2 => "Set the date range", 3 => "Export the report"];

    public function get(Request $request): void
    {
        $this->page = min(max(1, $request->query()->int("page", 1)), $this->total);
        $this->compactPage = min(max(1, $request->query()->int("compactPage", 6)), $this->compactTotal);
        $this->chapter = min(max(1, $request->query()->int("chapter", 2)), count($this->chapters));
    }

    #[PageAction("setLocalPage")]
    public function setLocalPage(int $page): void
    {
        $this->localPage = min(max(1, $page), $this->total);
    }
}
