<?php

declare(strict_types=1);

namespace Atom\Diagnostics;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class DiagnosticStore
{
    private const int APPLICATION_ID = 0x41544F4D; // ATOM
    private const int SCHEMA_VERSION = 2;
    private const string ROUTE_LABEL = "coalesce(r.route, 'Unmatched')";

    private ?PDO $database = null;
    public private(set) ?string $lastError = null;

    public function __construct(
        private readonly string $path,
        public readonly int $slowQueryMs = 100,
        private readonly int $retentionDays = 7
    ) {
        if (trim($path) === "" || $slowQueryMs < 0 || $retentionDays < 1) {
            throw new InvalidArgumentException("Diagnostics requires a database path, a non-negative slow query threshold and at least one day of retention.");
        }
    }

    /** @internal Persist one complete request or leave the database unchanged. */
    public function record(RequestProfile $profile, string $method, ?string $route, int $status): void
    {
        $queries = $profile->queries;
        $logs = $profile->logs;
        $views = $profile->views;
        $summary = [
            $profile->startedAt, $method, $route, $status, $profile->elapsedMs(), memory_get_peak_usage(),
            $queries->count ?? 0, $queries->totalMs ?? 0, $queries->historySlowCount ?? 0,
            $logs->count, $logs->warnings, $logs->errors, $views->templateCount, $views->componentCount,
        ];
        try {
            $db = $this->connection();
            $db->beginTransaction();
            $db->prepare("INSERT INTO requests
                (started_at, method, route, status, duration_ms, peak_bytes, query_count, query_ms, slow_count,
                 log_count, warnings, errors, template_count, component_count)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute($summary);
            $id = (int) $db->lastInsertId();
            $this->insertEntries($id, "logs", $logs->entries, [
                "logged_at" => "timestamp", "level" => "level", "message" => "message", "context" => "context",
            ]);
            $this->insertEntries($id, "slow_queries", $queries->slowEntries ?? [], [
                "sql" => "sql", "duration_ms" => "ms", "source" => "source",
            ]);
            $this->insertEntries($id, "exceptions", $logs->exceptions, [
                "type" => "type", "file" => "file", "line" => "line", "error_id" => "error_id",
            ]);
            $this->prune();
            $db->commit();
            $this->lastError = null;
        } catch (Throwable $error) {
            // Do not log through the same pipeline that just failed.
            $this->lastError = $error->getMessage();
            try {
                if (isset($db) && $db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (Throwable) {
                $this->database = null;
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @param array<string, string> $fields Database column to collector field.
     */
    private function insertEntries(int $requestId, string $table, array $entries, array $fields): void
    {
        if ($entries === []) {
            return;
        }

        $columns = implode(", ", array_keys($fields));
        $placeholders = str_repeat(", ?", count($fields));
        $insert = $this->connection()->prepare(
            "INSERT INTO {$table} (request_id, {$columns}) VALUES (?{$placeholders})"
        );
        foreach ($entries as $entry) {
            $values = [$requestId];
            foreach ($fields as $key) {
                $values[] = $entry[$key];
            }
            $insert->execute($values);
        }
    }

    /** @return list<array<string, mixed>> */
    public function requests(int $limit = 50, int $offset = 0): array
    {
        return $this->rows("requests", null, $limit, $offset);
    }

    /** @return array<string, mixed>|null */
    public function request(int $id): ?array
    {
        $statement = $this->connection()->prepare("SELECT * FROM requests WHERE id = ?");
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    /** @return list<array<string, int|float>> */
    public function activity(float $from, float $until, int $buckets): array
    {
        if ($until <= $from || $buckets < 1) {
            throw new InvalidArgumentException("Expected a positive diagnostics interval and bucket count.");
        }

        $statement = $this->connection()->prepare(<<<SQL
            SELECT CAST((started_at - ?) / ? AS INTEGER) AS bucket,
                   COUNT(*) AS total, SUM(duration_ms) AS duration, SUM(slow_count) AS slow,
                   SUM(status BETWEEN 100 AND 199) AS informational,
                   SUM(status BETWEEN 200 AND 299) AS success,
                   SUM(status BETWEEN 300 AND 399) AS redirects,
                   SUM(status BETWEEN 400 AND 499) AS client,
                   SUM(status BETWEEN 500 AND 599) AS server
            FROM requests WHERE started_at >= ? AND started_at < ?
            GROUP BY bucket ORDER BY bucket
            SQL);
        $statement->execute([$from, ($until - $from) / $buckets, $from, $until]);
        return $statement->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function recentRequests(
        float $from,
        float $until,
        int $limit = 10,
        int $offset = 0,
        ?string $route = null,
        ?string $method = null,
        ?int $status = null
    ): array {
        return $this->page(
            "SELECT r.*, (SELECT COUNT(*) FROM exceptions e WHERE e.request_id = r.id) AS exception_count
             FROM requests r",
            $limit, $offset,
            orderBy: "r.started_at DESC, r.id DESC",
            where: [
                "r.started_at >= ?" => $from, "r.started_at < ?" => $until,
                "r.method = ?" => $method, "r.status = ?" => $status,
            ],
            search: [self::ROUTE_LABEL => $route],
        );
    }

    /** @return list<array{method: string, status: int}> */
    public function requestFilterOptions(float $from, float $until): array
    {
        $statement = $this->connection()->prepare(
            "SELECT DISTINCT method, status FROM requests WHERE started_at >= ? AND started_at < ?"
        );
        $statement->execute([$from, $until]);
        return $statement->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function logs(?int $requestId = null, int $limit = 50, int $offset = 0): array
    {
        return $this->rows("logs", $requestId, $limit, $offset);
    }

    /** @return list<array<string, mixed>> */
    public function logsBetween(
        float $from,
        float $until,
        ?string $level,
        int $limit,
        int $offset = 0,
        ?string $message = null,
        ?string $context = null,
        ?string $route = null
    ): array {
        // Normalize ISO timestamps with different UTC offsets before comparing and sorting.
        return $this->page(
            "SELECT l.request_id, l.logged_at, l.level, l.message, l.context, r.method, r.route
             FROM logs l JOIN requests r ON r.id = l.request_id",
            $limit, $offset,
            orderBy: "julianday(l.logged_at) DESC, l.id DESC",
            where: [
                "julianday(l.logged_at) >= julianday(?, 'unixepoch')" => $from,
                "julianday(l.logged_at) < julianday(?, 'unixepoch')" => $until,
                "l.level = ?" => $level,
            ],
            search: ["l.message" => $message, "l.context" => $context, self::ROUTE_LABEL => $route],
        );
    }

    /** @return list<array<string, mixed>> */
    public function slowQueries(?int $requestId = null, int $limit = 50, int $offset = 0): array
    {
        return $this->rows("slow_queries", $requestId, $limit, $offset);
    }

    /** @return list<array<string, mixed>> */
    public function slowQueriesBetween(
        float $from,
        float $until,
        int $limit,
        int $offset = 0,
        ?string $sql = null,
        ?string $route = null,
        ?float $minMs = null
    ): array {
        return $this->page(
            "SELECT q.request_id, q.sql, q.duration_ms, q.source, r.started_at, r.method, r.route
             FROM requests r JOIN slow_queries q ON q.request_id = r.id",
            $limit, $offset,
            orderBy: "r.started_at DESC, r.id DESC, q.id DESC",
            where: [
                "r.started_at >= ?" => $from, "r.started_at < ?" => $until,
                "q.duration_ms >= ?" => $minMs,
            ],
            search: ["q.sql" => $sql, self::ROUTE_LABEL => $route],
        );
    }

    /** @return list<array<string, mixed>> */
    public function exceptions(?int $requestId = null, int $limit = 50, int $offset = 0): array
    {
        return $this->rows("exceptions", $requestId, $limit, $offset);
    }

    /** @return list<array<string, mixed>> */
    public function exceptionsBetween(
        float $from,
        float $until,
        int $limit,
        int $offset = 0,
        ?string $type = null,
        ?string $file = null,
        ?string $route = null
    ): array {
        return $this->page(
            "SELECT e.type, e.file, e.line, e.error_id, e.request_id, r.started_at, r.method, r.route, r.status
             FROM requests r JOIN exceptions e ON e.request_id = r.id",
            $limit, $offset,
            orderBy: "r.started_at DESC, r.id DESC, e.id DESC",
            where: ["r.started_at >= ?" => $from, "r.started_at < ?" => $until],
            search: ["e.type" => $type, "e.file" => $file, self::ROUTE_LABEL => $route],
        );
    }

    public function prune(): int
    {
        $delete = $this->connection()->prepare("DELETE FROM requests WHERE started_at < ?");
        $delete->execute([time() - 86400 * $this->retentionDays]);
        return $delete->rowCount();
    }

    public function clear(): void
    {
        $this->connection()->exec("DELETE FROM requests");
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $table, ?int $requestId, int $limit, int $offset): array
    {
        return $this->page(
            "SELECT * FROM {$table}",
            $limit, $offset,
            orderBy: "id DESC",
            where: ["request_id = ?" => $requestId],
        );
    }

    /**
     * SQL fragments come from the store. Only values are supplied by callers.
     *
     * @param array<string, int|float|string|null> $where Predicates with one placeholder each.
     * @param array<string, string|null> $search Text expressions to search literally.
     * @return list<array<string, mixed>>
     */
    private function page(
        string $select,
        int $limit,
        int $offset,
        string $orderBy,
        array $where,
        array $search = []
    ): array {
        foreach ($search as $column => $term) {
            $where["instr(lower({$column}), lower(?)) > 0"] = $term;
        }

        $conditions = array_filter($where, static fn($value) => $value !== null);
        $filter = $conditions === [] ? "" : " WHERE " . implode(" AND ", array_keys($conditions));
        $statement = $this->connection()->prepare("{$select}{$filter} ORDER BY {$orderBy} LIMIT ? OFFSET ?");
        $statement->execute([...array_values($conditions), max(1, min(100, $limit)), max(0, $offset)]);
        return $statement->fetchAll();
    }

    private function connection(): PDO
    {
        if ($this->database !== null) {
            return $this->database;
        }

        $directory = dirname($this->path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create the diagnostics directory.");
        }

        // Keep diagnostics independent of application transactions and query capture.
        $db = new PDO("sqlite:" . $this->path, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec("PRAGMA busy_timeout = 50; PRAGMA foreign_keys = ON");
        if ($this->schemaVersion($db) < self::SCHEMA_VERSION) {
            $this->upgradeSchema($db);
        }

        return $this->database = $db;
    }

    private function schemaVersion(PDO $db): int
    {
        $id = (int) $db->query("PRAGMA application_id")->fetchColumn();
        if ($id === 0) {
            return 0;
        }
        if ($id !== self::APPLICATION_ID) {
            throw new RuntimeException("Diagnostics requires a dedicated SQLite database.");
        }
        $version = (int) $db->query("PRAGMA user_version")->fetchColumn();
        if ($version < 1 || $version > self::SCHEMA_VERSION) {
            throw new RuntimeException("Unsupported diagnostics schema version.");
        }
        return $version;
    }

    private function upgradeSchema(PDO $db): void
    {
        // Another worker may have upgraded the file while we waited for the write lock.
        $db->exec("BEGIN IMMEDIATE");
        try {
            $version = $this->schemaVersion($db);
            if ($version === 0) {
                if ((int) $db->query("PRAGMA user_version")->fetchColumn() !== 0
                    || $db->query("SELECT 1 FROM sqlite_master LIMIT 1")->fetchColumn()) {
                    throw new RuntimeException("Diagnostics requires a dedicated SQLite database.");
                }
                $db->exec(self::SCHEMA_V1);
                $db->exec("PRAGMA application_id = " . self::APPLICATION_ID);
            }
            if ($version < 2) {
                $db->exec("CREATE INDEX IF NOT EXISTS logs_time ON logs(julianday(logged_at))");
                $db->exec("PRAGMA user_version = " . self::SCHEMA_VERSION);
            }
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
    }

    private const string SCHEMA_V1 = <<<'SQL'
        CREATE TABLE requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT, started_at REAL NOT NULL,
            method TEXT NOT NULL, route TEXT, status INTEGER NOT NULL,
            duration_ms REAL NOT NULL, peak_bytes INTEGER NOT NULL,
            query_count INTEGER NOT NULL, query_ms REAL NOT NULL, slow_count INTEGER NOT NULL,
            log_count INTEGER NOT NULL, warnings INTEGER NOT NULL, errors INTEGER NOT NULL,
            template_count INTEGER NOT NULL, component_count INTEGER NOT NULL
        );
        CREATE INDEX requests_started ON requests(started_at);
        CREATE TABLE logs (
            id INTEGER PRIMARY KEY, request_id INTEGER NOT NULL REFERENCES requests(id) ON DELETE CASCADE,
            logged_at TEXT NOT NULL, level TEXT NOT NULL, message TEXT NOT NULL, context TEXT NOT NULL
        );
        CREATE INDEX logs_request ON logs(request_id);
        CREATE TABLE slow_queries (
            id INTEGER PRIMARY KEY, request_id INTEGER NOT NULL REFERENCES requests(id) ON DELETE CASCADE,
            sql TEXT NOT NULL, duration_ms REAL NOT NULL, source TEXT
        );
        CREATE INDEX slow_queries_request ON slow_queries(request_id);
        CREATE TABLE exceptions (
            id INTEGER PRIMARY KEY, request_id INTEGER NOT NULL REFERENCES requests(id) ON DELETE CASCADE,
            type TEXT NOT NULL, file TEXT NOT NULL, line INTEGER NOT NULL, error_id TEXT
        );
        CREATE INDEX exceptions_request ON exceptions(request_id);
        SQL;
}
