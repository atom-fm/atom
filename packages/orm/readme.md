# Atom ORM

Atom ORM provides attribute-based entity mapping, models, relations, and PDO persistence. It uses `atom-fm/sql` for query building and compilation.

## Installation

```sh
composer require "atom-fm/orm:^2.3"
```

Use PHP 8.4 with the PDO driver for your database. Composer installs Atom SQL automatically. Atom Database can manage schema and migrations for the same connection.

## Save and query a model

Save this example as `articles.php` beside your Composer `vendor` directory and run `php articles.php`. It uses an in-memory SQLite database. For MySQL or PostgreSQL, use the corresponding PDO driver and SQL compiler.

The model's table and column attributes map PHP properties to database fields. A new model starts with a null primary key. After the insert, ORM assigns the generated key.

```php
<?php

require __DIR__ . "/vendor/autoload.php";

use Atom\Orm\Db;
use Atom\Orm\Model;
use Atom\Orm\Attributes\Column;
use Atom\Orm\Attributes\PrimaryKey;
use Atom\Orm\Attributes\Table;
use Atom\Orm\PdoConnection;
use Atom\Sql\Compiler\SqliteCompiler;

#[Table("articles")]
final class Article extends Model
{
    #[PrimaryKey]
    public ?int $id = null;

    #[Column]
    public string $title;
}

$pdo = new PDO("sqlite::memory:");
$pdo->exec("CREATE TABLE articles (id INTEGER PRIMARY KEY, title TEXT NOT NULL)");

$db = new Db(new PdoConnection($pdo, new SqliteCompiler()));
Model::useDb($db);

$article = new Article();
$article->title = "Working with Atom ORM";
$article->save();

$page = Article::query()->orderBy("id")->paginate(1, 10);
foreach ($page as $article) {
    echo $article->title, PHP_EOL;
}
```

Use `$db->select(Article::class)` and `$db->save($article)` to choose the database explicitly. Use `Model::useDb()` when calling the model's convenience methods through a shared default database.

## Inspect a mapping

Use `$db->metadata(Article::class)` to inspect the table, columns, keys, and relationships without running a query. For example, `$db->metadata(Article::class)->primaryKey()?->columnName` returns the mapped name of a single primary key.

The ORM shares each class mapping across connections in the same PHP process. Column converters must be stateless. Hydrated objects keep their own original values and changes.

## Choose the result shape

Use the model class when you want hydrated entities and the table name when
you want associative arrays. These examples reuse the connection and model
from the quick start.

```php
$article = $db->select(Article::class)->where("id", 1)->first();
$titles = $db->select("articles")->orderBy("id")->pluck("title");
$rows = $db->select("articles")->columns("id", "title")->orderBy("id")->all();
$page = $db->select(Article::class)->orderBy("id")->paginate(1, 10);
```

`first()` returns `null` when no row matches. `all()` returns an empty array
when there are no matches. Use `asArrays()` to return arrays from a model
query or `asProjection(ArticleSummary::class)` to hydrate selected columns
into a dedicated read class. Match selected column names or aliases to the
projection's properties.

## Load and filter relationships

For an article with comments, add this property to the `Article` model and
import `Atom\Orm\Attributes\HasMany`. Map the related `Comment`
model to the comments table, with `article_id` pointing to the article's ID.

```php
#[HasMany(Comment::class, foreignKey: "article_id", localKey: "id")]
public array $comments = [];
```

Call `with()` to populate the relation as the articles are loaded. Use
`whereHas()` to select only articles with related rows, and `withCount()`
when you need a count alongside each article. Select the derived count into
an array result or a projection with a matching property.

```php
$articles = $db->select(Article::class)
    ->whereHas("comments")
    ->with("comments")
    ->orderBy("id")
    ->all();

$articleCounts = $db->select(Article::class)
    ->withCount("comments", "comment_count")
    ->asArrays()
    ->orderBy("id")
    ->all();
```

Use `BelongsTo` for the reverse relation, with `foreignKey` on the current
model and `ownerKey` on the related model. To load a relation after querying,
use `$db->load($article, "comments")` or `$db->loadMany($articles, "comments")`.

## Write within a transaction

Use the `Db` instance supplied to the callback so every write uses the
connection that opened the transaction:

```php
$db->transaction(function (Db $db): void {
    foreach (["Draft one", "Draft two"] as $title) {
        $draft = new Article();
        $draft->title = $title;
        $db->save($draft);
    }
});
```

For an existing model, change its properties and call `save()` to write the
changes. Use `$db->delete($article)` to remove it by primary key.

## Model connection routing

Set `Model::useDb($mainDb)` for the shared default. To route a family of models, register a connection on their common base class. Individual subclasses can override it.

```php
Model::useDb($mainDb);
ArchiveModel::useConnection($archiveDb);
ArchivedArticle::useConnection($reportingDb);
```

Each model uses its own assignment first, then the nearest configured ancestor, then the shared default. Pass `null` to clear a class's assignment and resume fallback. Explicit `Db` operations and relationship queries use the selected `Db`. A model returned by an explicit query still resolves its convenience methods by class, so reuse that `Db` if you want to save it back to the connection you queried.

ORM rejects relationship loads, joins, filters, and aggregates when the related model has a class-level or inherited assignment to a different connection. Models without such an assignment are resolved on the query's connection.

Transactions cover writes through the connection that opened them. The facade opens transactions on the shared default. For a routed model, use its configured `Db` explicitly, for example `$archiveDb->transaction(fn (Db $db) => $db->save($article))`.

## Query execution and results

