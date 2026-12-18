<?php

declare(strict_types=1);

$loader = require dirname(__DIR__) . "/vendor/autoload.php";

$workspaceComponents = dirname(__DIR__, 3) . "/packages/components/src";
if (\Atom\Config\Env::string("APP_ENV", "local") === "local" && is_file($workspaceComponents . "/Components.php")) {
    $loader->addPsr4("Atom\\Components\\", $workspaceComponents, true);
}

(new Showcase\Application())->run();
