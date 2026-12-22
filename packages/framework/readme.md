# Atom Framework

Core framework package for Atom applications.

The public distribution is generated at [atom-fm/framework](https://github.com/atom-fm/framework). Changes belong in [atom-fm/atom](https://github.com/atom-fm/atom).

The package is developed in the Atom monorepo. Its public API includes Pages, the `.atom.html` template engine, routing, dependency injection, HTTP foundations, database support, and optional feature modules.

## Install

Add the stable framework to a PHP 8.4 or later project.

```bash
composer require atom-fm/framework
```

The 0.5 development line includes `atom-fm/database`, `atom-fm/orm`, and `atom-fm/sql` as runtime dependencies. Register `DatabaseServices` in applications that use a connection or run migrations. For a complete application, create a project with Atom Starter.

```bash
composer create-project atom-fm/starter my-app
```

Follow the [Getting started guide](https://atom-framework.dev/docs/getting-started) to configure and run your app.

## Minimal application

Create an application before registering routes. The application and the dispatcher share the same router.

```php
<?php

use Atom\Application;
use Atom\Router\Route;

require __DIR__ . "/vendor/autoload.php";

$app = new Application();
Route::get("/", static fn(): string => "Hello world");
$app->run();
```

For direct construction, Atom uses the directory of the file that calls `new Application()` as the application root. Subclasses still default to the directory of their class file. Use a subclass to customize the root or register services and modules.

## Debug a request

In an app with the Atom CLI, paste a browser URL or a path to see which route would handle a request.

```bash
php atom routes:match GET "http://localhost:8000/articles/42?preview=1"
php atom routes:match GET /articles/42
```

Both commands match the path against the local router without sending a request or running the handler. The output shows the handler, decoded route parameters and middleware. The host, query string and fragment do not affect matching.

| Symptom | Command | What to check |
| --- | --- | --- |
| 404 Not Found | `php atom routes:list` | Check the registered path and any group prefix. |
| 405 Method Not Allowed | `php atom routes:match POST /articles/42` | Compare the request method with the methods in `Allow`. |
| Unexpected handler | `php atom routes:check` | Look for duplicate names or earlier routes that shadow the intended route. |
| Missing module routes | `php atom modules:list` | Check the module and its mount path. |
| Unexpected service implementation | `php atom services:list` | Inspect explicit bindings without creating service instances. |

## Develop in the monorepo

Run these commands from `packages/framework` in the Atom monorepo.

```powershell
composer install
composer check
```

## Benchmarks

From `packages/framework` in the monorepo, run the PHPBench suite after `composer install`.

```bash
php vendor/bin/phpbench run
```

The fixture is a catalogue page with 12 items, interpolated attributes, and conditional markup.
The suite measures parsing the template source, rendering the parsed template, and handling
a GET through an initialized application with a warm template cache. The request benchmark
runs in process and excludes the web server and network.

Compare measurements on the same machine with the same PHP version and settings. Each
benchmark runs in batches across multiple samples. Check the variation before drawing
conclusions from small timing differences.

Repository-wide documentation and runnable applications live at the monorepo root.
