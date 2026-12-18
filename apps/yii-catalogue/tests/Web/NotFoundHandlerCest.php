<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class NotFoundHandlerCest
{
    public function nonExistentPage(WebTester $I): void
    {
        $I->wantTo('see 404 page.');
        $I->amOnPage('/non-existent-page');
        $I->canSeeResponseCodeIs(404);
        $I->see('404 · Page not found');
        $I->see('Workshop Supply');
        $I->see('The page /non-existent-page was not found.');
    }

    public function returnHome(WebTester $I): void
    {
        $I->wantTo('check "Go Back Home" link.');
        $I->amOnPage('/non-existent-page');
        $I->canSeeResponseCodeIs(404);
        $I->click('Go Back Home');
        $I->expectTo('see page home.');
        $I->see('Product catalogue');
    }
}
