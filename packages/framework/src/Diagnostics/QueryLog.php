<?php

declare(strict_types=1);

namespace Atom\Diagnostics;

use Atom\Modules\DiagnosticPath;
use Atom\Orm\PdoConnection;
use Atom\Orm\QueryListenerInterface;
use ReflectionClass;
use WeakReference;

/** @internal */
final class QueryLog implements QueryListenerInterface
{
    public const int SLOW_MS = 100;

    public private(set) int $count = 0;
    public private(set) float $totalMs = 0;
    public private(set) int $duplicates = 0;
    public private(set) int $slow = 0;
    public private(set) int $historySlowCount = 0;

    /** @var list<array{sql: string, ms: float, source: ?string}> */
    public private(set) array $slowEntries = [];

    /** @var array<string, int> */
    private array $firstExecution = [];

    /** @var list<array{sql: string, ms: float, duplicateOf: ?int, slow: bool, source: ?array{label: string, file: string, line: int}}> */
    public private(set) array $entries = [];

    private readonly string $ormDirectory;
    /** @var list<array{WeakReference<PdoConnection>, ?QueryListenerInterface}> */
    private array $listeners = [];

    public function __construct(
        public readonly string $root,
        private readonly ?int $slowQueryMs = null,
        private readonly bool $toolbar = true
    ) {
        // Local Composer path repositories can put the ORM outside vendor/.
        $file = (string) (new ReflectionClass(PdoConnection::class))->getFileName();
        $this->ormDirectory = DiagnosticPath::normalize(dirname($file)) . "/";
    }

    public function attach(PdoConnection $connection): void
    {
        // DatabaseServices can expose the same instance through both connection types.
        $previous = $connection->swapQueryListener($this);
        if ($previous !== $this) {
            $this->listeners[] = [WeakReference::create($connection), $previous];
        }
    }

    public function detach(): void
    {
        foreach ($this->listeners as [$connection, $previous]) {
            $connection->get()?->swapQueryListener($previous);
        }
        $this->listeners = [];
    }

    public function record(string $sql, float $ms): void
    {
        $this->count++;
        $this->totalMs += $ms;
        $slowForHistory = $this->slowQueryMs !== null && $ms >= $this->slowQueryMs;
        if ($slowForHistory) {
            $this->historySlowCount++;
        }
        $save = $slowForHistory && $this->historySlowCount <= 100;
        $display = $this->toolbar && $this->count <= 100;
        $source = $save || $display ? $this->source() : null;
        if ($save) {
            $this->slowEntries[] = [
                "sql" => substr($sql, 0, 16384),
                "ms" => $ms,
                "source" => $source["label"] ?? null,
            ];
        }
        if (!$this->toolbar) {
            return;
        }
        // Keep only fingerprints for statements beyond the display limit.
        $key = hash("xxh128", trim($sql));
        $first = $this->firstExecution[$key] ?? null;
        if ($first === null) {
            $this->firstExecution[$key] = $this->count;
        } else {
            $this->duplicates++;
        }
        $slow = $ms >= self::SLOW_MS;
        if ($slow) {
            $this->slow++;
        }
        if ($display) {
            $this->entries[] = [
                "sql" => $sql,
                "ms" => $ms,
                "duplicateOf" => $first,
                "slow" => $slow,
                "source" => $source,
            ];
        }
    }

    /** @return array{label: string, file: string, line: int}|null */
    private function source(): ?array
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40) as $frame) {
            if (!isset($frame["file"], $frame["line"])) {
                continue;
            }
            $path = new DiagnosticPath($frame["file"], $this->root);
            if (str_starts_with($path->file, $this->ormDirectory) || !$path->isApplicationFile()) {
                continue;
            }
            return [
                "label" => ($path->relative ?? basename($path->file)) . ":" . $frame["line"],
                "file" => $path->file,
                "line" => $frame["line"],
            ];
        }
        return null;
    }
}
