<?php

declare(strict_types=1);

namespace Atom\Database\Lock;

final readonly class FileLockManager implements LockManagerInterface
{
    public function __construct(private string $directory, private ?string $scope = null)
    {
    }

    public function acquire(string $name): ?Lock
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0777, true) && !is_dir($this->directory)) {
            return null;
        }

        $handle = fopen($this->directory . DIRECTORY_SEPARATOR . $this->fileName($name), "c+");
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            return null;
        }

        return new Lock(static function () use ($handle): void {
            flock($handle, LOCK_UN);
            fclose($handle);
        });
    }

    private function fileName(string $name): string
    {
        if ($this->scope !== null) {
            return "atom-" . hash("sha256", $this->scope . "\0" . $name) . ".lock";
        }

        return preg_replace('/[^A-Za-z0-9_.-]+/', "_", $name) . ".lock";
    }
}
