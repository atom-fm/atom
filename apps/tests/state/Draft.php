<?php

declare(strict_types=1);

namespace BrowserTests;

use Atom\Page\PageAction;

final class Draft
{
    public function __construct(public readonly Item $item = new Item()) {}
}

final class Item
{
    public int $count = 0;
    public string $label = "empty";
    public bool $active = false;

    #[PageAction]
    public function add(int $amount, string $label, bool $active): void
    {
        $this->count += $amount;
        $this->label = $label;
        $this->active = $active;
    }

    public function summary(): string
    {
        return $this->label . "-" . $this->count . "-" . ($this->active ? "on" : "off");
    }
}
