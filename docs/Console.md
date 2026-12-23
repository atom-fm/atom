# Console

[Atom Framework](Index.md)

Atom console commands are small classes resolved through the DI container.
Framework installs [`atom-fm/console`](../packages/console/README.md) and
registers its built-in and module commands automatically.

## Command Class

### Check a JSON file before publishing it

Add a `json:check` command that a release script can run before publishing a JSON file. It reports unreadable files and syntax errors on standard error. A successful check can run quietly in CI.

Save this class as `app/Commands/CheckJsonCommand.php` in an installed Atom Starter project. The Starter's `DocumentationServiceProvider` already registers `app/Commands` for discovery.

```php
<?php

declare(strict_types=1);

namespace App\Commands;

use Atom\Console\Command;

final class CheckJsonCommand extends Command
{
    protected static string $name = "json:check";
    protected static string $description = "Check the syntax of a JSON file";

    protected function execute(string $path, bool $quiet = false): int
    {
        $json = @file_get_contents($path);
        if ($json === false) {
            $this->errorLine("Cannot read {$path}.");
            return 1;
        }

        if (!json_validate($json)) {
            $this->errorLine("Invalid JSON in {$path}: " . json_last_error_msg());
            return 1;
        }

        if (!$quiet) {
            $this->line("Valid JSON in {$path}.");
        }

        return 0;
    }
}
```

Run these commands from the project root in PowerShell.

```powershell
php atom json:check composer.json
php atom json:check composer.json --quiet
$LASTEXITCODE
```

The first call prints `Valid JSON in composer.json.` The second accepts the same positional path, binds `--quiet` to the boolean parameter, and exits with code `0`.

To check the failure path, create a disposable file containing an unfinished JSON object.

```powershell
$sample = [System.IO.Path]::GetTempFileName()
Set-Content -LiteralPath $sample -Value '{"title":' -Encoding ascii
php atom json:check $sample --quiet
$LASTEXITCODE
Remove-Item -LiteralPath $sample
```

Even with `--quiet`, the invalid file produces an error naming the file and exits with code `1`. A script can use the exit code to stop publication.

The base class provides:

```php
$this->argument(0);
$this->arguments();
$this->option("name");
$this->hasOption("force");
$this->write("Loading...");
$this->line("done");
$this->errorLine("Something failed");
```

`execute()` can also receive bound parameters:

```php
protected function execute(string $name, string $role = "user", bool $force = false): int
{
    // php atom user:create Edin --role=admin --force
}
```

Binding rules are the same as command groups:

- positional arguments bind to scalar parameters in method order
- `--name=value` binds to a parameter with the same name
- `--force` binds to `bool $force`
- class-typed parameters are resolved from DI
- `ConsoleInput` and `ConsoleOutput` can be injected through the constructor or requested directly
- returning `string` writes to output
- returning `int` sets the exit code

For lower-level control, implement `CommandInterface` directly:

```php
use Atom\Console\CommandInterface;
use Atom\Console\ConsoleInput;
use Atom\Console\ConsoleOutput;

final readonly class GreetCommand implements CommandInterface
{
    public function __construct(private GreetingService $greeting)
    {
    }

    public function handle(ConsoleInput $input, ConsoleOutput $output): int
    {
        $name = $input->argument(0, "World");

        $output->line($this->greeting->greet($name));

        return 0;
    }
}
```

## Register Commands

```php
use Atom\Console\ConsoleApplication;

$console = new ConsoleApplication($injector);

$console->add(GreetCommand::class);
```

Command classes are resolved through the injector, so constructor dependencies work normally.

You can also register a class with an explicit name:

```php
$console->command("greet", GreetCommand::class, "Greets a user");
```

Command instances can also be registered:

```php
$console->command("ping", new PingCommand());
```

## Command Groups

Small related commands can be grouped into one class with method attributes:

