<?php

declare(strict_types=1);

namespace Atom\Http;

use RuntimeException;
use Throwable;

class HttpException extends RuntimeException implements HttpExceptionInterface
{
    /**
     * @param array<string, string> $httpHeaders
     */
    public function __construct(
        private readonly int $httpStatus,
        string $message = "",
        private readonly array $httpHeaders = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function statusFor(Throwable $exception): int
    {
        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->status();
            if ($status >= HttpStatus::BadRequest->value && $status <= 599) {
                return $status;
            }
        }
        return HttpStatus::InternalServerError->value;
    }

    public function status(): int
    {
        return $this->httpStatus;
    }

    public function headers(): array
    {
        return $this->httpHeaders;
    }
}
