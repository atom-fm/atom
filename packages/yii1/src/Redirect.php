<?php

declare(strict_types=1);

namespace Atom\Yii1;

/** Defer the Yii redirect until the page lifecycle has persisted state. */
final readonly class Redirect
{
    public function __construct(public string $url, public int $status = 303) {}
}