```php
use Atom\Console\Attributes\ConsoleCommand;
use Atom\Console\ConsoleOutput;

final readonly class UserCommands
{
    public function __construct(
        private UserRepository $users,
        private ConsoleOutput $output
    ) {
    }

    #[ConsoleCommand("user:create", "Creates a user")]
    public function create(string $name, string $role = "user", bool $force = false): int
    {
        $this->users->create($name, $role, $force);

        return 0;
    }

    #[ConsoleCommand("user:greet", "Greets a user")]
    public function greet(string $name): string
    {
        return "Hello, {$name}!" . PHP_EOL;
    }

    #[ConsoleCommand("user:count", "Counts users")]
    public function count(): int
    {
        $this->output->line((string) $this->users->count());

        return 0;
    }
}
```

Attach the group:

```php
$console->attach(UserCommands::class);
```

Method parameters are bound from CLI arguments and options:

```text
php atom user:create Edin --role=admin --force
```

Binding rules:

- positional arguments bind to scalar parameters in method order
- `--name=value` binds to a parameter with the same name
- `--force` binds to `bool $force`
- class-typed parameters are resolved from DI
- `ConsoleInput` and `ConsoleOutput` are command-scoped services and can be constructor-injected
- returning `string` writes to output
- returning `int` sets the exit code

## Discovery

Commands can be discovered from a PSR-4 style folder:

```php
$console = new ConsoleApplication($injector);

$console->discover(__DIR__ . "/Commands", "App\\Commands");

exit($console->run($argv));
```

This discovers both command classes:

```php
namespace App\Commands;

use Atom\Console\Command;

final class GreetCommand extends Command
{
    protected static string $name = "greet";
    protected static string $description = "Greets a user";

    protected function execute(string $name = "World"): string
    {
        return "Hello, {$name}!" . PHP_EOL;
    }
}
```

And command groups:

```php
namespace App\Commands;

use Atom\Console\Attributes\ConsoleCommand;

final readonly class UserCommands
{
    #[ConsoleCommand("user:create", "Creates a user")]
    public function create(string $name): int
    {
        return 0;
    }
}
```

Discovered commands appear in `help`:

```text
php atom help
```

## Application Console

Applications can use the framework-provided console application:

```php
$app = new App\Application();
$app->initialize();

exit($app->getConsole()->run($argv));
```

Framework services can also provide command discovery paths. A service provider may implement `ConsoleCommandProviderInterface`:

```php
use Atom\Console\ConsoleCommandProviderInterface;
use Atom\Console\ConsoleCommandSources;
use Atom\Di\Bindings;
use Atom\Di\ServiceProviderInterface;

final class BlogServices implements ServiceProviderInterface, ConsoleCommandProviderInterface
{
    public function register(Bindings $bindings): void
    {
    }

    public function consoleCommands(ConsoleCommandSources $commands): void
    {
        $commands->add(__DIR__ . "/Commands", "App\\Blog\\Commands");
    }
}
```

When the application resolves `ConsoleApplication`, commands from all providers are discovered automatically. Atom also exposes built-in framework commands this way.

Installed modules can contribute command directories directly from their `register()` method:

```php
public function register(ModuleContext $context): void
{
    $context->commands(
        __DIR__ . "/Commands",
        __NAMESPACE__ . "\\Commands"
    );
}
```

This uses the same command discovery mechanism as console command providers and keeps optional module commands tied to module installation.

## Run

```php
exit($console->run($argv));
```

Arguments and options are available through `ConsoleInput`:

```php
$input->commandName();
$input->argument(0);
$input->arguments();
$input->option("name");
$input->hasOption("force");
```

Supported option forms:

```text
atom greet Edin --loud --role=admin -v
```

## Check application health

```bash
php atom atom:doctor
php atom atom:doctor --offline
```

Run the command from the application root after the application can boot. It reports the CLI PHP version, loaded `php.ini` and `APP_ENV`. It checks that the root is readable and that an existing `@root/storage` directory is writable, and runs the same conflict checks as `routes:check`.

With an explicit database connection binding, the command checks PDO connectivity using `SELECT 1`. A missing SQLite file is reported as a failure before opening it. Use `--offline` to skip the database probe. Application startup still runs normally.

The command reports all checks in one table. Any `FAIL` returns exit code `1`. Otherwise it returns `0`, including when optional storage or database checks are skipped.

## Export the API catalog

