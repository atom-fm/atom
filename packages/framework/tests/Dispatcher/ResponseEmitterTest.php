<?php

declare(strict_types=1);

namespace Atom\Tests\Dispatcher;

use Atom\Dispatcher\ResponseEmitter;
use Atom\Http\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ResponseEmitterTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBodylessStatusesSkipBufferedContentAndStreamCallbacks(): void
    {
        $emitter = new ResponseEmitter();
        $this->expectOutputString("normal response");

        foreach ([103, 204, 205, 304] as $status) {
            $emitter->emit((new Response())->status($status)->content("unexpected"));
            $emitter->emit((new Response())->status($status)->stream(static function (callable $write): void {
                self::fail("The emitter must skip the stream callback for a bodyless response.");
            }));
        }

        $emitter->emit((new Response())->content("normal response"));
    }
}
