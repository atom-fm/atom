<?php

declare(strict_types=1);

namespace Atom\Page;

interface PageStateStoreInterface
{
    /** Return the value carried by the browser. */
    public function save(string $scope, string $state): string;

    /** Restore a previously issued value or reject it before deserialization. */
    public function load(string $scope, string $token): string;
}