Run `php atom api:export` to generate `catalog.json` in the current directory. See [Export a standalone catalog](ApiExplorer.md#export-a-standalone-catalog) for output paths, prefix filtering and standalone Explorer setup.

## Inspect modules and services

```bash
php atom modules:list
php atom services:list
php atom services:list --filter=clock
```

`modules:list` shows the module class and base path for each successful mount, including direct calls to `Application::registerModule()`. The root path appears as `/`.

`services:list` sorts explicit bindings by service name. Use `--filter` to search service names and targets without regard to case. Classes available only through autowiring or dynamic type factories have no explicit binding to list.

The table shows each binding's kind, lifetime and target. A target of `self` means the class matches the service name. Value bindings show only their type. Factories have a blank target because listing services never calls them. An `Existing` binding points to another service and uses that service's lifetime.

## List event listeners

With [EventServices](Events.md) enabled, run `php atom events:list` to see the
event classes and their listeners in dispatch order. Listing registrations
leaves listener constructors and closures untouched.

## List routes

Run these commands from the application root.

```bash
php atom routes:list
php atom routes:list --method=POST
php atom routes:list --path=/api
php atom routes:list --method=POST --path=/api
```

The table shows the HTTP methods, full path, route name and handler in registration order. Page routes show the page class. The method filter ignores case and matches any method on a route. The path filter matches a case-sensitive prefix, including group paths.

## Check routes

Run `php atom routes:check` to inspect the registered routes in matching order. The command exits with code `0` for a clean table or `1` when it finds a conflict. Each reported row shows the affected route and the earlier path.

| Issue | Example | Fix |
| --- | --- | --- |
| Duplicate | `GET /articles/{id}` and `GET /articles/{slug}` match the same paths. | Keep one registration or distinguish the paths. |
| Conflicting name | Both `/articles` and `/posts` use the name `articles.index`. | Give each path a unique name. GET and POST may share a name on the same path. |
| Shadowed | `GET /articles/{id}` appears before `GET /articles/new`. | Register the more specific route first. |

The checker compares each HTTP method separately and includes nested groups. It reports shadowing when one earlier route covers the entire later pattern. Partial overlaps are allowed.

## Match a route

Use an application-relative path to see which route Atom selects without running middleware or the handler.

```bash
php atom routes:match GET /articles/42
```

```text
METHOD  PATH            NAME           HANDLER
GET     /articles/{id}  articles.show  ArticleDetailsPage

PARAMETER  VALUE
id         42
```

The command ignores the query string and shows decoded path parameters. When middleware is registered, it lists global middleware first, followed by inherited and route-specific middleware. Middleware groups appear by class name.

A match exits with code `0`. A missing path reports `404 Not Found`. An unsupported method reports `405 Method Not Allowed` and the allowed methods. Both errors go to standard error and return exit code `1`.

## Output

Use `ConsoleOutput` for command output:

```php
$output->write("Loading...");
$output->line("done");
$output->errorLine("Something failed");
```

### Print a table

Call `$output->table()` with column headers and an iterable of rows. Each row needs one value per column. Use `null` for a blank cell.

```php
$output->table(["JOB", "COUNT"], [
    ["Queued", 12],
    ["Completed", 104],
]);
```

### Test a command's output and exit code

Use the `CheckJsonCommand` from [Check a JSON file before publishing it](#check-a-json-file-before-publishing-it) to test what a release script sees. Starter already has two inputs you can use. Its `composer.json` is valid JSON, and its `atom` launcher contains PHP.

Save this as `tests/json-check.php`. It boots the same console as `php atom` and passes each invocation a fresh `BufferedConsoleOutput` so you can check standard output and standard error separately.

```php
<?php

declare(strict_types=1);

use App\Application;
use Atom\Console\BufferedConsoleOutput;

require dirname(__DIR__) . "/vendor/autoload.php";

$app = new Application();
$app->initialize();
$console = $app->getConsole();

$valid = new BufferedConsoleOutput();
$code = $console->run(["atom", "json:check", "composer.json"], $valid);
if ($code !== 0 || $valid->output() !== "Valid JSON in composer.json." . PHP_EOL || $valid->errors() !== "") {
    throw new RuntimeException("Expected a success message on standard output.");
}

$invalid = new BufferedConsoleOutput();
$code = $console->run(["atom", "json:check", "atom", "--quiet"], $invalid);
if ($code !== 1 || $invalid->output() !== "" || !str_starts_with($invalid->errors(), "Invalid JSON in atom:")) {
    throw new RuntimeException("Expected a JSON error on standard error, even with --quiet.");
}

echo "JSON command checks passed.", PHP_EOL;
```

From the Starter project root, run `php tests/json-check.php`. It prints `JSON command checks passed.` and exits with code `0` when both cases pass. A change to the exit code, message, or output stream makes the check fail.

## File Templates

### Generate pages with the starter layout

In Atom Starter, `App\Pages\AppPage` gives a page the site's header, navigation, and footer. You can make `php atom make:page` use that base class for every new page by overriding the page class template once.

From the starter project root, create the directory `templates/atom/page/`. Save the following as `templates/atom/page/page.php.tpl`. Keep the spaces inside the placeholders. The generator fills them in when it writes the PHP class.

```php
<?php

declare(strict_types=1);

namespace {{ namespace }};

use App\Pages\AppPage;
use Atom\Page\PageRoute;

#[PageRoute("{{ route }}")]
final class {{ class }} extends AppPage
{
    public string $title = "{{ title }}";

    public function get(): void
    {
    }
}
```

Generate a release notes page from the project root.

```shell
php atom make:page "Release Notes" /releases
```

The command creates two files.

- `app/Pages/ReleaseNotesPage.php` extends `AppPage`, has the title `Release Notes`, and maps to `/releases`.
- `app/Pages/ReleaseNotesPage.atom.html` contains the heading `Release Notes`. Atom uses the framework's view template because the project supplied only a class template.

Open `/releases` in the running starter site. You should see the new heading beneath the existing site navigation. Edit the generated view to add the release notes. Later edits to the generator template apply to newly generated pages.

Atom looks for each template in `templates/atom/` first, then in the framework's `src/Templates/` directory. To customize the generated markup as well, add `templates/atom/page/page.atom.html.tpl`. The view template receives `{{ title }}`. The same lookup order applies to `make:component`, `make:migration`, and `make:seeder`.

## Make Commands

Atom ships with a few project generators:

```text
php atom make:page Articles
php atom make:page "Admin Users" /admin/users
php atom make:component AlertBox
php atom make:controller Articles
php atom make:middleware Audit
```

`make:page` creates:

```text
app/Pages/ArticlesPage.php
app/Pages/ArticlesPage.atom.html
```

By default, the generated page uses `#[PageRoute]` and extends `Atom\Page\Page`.

`make:component` creates:

```text
app/Components/AlertBox.php
```

### Create a controller and middleware

`php atom make:controller Articles` creates `app/Controllers/ArticlesController.php`. Its `index()` method returns an empty JSON array for `GET /api/articles`. To choose a different path when generating the file, use `php atom make:controller Articles --path=/v1/articles`.

`php atom make:middleware Audit` creates `app/Middleware/AuditMiddleware.php`. Its `process()` method forwards the request to the next handler. Add your logic there.

Generation leaves registration to the application. To apply the middleware to this controller, edit the generated class attribute.

```php
#[ApiControllerAttribute("/api/articles", middleware: \App\Middleware\AuditMiddleware::class)]
```

Attach the controller in the application's `bootstrap()` method.

```php
\Atom\Router\Route::attach(\App\Controllers\ArticlesController::class);
```

Run `php atom routes:match GET /api/articles` to verify the handler and middleware. Both generators accept names with or without the class suffix and refuse to overwrite existing files.

To customize the generated PHP, copy the matching framework template into `templates/atom/controller/controller.php.tpl` or `templates/atom/middleware/middleware.php.tpl`. Both templates receive `{{ namespace }}` and `{{ class }}`. The controller also receives `{{ route }}`.

## Development Server

Start PHP's built-in server from an Atom application:

```text
php atom serve
php atom serve --host=0.0.0.0 --port=8080
```

The command serves the configured `@public` directory through its `server.php` router and defaults to `127.0.0.1:8020`. It is intended only for local development.

## Help

`help`, `--help`, and `-h` render the registered command list.
