<?php

declare(strict_types=1);

namespace Atom\Components;

/** Optional contract for a field model or page that supplies validation errors. */
interface FieldErrorsProvider
{
    public function errors(): object;
}