Implement `Atom\Orm\QueryListenerInterface` and pass the instance to `$connection->withQueryListener($listener, $callback)`. The connection calls `record(string $sql, float $ms): void` for each execution, including failed executions. SQL retains its placeholders and the duration is in milliseconds.

`withQueryListener()` returns the callback result and restores the previous listener even if the callback throws. Keep listeners lightweight and avoid throwing exceptions or running queries on the observed connection.

For instrumentation that attaches after a callback has already started, use
`$previous = $connection->swapQueryListener($listener)` and restore the original
listener with `$connection->swapQueryListener($previous)` in a `finally` block.

When executing a query builder or a compiled `Command`, pass execution parameters to override bindings by placeholder name. For example, `["id" => 2]` and `[":id" => 2]` both override `:id`. Other bindings keep their compiled values.

On PostgreSQL and Firebird 5, entity inserts read generated primary keys directly from the inserted row using `RETURNING`. For standalone Firebird connections, pair `pdo_firebird` with `Atom\Sql\Compiler\FirebirdCompiler`.

For standalone SQL Server connections, pair `pdo_sqlsrv` with `Atom\Sql\Compiler\SqlServerCompiler`. Model inserts retrieve the table's identity in the same batch, including when an insert trigger generates another identity.

When an entity has a generated primary key and no insertable columns, `save()` lets the database supply the defaults and assigns the generated key to the entity.

`total()`, `sum("price")`, and `max("price")` operate on the selected rows, including any limit and offset. For grouped results, `total()` counts groups and you can sum or find the maximum of a selected aggregate alias. `total("price")` counts non-null values. Empty results return zero for counts and null for sums and maxima. These methods leave the original query unchanged.

`paginate()` returns a `PageResult` with the page items, page number, page size, and totals. Its total covers all matching rows before paging. It supports iteration and JSON serialization. For SQLite, enable `PDO::SQLITE_ATTR_EXTENDED_RESULT_CODES` on your connection to distinguish unique violations from other constraint errors.

## Supported API

ORM is in maintenance mode. Routine changes focus on fixes, compatibility, and documentation for the APIs below.

| Area | Contract |
| --- | --- |
| Connection and execution | Construct `PdoConnection` with a PDO instance or a connection factory and the SQL compiler for that dialect. Use `Db` to execute SQL strings, query builders, and compiled commands. |
| Persistence | Use explicit `Db` operations or `Model` convenience methods with `useDb()` and `useConnection()`. Use table, column, primary-key, and relation attributes to map entities. `Model` tracks changes, and column value providers supply values for writes. |
| Reads | Use `Db::select()` and `DbSelect` to return models, rows, or typed projections. Supported operations include filters, ordering, aggregates, eager loading, relation filters, and pagination. `PageResult` supports iteration and JSON serialization. |
| Transactions and errors | `transaction()` commits a successful callback and rolls back a callback that throws. `UniqueViolationException` exposes the original PDO exception. Affected row counts follow the database driver. |

## Framework integration

- Framework's `Connection` extends `PdoConnection` and passes in a lazy PDO factory and a dialect compiler. Migrations and database queues use this connection contract.
- Framework registers `Db`, `EntityMetadataFactory`, and `RowHydrator` as services. Startup calls `Model::useDb()` to configure the default database for models and the database facade.
- The API model builder recognizes `PageResult` when generating response schemas. Framework owns database configuration, schema changes, and migration orchestration.

## Column converters

Map a PHP array to JSON with the column converter option:

```php
#[Column("preferences", converter: \Atom\Orm\Converter\JsonArrayConverter::class)]
public ?array $preferences = null;
```

SQL `NULL` stays `null`, and JSON `[]` stays an empty list. Malformed or non-array JSON is rejected. Nested JSON objects remain objects to preserve their shape. Saving and dirty checking use the converted storage value; projections apply converters only when declared on their own properties. Raw rows and bulk/storage APIs remain unconverted.

Custom stateless converters implement `Atom\Orm\ColumnConverterInterface` (`fromDatabase()` and `toDatabase()`) and have a parameterless constructor. Values pass through the column converter before the model's general toDatabaseValue conversion.

## Database integration tests

To run the SQL Server model test, set `ATOM_SQLSERVER_TEST_HOST` to an instance
where your account can create and drop a disposable database. For SQL Server
authentication, also set `ATOM_SQLSERVER_TEST_USER` and `ATOM_SQLSERVER_TEST_PASSWORD`.
Run `php vendor/bin/phpunit -c phpunit.integration.xml --filter SqlServerModelTest`.

To run the separate Firebird model test from the ORM package, set
`ATOM_FIREBIRD_TEST_DSN` to a PDO DSN for a disposable Firebird 5 database
and supply `ATOM_FIREBIRD_TEST_USER` and `ATOM_FIREBIRD_TEST_PASSWORD`.
Run `php vendor/bin/phpunit -c phpunit.integration.xml --filter FirebirdModelTest`.

From a monorepo checkout, run these commands in this package directory. Use Docker Compose and PHP 8.4 with `pdo_mysql` and `pdo_pgsql` enabled.

```powershell
composer install
docker compose -f compose.integration.yaml up -d --wait
php vendor/bin/phpunit -c phpunit.integration.xml
docker compose -f compose.integration.yaml down
```

The opt-in suite uses native PDO prepared statements on MySQL and PostgreSQL to verify parameter overrides, batch upserts, unique-constraint errors, and transaction commit and rollback. The database ports are bound to localhost, and database data is stored in temporary container filesystems. The default PHPUnit suite continues to use SQLite.

The Framework migration integration suite uses the same Compose databases. With the containers running, run `composer install` and `php vendor/bin/phpunit -c phpunit.integration.xml` from `packages/framework` to verify migration apply and rollback on both engines.
