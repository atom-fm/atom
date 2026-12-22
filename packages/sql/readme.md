# Atom SQL

Atom SQL builds parameterized statements for SQLite, MySQL, PostgreSQL, Firebird 5 (SQL dialect 3), and Microsoft SQL Server (2012 or later). It returns the SQL and parameters so the application can execute them using its own connection.

Install with `composer require "atom-fm/sql:^2.1"`. PHP 8.4 is required.

```php
use Atom\Sql\Compiler\SqliteCompiler;
use Atom\Sql\Query;

$query = Query::select("articles")
    ->columns("id", "title")
    ->where("status", "published")
    ->orderBy("id");

$command = (new SqliteCompiler())->compile($query);
$statement = $pdo->prepare($command->sql);
$statement->execute($command->parameters);
$articles = $statement->fetchAll(PDO::FETCH_ASSOC);
```

Use `Query::upsert()` with one associative row or a list of rows. Supply the
conflict key and the columns to update when a row already exists. Omitting
`update` updates all supplied columns.

```php
$query = Query::upsert("stock", [
    ["code" => "A", "units" => 7],
    ["code" => "B", "units" => 9],
], uniqueBy: "code", update: ["units"]);
```

## Supported API

SQL is in maintenance mode. Routine changes focus on fixes, compatibility, and documentation for the APIs below.

Use `Query::select()->scalarColumn("1")` for a query that evaluates an
expression once. Firebird adds `FROM RDB$DATABASE` to that query block.
SQLite, MySQL, PostgreSQL, and SQL Server omit the clause. A query with an explicit
table uses that table as its source.

| Area | Contract |
| --- | --- |
| Query construction | Use `Query::select()`, `insert()`, `upsert()`, `update()`, and `delete()`. The fluent builders are mutable. `upsert()` returns a readonly `UpsertQuery`. |
| Select composition | Use projections, aggregates, joins, grouped conditions, ordering, grouping, pagination, and subqueries. `Op` provides comparison, range, null, list, and pattern predicates. An empty `IN` list matches no rows. |
| SQL expressions | Use expression methods such as `whereExp()`, `havingExp()`, `scalarColumn()`, and `orderByExp()` with application-authored SQL and bound values. Fragments with their own bindings can reuse a placeholder name. The compiler keeps the values separate. |
| Compilation | `QueryCompilerInterface::compile()` accepts a `SqlQueryInterface` and returns a `Command` with `sql` and `parameters`. Choose `SqliteCompiler`, `MySqlCompiler`, `PostgresCompiler`, `FirebirdCompiler`, or `SqlServerCompiler` to match the connection. Dialect-specific features depend on the target database. |

Table and column names accept either `users u` or `users AS u` style aliases.
Clone a select, update, or delete before adding filters to a separate branch.
Changes to the clone's filters leave the original query unchanged.

## ORM integration

- ORM compiles through `QueryCompilerInterface` and executes the resulting `Command` through PDO. SQL owns statement generation and bindings. ORM owns connections, execution, and model hydration.
- ORM clones `SelectQuery` before changing projections, filters, ordering, or limits for counts, pagination, and lookups. Clones must keep nested query state independent. ORM uses `setModelColumns()`, `clearColumns()`, and `WhereGroup::groupExisting()` for these operations.
- Relationship queries use `Column`, `Table`, join relation metadata, and correlated subqueries. ORM uses `Command::withParameterPrefix()` to combine separately compiled counts without binding collisions.

## Dialect limits

- `Op::ilike()` is supported by the PostgreSQL compiler. The other compilers throw during compilation.
- `DeleteQuery::limit()` is supported by the MySQL, Firebird, and SQL Server compilers. The SQLite and PostgreSQL compilers throw during compilation. The SQLite compiler uses the same rule across builds, including those with optional support for limited deletes.
- With `SqlServerCompiler`, use a table alias for schema-qualified references, for example `Query::select("dbo.articles a")->columns("a.title")`. For repeatable pages, order by a unique key before using `offset()`. For upserts, supply columns backed by a unique constraint or index as `uniqueBy`.
- `FirebirdCompiler` quotes identifiers exactly as supplied. For a table created with unquoted identifiers such as `CREATE TABLE stock (id INTEGER)`, use `Query::select("STOCK")->columns("ID")`. For quoted identifiers, use the case from the table definition.
