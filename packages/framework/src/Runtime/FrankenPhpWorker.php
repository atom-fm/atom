<?php

declare(strict_types=1);

namespace Atom\Runtime;

use Atom\Application;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final readonly class FrankenPhpWorker
{
    public function __construct(private Application $application)
    {
    }

    /** Zero lets FrankenPHP control the lifetime of the worker. */
    public function run(int $maxRequests = 0): void
    {
        if ($maxRequests < 0) {
            throw new InvalidArgumentException("The worker request limit cannot be negative.");
        }
        if (!function_exists("frankenphp_handle_request")) {
            throw new RuntimeException("Start this entry point with FrankenPHP in worker mode.");
        }

        $previous = ignore_user_abort(true);
        try {
            $this->application->initialize();
            $retire = false;
            $handler = function () use (&$retire): void {
                try {
                    $this->application->run();
                } catch (Throwable $failure) {
                    // Dispatch errors are rendered by Application. An escaping
                    // failure can mean cleanup failed, so discard this worker.
                    $retire = true;
                    error_log((string) $failure);
                    if (!headers_sent()) {
                        http_response_code(500);
                        echo "Internal Server Error";
                    }
                }
            };

            for ($count = 0; $maxRequests === 0 || $count < $maxRequests; ++$count) {
                $continue = \frankenphp_handle_request($handler);
                gc_collect_cycles();
                if (!$continue || $retire) {
                    break;
                }
            }
        } finally {
            try {
                $this->application->shutdown();
            } finally {
                ignore_user_abort((bool) $previous);
            }
        }
    }
}
