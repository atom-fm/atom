<?php

declare(strict_types=1);

namespace Atom\Modules;

/** @internal */
final readonly class DiagnosticPath
{
    public string $file;
    public ?string $relative;

    public function __construct(string $file, ?string $root = null)
    {
        $this->file = self::normalize($file);
        $prefix = $root === null ? null : rtrim(self::normalize($root), "/") . "/";
        $this->relative = $prefix !== null && str_starts_with($this->file, $prefix)
            ? substr($this->file, strlen($prefix)) : null;
    }

    public static function normalize(string $path): string
    {
        return str_replace("\\", "/", $path);
    }

    public function isApplicationFile(): bool
    {
        // The project itself may live under a directory named vendor.
        return $this->file !== ""
            && !str_starts_with($this->file, self::normalize(dirname(__DIR__)) . "/")
            && !str_contains("/" . ($this->relative ?? $this->file), "/vendor/");
    }
}
