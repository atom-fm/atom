<?php

declare(strict_types=1);

use Atom\Yii3\AtomAssets;
use Atom\Yii3\PageRoutes;
use Yiisoft\Router\Group;

$directories = [dirname(__DIR__, 2) . "/src/Web/Catalogue"];
if (getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server") {
    $directories[] = dirname(__DIR__, 2) . "/tests/Pages";
}

return [
    Group::create()->routes(...AtomAssets::routes()),
    Group::create()->routes(...PageRoutes::discover(...$directories)),
];
