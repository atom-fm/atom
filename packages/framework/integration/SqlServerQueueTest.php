<?php

declare(strict_types=1);

namespace Atom\Tests\Integration;

use Atom\Config\Config;
use Atom\Database\Connection;
use Atom\Database\DatabaseServices;
use Atom\Database\Migration\Migrator;
use Atom\Di\ServiceProviderRegistry;
use Atom\Orm\QueryListenerInterface;
use Atom\Queue\DatabaseQueue;
use Atom\Queue\JobEnvelope;
use Atom\Queue\ReservedJob;
use Atom\Support\Paths;
use PHPUnit\Framework\TestCase;

final class SqlServerQueueTest extends TestCase
{
    public function testOnlyOneWorkerCanClaimTheSameJob(): void
    {
        $host = getenv("ATOM_SQLSERVER_TEST_HOST");
        if (!$host) {
            self::markTestSkipped("Set ATOM_SQLSERVER_TEST_HOST to an instance where the test can create a database.");
        }
        $user = getenv("ATOM_SQLSERVER_TEST_USER") ?: null;
        $password = getenv("ATOM_SQLSERVER_TEST_PASSWORD") ?: null;
        $admin = Connection::sqlServer("master", $host, $user, $password);
        $name = "atom_queue_test_" . bin2hex(random_bytes(10));
        $admin->execute("CREATE DATABASE [{$name}]");
        try {
            $config = Config::fromEnv([
                "DB_DRIVER" => "sqlsrv", "DB_DATABASE" => $name, "DB_HOST" => $host,
                "DB_USERNAME" => $user, "DB_PASSWORD" => $password,
            ]);
            $paths = (new Paths(__DIR__))->alias("migrations", __DIR__ . "/../src/Queue/Resources")
                ->alias("seeders", __DIR__);
            $services = ServiceProviderRegistry::create()->add(DatabaseServices::fromConfig($config, $paths))->injector();
            $connection = $services->get(Connection::class);
            $runner = $services->get(Migrator::class);
            self::assertSame(1, $runner->run()->count());

            $first = new DatabaseQueue($connection);
            $second = new DatabaseQueue(new Connection($connection->driver()));
            $first->push(new JobEnvelope("job", "default", "example", ["x" => 1], 0, time(), time()));

            // Let the second session claim the candidate between the first session's SELECT and UPDATE.
            $listener = new class ($second) implements QueryListenerInterface {
                public ?ReservedJob $claimed = null;

                public function __construct(private DatabaseQueue $queue) {}

                public function record(string $sql, float $ms): void
                {
                    if ($this->claimed === null && str_starts_with($sql, "SELECT")) {
                        $this->claimed = $this->queue->reserve("default", 60);
                    }
                }
            };
            self::assertNull($connection->withQueryListener($listener, fn() => $first->reserve("default", 60)));
            self::assertNotNull($listener->claimed);
            self::assertSame(1, $listener->claimed->job->attempts);
            $second->release($listener->claimed);
            $retried = $first->reserve("default", 60);
            self::assertNotNull($retried);
            self::assertSame(2, $retried->job->attempts);
            $first->complete($retried);
            self::assertNull($second->reserve("default", 60));
            self::assertSame(1, $runner->rollback()->count());
        } finally {
            $admin->execute("ALTER DATABASE [{$name}] SET SINGLE_USER WITH ROLLBACK IMMEDIATE");
            $admin->execute("DROP DATABASE [{$name}]");
        }
    }
}
