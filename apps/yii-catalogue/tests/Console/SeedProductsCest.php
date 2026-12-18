<?php

declare(strict_types=1);

namespace App\Tests\Console;

use App\Tests\Support\ConsoleTester;

final readonly class SeedProductsCest
{
    public function base(ConsoleTester $I): void
    {
        $I->runApp('catalogue:seed');
        $I->canSeeResultCodeIs(0);
        $I->seeInShellOutput('sample products.');
    }
}
