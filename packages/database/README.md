# Atom Database

Use PDO drivers, schema tools, and migrations for SQLite, MySQL, PostgreSQL, Firebird 5, and SQL Server.
The package uses Atom ORM for PDO execution and Atom SQL for query compilation.
Enable the PDO extension for the database you want to use.

## Installation

```sh
composer require "atom-fm/database:^2.1"
```

Composer installs `atom-fm/orm` and `atom-fm/sql` as dependencies.

## Create and run a migration

Create `migrations/202601010001_create_articles.php`. The file returns an
anonymous migration. `up()` creates the table, and `down()` reverses that
operation.

```php
<?php

use Atom\Database\Migration\Migration;
use Atom\Database\Schema\Schema;
use Atom\Database\Schema\Table;

return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->create("articles", function (Table $table): void {
            $table->id();
            $table->string("slug", 150);
            $table->string("title");
            $table->text("body")->nullable();
            $table->unique("slug");
        });
    }

    public function down(Schema $schema): void
    {
        $schema->drop("articles");
    }
};
```

Save this runner as `migrate.php` beside `vendor/` and `migrations/`.
It uses a local SQLite file so the schema and migration history persist.

```php
<?php

require __DIR__ . "/vendor/autoload.php";

use Atom\Database\Connection;
use Atom\Database\Migration\Migrator;

$connection = Connection::sqlite(__DIR__ . "/app.sqlite");
$migrator = Migrator::create($connection, directory: __DIR__ . "/migrations");
$result = $migrator->run();
echo $result->count(), " migration(s) applied", PHP_EOL;
```

Run `php migrate.php` to apply pending files. Run it again to confirm the
same migration is already recorded. Use `Connection::sqlite(":memory:")` for
tests. The optional second argument accepts PDO options.

For MySQL or PostgreSQL, choose the matching factory and supply credentials
from application configuration.

```php
$connection = Connection::mysql("app", username: $username, password: $password);
$connection = Connection::postgres("app", username: $username, password: $password);
```

Both default to `localhost` and accept named `host`, `port`, and `options`
arguments. MySQL also accepts `charset`, which defaults to `utf8mb4`.

For SQL Server, enable `pdo_sqlsrv` and pass the database and server name.
On Windows, omit the username and password to use Windows authentication.

```php
$connection = Connection::sqlServer("app", host: "localhost");
```

For SQL Server authentication, supply named `username` and `password` arguments.
Use `port` for a non-default TCP port. SQL Server migrations use a session-level
application lock. Schema reset drops tables in the connection user's default schema.

For Firebird, enable `pdo_firebird` and pass an existing database alias or
server-side file path. The driver uses SQL dialect 3 and defaults to UTF8.

```php
$connection = Connection::firebird("app", username: $username, password: $password);
```

Supply `host: null` and a local database path for an embedded connection.
Migrations quote table and column names exactly as declared, so a migration
that creates `articles` works with `Query::select("articles")`.

For named migration classes, pass the directory's root namespace as a third
argument, for example `namespace: "App\\Migrations"`. The factory uses the
`migrations` history table and the connection driver's lock manager. Use
the constructor to supply a custom repository or lock manager.

SQLite stores locks beside each database file. Connections to the same file
share migration locks, while separate files in the same directory can migrate
independently. Each `:memory:` connection has its own locks.

Firebird migration runners on any host coordinate through a database row lock.
The driver creates the reserved table `"atom_migration_locks"` on first use.
A dedicated connection holds the lock until release or disconnect. Schema
reset preserves this table so the lock covers the entire rebuild.

## Inspect, preview, and roll back

Use these operations in separate commands or scripts that share the runner's
configuration:

| Operation | Behavior |
| --- | --- |
| `$migrator->pending()` | Lists discovered migrations that have not been applied. |
| `$migrator->status()` | Reports applied and pending migrations with their recorded history. |
| `$migrator->sql()` | Previews the SQL for pending migrations without applying their schema changes. |
| `$migrator->run()` | Applies pending migrations under a lock and records them as a batch. |
| `$migrator->rollback(1)` | Reverses the latest applied batch using its `down()` methods. |

