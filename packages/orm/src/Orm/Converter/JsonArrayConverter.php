<?php

declare(strict_types=1);

namespace Atom\Database\Orm\Converter;

use Atom\Database\Orm\ColumnConverterInterface;
use UnexpectedValueException;

/** Maps a JSON list to a PHP list. Nested JSON objects remain objects. */
final class JsonArrayConverter implements ColumnConverterInterface
{
    public function fromDatabase(mixed $value): mixed
    {
        if ($value === null) return null;
        if (!is_string($value)) throw new UnexpectedValueException("JSON array storage must be a string or NULL.");
        $decoded = json_decode($value, flags: JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) throw new UnexpectedValueException("Expected a JSON array.");
        return $decoded;
    }

    public function toDatabase(mixed $value): mixed
    {
        if ($value === null) return null;
        if (!is_array($value) || !array_is_list($value)) throw new UnexpectedValueException("Expected a PHP list for a JSON array column.");
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }
}
