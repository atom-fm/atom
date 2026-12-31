<?php

declare(strict_types=1);

namespace Atom\Tests\Page;

use Atom\Http\HttpException;
use Atom\Page\BrowserPageStateStore;
use Atom\Page\SessionPageStateStore;
use Atom\Session\SessionInterface;
use PHPUnit\Framework\TestCase;

final class PageStateStoreTest extends TestCase
{
    public function testSnapshotsAreScopedToTheIssuingPageAndKey(): void
    {
        foreach ([false, true] as $encrypted) {
            $store = new BrowserPageStateStore(random_bytes(32), $encrypted);
            $snapshot = $store->save("counter", "example.value");
            self::assertSame("example.value", $store->load("counter", $snapshot));
            $newStore = new BrowserPageStateStore(random_bytes(32), $encrypted);
            foreach ([[$store, "other"], [$newStore, "counter"]] as [$reader, $scope]) {
                try {
                    $reader->load($scope, $snapshot);
                    self::fail("Expected a snapshot rejection.");
                } catch (HttpException $error) {
                    self::assertSame(400, $error->status());
                }
            }
        }
    }

    public function testSessionRetainsOnlyTheLatest32Snapshots(): void
    {
        $entries = [];
        $session = $this->createStub(SessionInterface::class);
        $session->method("get")->willReturnCallback(static function () use (&$entries) {
            return $entries;
        });
        $session->method("put")->willReturnCallback(static function ($key, $value) use (&$entries) {
            $entries = $value;
        });
        $store = new SessionPageStateStore($session, new BrowserPageStateStore(random_bytes(32), true));
        for ($i = 0; $i <= 32; $i++) {
            $tokens[] = $store->save("counter", "value-$i");
        }
        self::assertCount(32, $entries);
        self::assertSame("value-1", $store->load("counter", $tokens[1]));
        self::assertSame("value-32", $store->load("counter", $tokens[32]));
        $this->expectException(HttpException::class);
        $store->load("counter", $tokens[0]);
    }
}