Use the schema API inside migrations to check existing schema or change
an existing table. For live inspection outside a migration, get the
inspector from the driver:

```php
$inspector = $connection->driver()->schemaInspector($connection);
$hasArticles = $inspector->hasTable("articles");
$hasSlug = $hasArticles && $inspector->hasColumn("articles", "slug");
```

`Connection` also provides the ORM connection API. Use it with
`new \Atom\Orm\Db($connection)` when models should use the same
connection as the migration runner.

## Supported API

Database is in maintenance mode. Changes focus on fixes, compatibility, and
documentation for the APIs below.

| Area | API |
| --- | --- |
| Connections | Construct `Connection` with `SqliteDriver`, `MySqlDriver`, `PostgresDriver`, `FirebirdDriver`, or `SqlServerDriver`. Use the inherited ORM connection API for queries and transactions. |
| Schema | Define changes with `Schema`, `Table`, and their column and index builders. Use the driver's schema inspector to check tables and columns. |
| Migrations | Implement `Migration::up()` and supply `down()` for reversible migrations. Discover anonymous or named migrations using `MigrationDiscovery` and `MigrationOptions`. Use `Migrator` to inspect status, preview SQL, apply pending migrations, or roll back batches. |
| History and locks | Use `MigrationRepository` for history and the driver's lock manager for migration coordination. The migrator accepts the repository and lock-manager interfaces for custom implementations. |

`hasTable()` checks for tables and returns false for views on SQLite,
MySQL, PostgreSQL, Firebird, and SQL Server.

Discovery rejects duplicate migration filenames across subdirectories before
applying any migration or invoking the reset callback. Rollback stops at a
migration without `down()` and keeps its history entry. SQLite, PostgreSQL, Firebird, and SQL Server apply each migration's schema
and history changes together. MySQL DDL can commit implicitly.

Firebird creates the history table before the first migration transaction.
If you wrap the first run in your own transaction, create the history table
with `MigrationRepository::create()` before opening that transaction.
Put data writes that use newly created Firebird tables in a later migration
so the table definitions are committed before the writes are prepared.

The concrete dialect compilers, schema operation and batch representations,
history SQL drivers, and lock implementations are implementation details.

## Framework integration

Framework's opt-in `DatabaseServices` selects and configures the driver,
registers `Connection` as the ORM's `PdoConnection`, and wires the
migration repository, lock manager, runner, and resetter. Framework also owns
environment configuration, default model connection setup, scaffolding, and
seeding.

The Framework CLI calls `Migrator::run()`, `rollback()`, `status()`, and
`sql()`. The `migrate:fresh` command uses the `run()` callback to reset the
database while holding the migration lock. Framework's database queue uses
`Connection` for its queries and transactions.

## Local verification

To run the live SQL Server test with `composer check`, set `ATOM_SQLSERVER_TEST_HOST`
to an instance where your account can create and drop a disposable database.
For SQL Server authentication, also set `ATOM_SQLSERVER_TEST_USER` and
`ATOM_SQLSERVER_TEST_PASSWORD`.

To include the embedded Firebird round-trip test in `composer check`, set
`ATOM_FIREBIRD_TEST_FILE` to the path of an empty disposable Firebird 5
database and enable the embedded engine for the PHP Firebird client.
For TCP, also set `ATOM_FIREBIRD_TEST_HOST`, `ATOM_FIREBIRD_TEST_USER`,
and `ATOM_FIREBIRD_TEST_PASSWORD`.

From the monorepo root, run the smoke script with this package's autoloader
after installing its Composer dependencies.

```sh
composer install:database
php packages/framework/integration/sqlite-migration-smoke.php packages/database/vendor/autoload.php
```

The opt-in MySQL and PostgreSQL migration tests use the shared ORM Docker
Compose services. Run them from the monorepo root with the corresponding PHP
PDO extensions enabled.

```sh
docker compose -f packages/orm/compose.integration.yaml up -d --wait
php packages/framework/vendor/bin/phpunit -c packages/framework/phpunit.integration.xml
docker compose -f packages/orm/compose.integration.yaml down
```
