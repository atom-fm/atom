<?php

declare(strict_types=1);

use Atom\Laravel\AtomAssets;
use Atom\Laravel\PageRoutes;

AtomAssets::routes();

$directories = [app_path("Pages")];
if (getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server") {
    $directories[] = base_path("tests/Pages");
}
PageRoutes::discover(...$directories);
