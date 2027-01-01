<?php

declare(strict_types=1);

namespace Atom\Di;

use Throwable;

/** @internal Only allocated when a disposable service is created. */
final class DisposalStack
{
    /** @var array<int, Disposable> */
    private array $services = [];

    public function add(Disposable $service): void
    {
        $this->services[spl_object_id($service)] = $service;
    }

    public function dispose(): void
    {
        $failure = null;
        while (($service = array_pop($this->services)) !== null) {
            try {
                $service->dispose();
            } catch (Throwable $error) {
                $failure ??= $error;
            }
        }
        if ($failure !== null) {
            throw $failure;
        }
    }
}
