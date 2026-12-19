<?php

declare(strict_types=1);

namespace Atom\View;

use RuntimeException;

abstract class TemplateException extends RuntimeException
{
    private bool $located = false;

    /** @internal Keep the innermost location as the error crosses enclosing elements. */
    final public function at(?TemplateLocation $location, int $lineOffset = 0): static
    {
        if (!$this->located && $location !== null) {
            $this->located = true;
            $this->file = $location->file;
            $this->line = $location->line + $lineOffset;
            $cause = $this->getPrevious();
            if ($cause !== null && str_ends_with($cause->getFile(), "eval()'d code")) {
                $this->line += max(0, $cause->getLine() - 1);
            }
            $this->message .= " in {$this->file}:{$this->line}";
        }
        return $this;
    }
}
