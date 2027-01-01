<?php

declare(strict_types=1);

namespace Atom\Tests\Page;

use Atom\Page\BrowserPageStateStore;
use Atom\Page\JsonPageStateSerializer;
use Atom\Page\Page;
use Atom\Page\State;
use PHPUnit\Framework\TestCase;

final class PageStateStoreTest extends TestCase
{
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
}
