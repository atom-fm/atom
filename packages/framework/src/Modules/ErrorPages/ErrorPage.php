<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages;

use Atom\Http\Request;
use Throwable;

final readonly class ErrorPage
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public string $title,
        public string $message,
        public ?string $id,
        public Request $request,
        public array $headers = [],
        public ?Throwable $exception = null
    ) {
    }

    /** @return list<Throwable> Previous exceptions, starting with the original cause. */
    public function causes(): array
    {
        $causes = [];
        for ($cause = $this->exception?->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
            $causes[] = $cause;
        }
        return array_reverse($causes);
    }
}
