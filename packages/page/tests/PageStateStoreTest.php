<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\InvalidPageStateException;
use Atom\Page\BrowserPageStateStore;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use Atom\Page\PageStateManager;
use Atom\Page\PageStateOptions;
use Atom\Page\StateSession;
use Atom\Page\State;
use Atom\Page\SessionPageStateStore;
use Atom\Page\StateSessionInterface;
use PHPUnit\Framework\TestCase;

final class PageStateStoreTest extends TestCase
{
    public function testSnapshotsRoundTripThroughAllStoresAndRedirectOnlyOnce(): void
    {
        foreach (["page", "session"] as $store) {
            foreach ([false, true] as $encrypt) {
                $values = [];
                $session = new StateSession(
                    static function ($key) use (&$values) { return $values[$key] ?? null; },
                    static function ($key, $value) use (&$values) { $values[$key] = $value; },
                );
                $manager = new PageStateManager($session, new PageStateOptions($store, $encrypt, bin2hex(random_bytes(32))));
                $model = new class {
                    #[State]
                    public int $count = 1;
                };
                $lifecycle = new PageLifecycle($model);
                $html = $lifecycle->respond(new PageRequest("GET"), null, \stdClass::class,
                    fn($finish) => $finish("<head></head>"), $manager);
                self::assertSame(1, preg_match('/name="atom-state" content="([^"]+)"/', $html, $matches));
                $snapshot = $manager->load($lifecycle->key, new PageRequest("POST", body: ["_state" => $matches[1]]));
                if ($store === "session") {
                    $entry = $values["_atom_page_snapshots"][$matches[1]];
                    self::assertSame($encrypt, str_starts_with($entry[1], "e1."));
                }
                $model->count = 0;
                $lifecycle->restore($snapshot);
                self::assertSame(1, $model->count);
                self::assertNull($manager->load($lifecycle->key, new PageRequest("GET")));
                $manager->redirect("next", $snapshot);
                self::assertSame($snapshot, $manager->load("next", new PageRequest("GET")));
                self::assertNull($manager->load("next", new PageRequest("GET")));
            }
        }
    }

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
                } catch (InvalidPageStateException $error) {
                    self::assertStringContainsString("Invalid page state", $error->getMessage());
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
        $this->expectException(InvalidPageStateException::class);
        $store->load("counter", $tokens[0]);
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
        new SessionPageStateStore($this->createStub(StateSessionInterface::class), maxCount: 0);
    }

    private function historySession(array &$entries): StateSessionInterface
    {
        $session = $this->createStub(StateSessionInterface::class);
        $session->method("get")->willReturnCallback(static function () use (&$entries) {
            return $entries;
        });
        $session->method("put")->willReturnCallback(static function ($key, $value) use (&$entries) {
            $entries = $value;
        });
        return $session;
    }
}
