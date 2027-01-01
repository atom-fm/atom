# Atom Framework

Core framework package for Atom applications.

The public distribution is generated at [atom-fm/framework](https://github.com/atom-fm/framework). Changes belong in [atom-fm/atom](https://github.com/atom-fm/atom).

The package is developed in the Atom monorepo. Its public API includes Pages, the `.atom.html` template engine, routing, dependency injection, HTTP foundations, database support, and optional feature modules.

## Page state

Native Atom signs browser snapshots by default. For stateless operation set
`ATOM_STATE_KEY` to a private, randomly generated 64-character hex value shared
by your application workers. Generate it once with `php -r "echo bin2hex(random_bytes(32));"`
and keep it outside source control. Without that setting, pages using `#[State]`
require `SessionServices` and use a random key held in the current session.

| ATOM_STATE_STORE | ATOM_STATE_ENCRYPT | Storage |
| --- | --- | --- |
| `page` (default) | `0` (default) | Browser snapshot authenticated with HMAC-SHA256 |
| `page` | `1` | Browser snapshot protected with AES-256-GCM |
| `session` | `0` | Serialized snapshot in the host session |
| `session` | `1` | AES-256-GCM snapshot in the host session, requires an independent `ATOM_STATE_KEY` |

Encryption requires PHP OpenSSL. With a serializer implementing
`RawJsonStateSerializerInterface`, Atom encrypts JSON directly and Base64URL-encodes
the encrypted envelope once. The new reader also accepts older encrypted snapshots.
Deploy the updated reader to all workers together, since older workers cannot
restore the new JSON payload.

Session mode requires `SessionServices` and sends only an opaque reference to
the browser. All pages and tabs share a history. The defaults are

```dotenv
ATOM_STATE_HISTORY_COUNT=32
ATOM_STATE_HISTORY_BYTES=1048576
```

Both values must be positive integers. On each save, Atom keeps the newest
snapshots that fit both limits, evicting the oldest first. The byte limit counts
the PHP-serialized history array including references, scopes and encrypted values.
Other session data and session handler overhead are outside this budget. If a
single snapshot cannot fit, saving throws `LengthException` and preserves the
previous history. Reloading a page starts a new snapshot after eviction.

Snapshots belong to a page class and request path. Query changes on the same
path preserve scope. Invalid or expired snapshots return HTTP 400. Reload open
pages after upgrading from unsigned state, changing modes or rotating keys.
Empty state starts a fresh page. A global application key allows reuse across
sessions. Keep authorization, CSRF checks and freshness decisions on the server.
Signed content is readable by the client.

For custom storage bind `Atom\Page\PageStateStoreInterface` in the application
container. Its `save($scope, $state)` returns the browser token and
`load($scope, $token)` validates it and returns serialized state. This binding
replaces the built-in storage and protection settings.

## Install

Add the stable framework to a PHP 8.4 or later project.

```bash
composer require atom-fm/framework
```

The 0.9 line includes `atom-fm/database`, `atom-fm/orm`, and `atom-fm/sql` as runtime dependencies. Register `DatabaseServices` in applications that use a connection or run migrations. For a complete application, create a project with Atom Starter.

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

## Application and request lifetimes

`getState()` returns an `Atom\ApplicationState`. Calling `initialize()` twice on a
ready application is safe. Calling it during initialization throws. A failed
attempt restores the previous routes and hooks, runs shutdown handlers added
during that attempt and leaves the application in `Failed` for a retry.

```text
Created â†’ Initializing â†’ Ready â†’ Terminating â†’ Terminated
             â†“    â†‘
             Failed
```

Register application hooks before boot, either through `$app->getLifecycle()`
or by resolving `Atom\ApplicationLifecycle` in a bootstrapper. These registrations
survive across requests, so capture only application-lifetime services.

| Hook | Argument | Runs |
| --- | --- | --- |
| `onBoot` | Application | After modules, pages and bootstrappers are ready |
| `onRequestStart` | RequestScope | Before outer request dispatch |
| `onRequestEnd` | RequestScope | After outer request cleanup, including on failure |
| `onShutdown` | Application | Once, while services are still available |

Boot and start callbacks run in registration order. End and shutdown callbacks
run in reverse order. If a teardown callback throws, the remaining callbacks
still run and the first teardown failure propagates.

```php
$app = new App\Application();
$hooks = $app->getLifecycle();
$hooks->onRequestStart(static function (Atom\RequestScope $scope): void {
    $request = $scope->get(Atom\Http\Request::class);
    // Use the request here, or defer work on this scope.
});

try {
    $app->run();
} finally {
    $app->shutdown();
}
```

For a persistent runtime, call `shutdown()` in a finally block around the
entire request loop. Atom's FrankenPHP worker already does this. Shutdown is
idempotent and can also release an uninitialized or failed application. It
rejects calls during initialization or an active request. Create a new
application after shutdown.

### Automatic service disposal

Implement `Atom\Di\Disposable` on a service that owns a resource. DI tracks
instances created through type and factory registrations, including autowiring.

```php
final class TemporaryReport implements Atom\Di\Disposable
{
    private $file;

    public function __construct()
    {
        $this->file = tmpfile() ?: throw new RuntimeException("Cannot open report file.");
    }

    public function dispose(): void
    {
        fclose($this->file);
    }
}

$bindings->type(TemporaryReport::class)->scoped();
```

Each request disposes its scoped and transient services after deferred work
and request-end hooks. A nested request disposes its own services before the
parent resumes. Singletons and their transient dependencies survive until
`shutdown()`, after shutdown hooks. A failed boot disposes its injector before
a retry. Within each owner, services are disposed once in reverse creation
order. Values supplied directly by the caller remain caller-owned.

### Request scope

Call `handle()` or `run()` sequentially. Inject `Atom\RequestScope` into a route
or scoped service, or use `$app->getRequestScope()` during a request. The scope
owns its DI context, profiler and cleanup queue. Nested calls get their own
scope and restore the parent on return without repeating application hooks.

```php
Route::get("/report", static function (Atom\RequestScope $scope): string {
    $file = tmpfile();
    if ($file === false) {
        throw new RuntimeException("Cannot open report file.");
    }
    $scope->defer(static fn() => fclose($file));
    return "Ready";
});
```

Injecting `Atom\RequestCleanup` gives the same queue as `$scope->cleanup`.
Both scope and cleanup require an active request. Deferred callbacks run once
in reverse order. A closed queue rejects new work. Use `run()` for streams
that depend on scoped resources. It cleans up after emission, while `handle()`
cleans up before returning the response.

`DatabaseServices` rolls back unfinished transactions at the outer request
boundary and disconnects its database on shutdown. Commit intended writes
before returning. Native sessions are saved before headers go out and any
reopened session is closed after streaming.

## FrankenPHP worker mode

Use a single entry point for classic PHP and [FrankenPHP workers](https://frankenphp.dev/docs/worker/).
Set the flag only in the Caddy worker configuration.

```php
<?php

require dirname(__DIR__) . "/vendor/autoload.php";

$app = new App\Application();
if (($_SERVER["ATOM_FRANKENPHP"] ?? null) === "1") {
    (new Atom\Runtime\FrankenPhpWorker($app))->run(maxRequests: 500);
} else {
    $app->run();
}
```

Run `frankenphp run --config Caddyfile` from the application root with this local configuration.

```caddyfile
{
    frankenphp {
        worker {
            file public/index.php
            num 1
            env ATOM_FRANKENPHP 1
        }
    }
}

http://127.0.0.1:8080 {
    bind 127.0.0.1
    root * public
    php_server
}
```

Each worker initializes its own application once. Keep user data in scoped services
and sessions. Restart workers after code or configuration changes. A limit of zero
leaves recycling to FrankenPHP. An exception escaping emission or request cleanup
is logged and retires that worker. Errors rendered by Atom follow the normal lifecycle.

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
