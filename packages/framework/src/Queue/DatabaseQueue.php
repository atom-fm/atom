<?php

declare(strict_types=1);

namespace Atom\Queue;

use Atom\Database\Connection;
use Atom\Sql\Op;
use Atom\Sql\Query;
use JsonException;
use Throwable;

final readonly class DatabaseQueue implements DeferrableQueueInterface
{
    // Legacy payloads are JSON. This prefix distinguishes envelopes with execution metadata.
    private const string METADATA_PREFIX = "atom-overlap:";

    public function __construct(
        private Connection $connection,
        private string $table = "atom_jobs",
        private string $failedTable = "atom_failed_jobs"
    ) {
        $this->identifier($this->table);
        $this->identifier($this->failedTable);
    }

    public function push(JobEnvelope $job): void
    {
        $this->connection->execute(
            Query::insert($this->table)->values([
                "id" => $job->id,
                "queue" => $job->queue,
                "type" => $job->type,
                "payload" => $this->payloadJson($job),
                "attempts" => $job->attempts,
                "available_at" => $job->availableAt,
                "reserved_at" => null,
                "reservation_id" => null,
                "created_at" => $job->createdAt,
            ])
        );
    }

    public function reserve(string $queue, int $retryAfter): ?ReservedJob
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $now = time();
            $expired = $now - max(1, $retryAfter);
            $row = $this->connection->first(
                Query::select($this->table)
                    ->columns("id", "queue", "type", "payload", "attempts", "available_at", "reserved_at", "reservation_id", "created_at")
                    ->where("queue", $queue)
                    ->where("available_at", Op::lte($now))
                    ->whereExp("(reserved_at IS NULL OR reserved_at <= :expired)", ["expired" => $expired])
                    ->orderBy("available_at", "id")
                    ->limit(1)
            );
            if ($row === null) {
                return null;
            }

            $reservationId = bin2hex(random_bytes(16));
            $affected = $this->connection->execute(
                Query::update($this->table)
                    ->set(["reserved_at" => $now, "reservation_id" => $reservationId, "attempts" => (int) $row["attempts"] + 1])
                    ->where("id", $row["id"])
                    ->where("available_at", Op::lte($now))
                    ->where("attempts", (int) $row["attempts"])
                    ->whereExp("(reserved_at IS NULL OR reserved_at <= :expired)", ["expired" => $expired])
            );
            if ($affected === 1) {
                $job = $this->job($row)->reserved($reservationId, $now);
                return new ReservedJob($job, $reservationId);
            }
        }

        return null;
    }

    public function complete(ReservedJob $job): void
    {
        $this->deleteReserved($job, "complete");
    }

    public function release(ReservedJob $job, int $delay = 0): void
    {
        $affected = $this->connection->execute(
            Query::update($this->table)
                ->set(["available_at" => time() + max(0, $delay), "reserved_at" => null, "reservation_id" => null])
                ->where("id", $job->job->id)
                ->where("reservation_id", $job->reservationId)
        );
        $this->checkOwnership($affected, $job, "release");
    }

    public function defer(ReservedJob $job, int $delay): void
    {
        $quote = $this->connection->quoteIdentifier(...);
        $attempts = $quote("attempts");
        $affected = $this->connection->execute(
            "UPDATE {$quote($this->table)} SET {$quote('available_at')} = :available_at, {$quote('reserved_at')} = NULL,"
            . " {$quote('reservation_id')} = NULL, {$attempts} = {$attempts} - 1"
            . " WHERE {$quote('id')} = :id AND {$quote('reservation_id')} = :reservation_id",
            ["available_at" => time() + max(0, $delay), "id" => $job->job->id, "reservation_id" => $job->reservationId]
        );
        $this->checkOwnership($affected, $job, "defer");
    }

    public function fail(ReservedJob $job, Throwable $exception): void
    {
        $this->connection->transaction(function () use ($job, $exception): void {
            $this->deleteReserved($job, "fail");
            $this->connection->execute(
                Query::insert($this->failedTable)->values([
                    "id" => $job->job->id,
                    "queue" => $job->job->queue,
                    "type" => $job->job->type,
                    "payload" => $this->payloadJson($job->job),
                    "attempts" => $job->job->attempts,
                    "exception" => $exception::class . ": " . $exception->getMessage(),
                    "failed_at" => time(),
                ])
            );
        });
    }

    public function failed(string $queue = "default"): array
    {
        $rows = $this->connection->all(
            Query::select($this->failedTable)
                ->columns("id", "queue", "type", "payload", "attempts", "exception", "failed_at")
                ->where("queue", $queue)->orderByDesc("failed_at")->orderBy("id")
        );

        return array_map(function (array $row): FailedJob {
            [$payload, $overlapKey] = $this->decodePayload((string) $row["payload"]);
            $job = new JobEnvelope(
                (string) $row["id"],
                (string) $row["queue"],
                (string) $row["type"],
                $payload,
                (int) $row["attempts"],
                0,
                0,
                overlapKey: $overlapKey
            );
            return new FailedJob($job, (string) $row["exception"], (int) $row["failed_at"]);
        }, $rows);
    }

    /** @param array<string, mixed> $row */
    private function job(array $row): JobEnvelope
    {
        [$payload, $overlapKey] = $this->decodePayload((string) $row["payload"]);
        return new JobEnvelope(
            (string) $row["id"],
            (string) $row["queue"],
            (string) $row["type"],
            $payload,
            (int) $row["attempts"],
            (int) $row["available_at"],
            (int) $row["created_at"],
            $row["reserved_at"] === null ? null : (int) $row["reserved_at"],
            $row["reservation_id"] === null ? null : (string) $row["reservation_id"],
            $overlapKey
        );
    }

    /** @return array{array<string, mixed>, ?string} */
    private function decodePayload(string $payload): array
    {
        $hasMetadata = str_starts_with($payload, self::METADATA_PREFIX);
        if ($hasMetadata) {
            $payload = substr($payload, strlen(self::METADATA_PREFIX));
        }
        try {
            $decoded = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new QueueException("Cannot decode database job payload.", previous: $exception);
        }

        if (!is_array($decoded)) {
            throw new QueueException("Database job payload must be an object.");
        }
        if (!$hasMetadata) {
            return [$decoded, null];
        }
        if (!is_array($decoded["payload"] ?? null) || !is_string($decoded["overlapKey"] ?? null)) {
            throw new QueueException("Database job overlap metadata is invalid.");
        }
        return [$decoded["payload"], $decoded["overlapKey"]];
    }

    private function payloadJson(JobEnvelope $job): string
    {
        try {
            if ($job->overlapKey === null) {
                return json_encode($job->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            }
            return self::METADATA_PREFIX . json_encode(
                ["payload" => $job->payload, "overlapKey" => $job->overlapKey],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
            );
        } catch (JsonException $exception) {
            throw new QueueException("Cannot encode database job '{$job->id}'.", previous: $exception);
        }
    }

    private function deleteReserved(ReservedJob $job, string $operation): void
    {
        $affected = $this->connection->execute(Query::delete($this->table)
            ->where("id", $job->job->id)->where("reservation_id", $job->reservationId));
        $this->checkOwnership($affected, $job, $operation);
    }

    private function checkOwnership(int $affected, ReservedJob $job, string $operation): void
    {
        if ($affected !== 1) {
            throw new ReservationLostException("Cannot {$operation} job '{$job->job->id}'; its reservation is no longer owned.");
        }
    }

    private function identifier(string $identifier): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier) !== 1) {
            throw new QueueException("Invalid queue table '{$identifier}'.");
        }
    }
}
