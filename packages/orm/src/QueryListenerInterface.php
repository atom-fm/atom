<?php

declare(strict_types=1);

namespace Atom\Orm;

interface QueryListenerInterface
{
    /** Receives the statement SQL without bound values and execution time in milliseconds. */
    public function record(string $sql, float $ms): void;
}
