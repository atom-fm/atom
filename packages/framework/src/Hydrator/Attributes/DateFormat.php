<?php

declare(strict_types=1);

namespace Atom\Hydrator\Attributes;

use Atom\Hydrator\Exception\HydrationException;
use Atom\Hydrator\ValueTransformerInterface;
use DateTimeImmutable;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final readonly class DateFormat implements ValueTransformerInterface
{
    public function __construct(public string $format)
    {
    }

    public function transform(mixed $value): mixed
    {
        if (!is_scalar($value)) {
            return $value;
        }

        if (!str_contains((string) $value, "\0")) {
            $date = DateTimeImmutable::createFromFormat($this->format, (string) $value);
            if ($date === false) {
                return $value;
            }

            // PHP can normalize impossible dates such as 31 February and only emit a warning.
            if (DateTimeImmutable::getLastErrors() === false) {
                return $date;
            }
        }

        throw new HydrationException("Expected a valid date in format '{$this->format}'.");
    }
}
