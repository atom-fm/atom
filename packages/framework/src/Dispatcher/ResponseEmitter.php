<?php

declare(strict_types=1);

namespace Atom\Dispatcher;

use Atom\Http\HttpStatus;
use Atom\Http\Response;

class ResponseEmitter implements ResponseEmitterInterface
{
    public function emit(Response $response): void
    {
        $status = $response->getStatus();
        header("HTTP/1.1 {$status} " . $response->getReasonPhrase(), true, $status);
        foreach ($response->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                header("$name: $value", false);
            }
        }

        if ($status >= HttpStatus::Ok->value && !in_array(HttpStatus::tryFrom($status), [
            HttpStatus::NoContent, HttpStatus::ResetContent, HttpStatus::NotModified,
        ], true)) {
            $response->sendContent();
        }
    }
}
