<?php

declare(strict_types=1);

namespace Atom\Tests\Page;

use Atom\Http\HttpException;
use Atom\Page\BrowserPageStateStore;
use Atom\Page\JsonPageStateSerializer;
use Atom\Page\Page;
use Atom\Page\State;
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
        $session = $this->historySession($entries);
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

    public function testEncryptedSnapshotsUseJsonAndRestoreLegacyState(): void
    {
        $page = new class extends Page {
            #[State]
            public string $text = "example";
        };
        $serializer = new JsonPageStateSerializer();
        $store = new BrowserPageStateStore(random_bytes(32), true);
        $legacy = $serializer->serialize($page);
        $json = $serializer->serializeForEncryption($page);
        self::assertSame('{"text":"example"}', $json);
        self::assertLessThan(strlen($store->save("test", $legacy)), strlen($store->save("test", $json)));
        foreach ([$legacy, $json] as $state) {
            $page->text = "";
            $serializer->deserialize($page, $store->load("test", $store->save("test", $state)));
            self::assertSame("example", $page->text);
        }
    }

    public function testHistoryLimitsUseStoredBytesAndEvictOldestFirst(): void
    {
        foreach ([null, new BrowserPageStateStore(random_bytes(32), true)] as $protection) {
            $entries = [];
            $session = $this->historySession($entries);
            $store = new SessionPageStateStore($session, $protection, maxCount: 2);
            $store->save("page", "a");
            $second = $store->save("page", "b");
            $third = $store->save("page", "c");
            self::assertSame([$second, $third], array_keys($entries));
            $limit = strlen(serialize($entries));
            $store = new SessionPageStateStore($session, $protection, maxBytes: $limit);
            $fourth = $store->save("page", "d");
            self::assertSame([$third, $fourth], array_keys($entries));
            self::assertSame($limit, strlen(serialize($entries)));
            $fifth = $store->save("page", str_repeat("e", 32));
            self::assertSame([$fifth], array_keys($entries));
            self::assertLessThanOrEqual($limit, strlen(serialize($entries)));
            try {
                $store->save("page", str_repeat("z", $limit));
                self::fail("Expected oversized state to be rejected.");
            } catch (\LengthException) {
                self::assertSame(str_repeat("e", 32), $store->load("page", $fifth));
            }
        }
    }

    public function testInvalidLimitsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SessionPageStateStore($this->createStub(SessionInterface::class), maxCount: 0);
    }

    private function historySession(array &$entries): SessionInterface
    {
        $session = $this->createStub(SessionInterface::class);
        $session->method("get")->willReturnCallback(static function () use (&$entries) {
            return $entries;
        });
        $session->method("put")->willReturnCallback(static function ($key, $value) use (&$entries) {
            $entries = $value;
        });
        return $session;
    }
}
