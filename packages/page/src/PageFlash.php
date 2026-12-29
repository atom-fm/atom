<?php

declare(strict_types=1);

namespace Atom\Page;

trait PageFlash
{
    private string $pageMessage = "";

    /** @internal Populated by the host adapter before rendering. */
    public function restoreFlash(string $message): void
    {
        $this->pageMessage = $message;
    }

    public function hasFlash(): bool
    {
        return $this->pageMessage !== "";
    }

    public function flashMessage(): string
    {
        return $this->pageMessage;
    }
}
