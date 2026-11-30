<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\Fragment;

/** @internal */
trait IconSlot
{
    private function renderIconSlot(): ?string
    {
        if ($this->icon instanceof Fragment) {
            return $this->icon->render();
        }

        if ($this->icon === null || $this->icon === "") {
            return null;
        }

        return Icon::from($this->icon, $this->paths, $this->icons)->render();
    }
}
