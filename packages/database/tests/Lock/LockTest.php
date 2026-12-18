<?php

declare(strict_types=1);

namespace Atom\Tests\Database\Lock;

use Atom\Database\Connection;
use Atom\Database\Driver\SqliteDriver;
use Atom\Database\Lock\FileLockManager;
use PHPUnit\Framework\TestCase;

final class LockTest extends TestCase
{
    public function testMemoryLocksBelongToTheConnectionEvenWhenSharingADriver(): void
    {
        $driver = SqliteDriver::memory();
        $first = new Connection($driver);
        $second = new Connection($driver);
        $lock = $driver->lockManager($first)->acquire("migrations");

        self::assertNotNull($lock);
        self::assertNull($driver->lockManager($first)->acquire("migrations"));
        self::assertNotNull($driver->lockManager($second)->acquire("migrations"));
        self::assertNotNull($driver->lockManager($first)->acquire("other"));
        $lock->release();
        self::assertNotNull($driver->lockManager($first)->acquire("migrations"));
    }

    public function testSqliteLocksAreSharedOnlyForTheSameDatabaseFile(): void
    {
        $directory = $this->tempDirectory();
        $first = Connection::sqlite($directory . "/my app.sqlite");
        $second = Connection::sqlite($directory . "/my_app.sqlite");
        $same = Connection::sqlite($directory . "/./my app.sqlite");
        $manager = $same->driver()->lockManager($same);
        $lock = $first->driver()->lockManager($first)->acquire("migrations");

        self::assertNotNull($lock);
        self::assertNull($manager->acquire("migrations"));
        self::assertNotNull($second->driver()->lockManager($second)->acquire("migrations"));
        $lock->release();
        self::assertNotNull($manager->acquire("migrations"));
    }

    public function testFileLockCanBeAcquiredAndReleased(): void
    {
        $manager = new FileLockManager($this->tempDirectory());

        $lock = $manager->acquire("migrations");

        $this->assertNotNull($lock);
        $this->assertNull($manager->acquire("migrations"));

        $lock->release();

        $this->assertNotNull($manager->acquire("migrations"));
    }

    public function testReleaseIsIdempotent(): void
    {
        $manager = new FileLockManager($this->tempDirectory());
        $lock = $manager->acquire("migrations");

        $this->assertNotNull($lock);

        $lock->release();
        $lock->release();

        $this->assertNotNull($manager->acquire("migrations"));
    }

    private function tempDirectory(): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "atom_locks_" . uniqid();
        mkdir($directory, 0777, true);

        return $directory;
    }
}
