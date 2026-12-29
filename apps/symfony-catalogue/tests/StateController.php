<?php

declare(strict_types=1);

namespace App\Tests;

use BrowserTests\Symfony\StatePage;

final class StateController
{
    public function __invoke(): StatePage
    {
        require_once dirname(__DIR__, 2) . "/tests/state/Symfony.php";
        return new StatePage();
    }
}
