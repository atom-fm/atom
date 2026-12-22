# Modules

[Atom Framework](Index.md)

Modules are pluggable framework or application features. A module can register bindings, routes,
components, resources, pages, commands, background jobs, and scheduled tasks.

## Diagnostics history

Register [Diagnostics](Diagnostics.md) to keep request summaries, logs, slow queries
and exception locations in a dedicated SQLite file. Diagnostics and DevTools can
run independently or share one set of collectors. With PageServices enabled,
mount Diagnostics at `/diagnostics` to open the local overview.

## Shared Tabler CSS

Framework ships the full minified Tabler 1.7.5 stylesheet and MIT license.
Modules can register the asset in their `register(ModuleContext $context)`
method and pass the shared URL to their layout.

```php
use Atom\Modules\Tabler\Tabler;

Tabler::register($context);
$stylesheet = Tabler::STYLESHEET;
```

Use the URL in a stylesheet link before module-specific styles. The route is
registered once at the application root across all mounts. Browsers can reuse
the same file for one year. When upgrading Tabler, replace the stylesheet and
license in `src/Modules/Tabler/Resources` and update the version in `Tabler::PATH`.
The shared asset requires no JavaScript, CDN or per-module CSS build.

## Development toolbar

Register the toolbar only for local development. The sample app requires both
`APP_DEBUG=true` and `ATOM_DEVTOOLS=true`. It leaves the toolbar disabled by default.

```php
use Atom\Config\Env;
use Atom\Module\ModuleRegistry;
use Atom\Modules\DevTools\DevTools;

protected function modules(ModuleRegistry $modules): void
{
    if (Env::bool("APP_DEBUG") && Env::bool("ATOM_DEVTOOLS")) {
        $modules->add(DevTools::module());
    }
}
```

Select the status to inspect the route pattern, route name and handler. Select the
clock to open the request timeline. Each completed profiler span has a bar on the
same time scale, with its start offset and duration in milliseconds. Indentation
indicates spans contained within another span. Nested timings overlap. Repeated
calls appear separately. Expand **Summary by name** for counts and totals.

To time application code, wrap it in `Profile::measure()`.

```php
use Atom\Profiler\Profile;

$articles = Profile::measure("articles.load", fn() => $repository->all());
```

The timeline starts with the request profiler and stops before the toolbar renders.
Blank intervals are time outside completed spans. Bootstrap, response emission
and spans still running at capture time are excluded.
The memory panel shows current PHP usage, peak usage and the configured limit.
Long-running workers can report peaks from earlier requests. Select the Atom icon
to collapse the toolbar.

With DatabaseServices, the database icon shows the statement count and combined execution time. Open it
to see the first 100 statements in execution order with individual timings.
DevTools attaches to registered `PdoConnection` and Database `Connection` instances
as the application resolves them. Opening a page that uses no database leaves
the connection factory untouched. DevTools reuses existing singletons and restores
previous listeners after the request. Independently constructed connections are excluded.
Timings cover `PDOStatement::execute()`, excluding preparation
and fetching. Direct PDO calls bypass the listener. Bound values stay hidden,
but SQL literals and comments are visible. Use placeholders for sensitive values.

Below each statement, the toolbar shows the nearest application call site as
`file:line`. Paths are relative to the application root. Files outside that root
show only their filename. Eager-loaded relationships can share the same call site
as the main query. The toolbar inspects up to 40 stack frames without arguments
and omits the location if no application frame is found.

Choose **VS Code** or **PhpStorm** in the database panel and click a file location.
The toolbar defaults to VS Code and remembers the choice in browser local storage
when available. Links use the local `vscode://` or `jetbrains://` handler. For
PhpStorm, open the application root as a project named after its directory.
The browser may ask for permission to open the editor. These links assume a local
checkout. DevTools includes absolute server paths in the page markup, so enable it
only for local development.

A dot on the database icon indicates repeated or slow statements. Each repeat
points to the first execution of the same SQL after trimming surrounding whitespace.
Different bound values can produce the same SQL, so a duplicate may be intentional.
Executions taking 100 ms or more are highlighted in amber. Both counts include
executions beyond the first 100 and a statement can trigger both warnings.

Open the database panel to highlight SQL. **Copy SQL** copies just that statement,
including placeholders, whitespace and comments. If the browser denies clipboard
access, the toolbar selects the statement for manual copying. These enhancements
use inline JavaScript. The plain SQL remains readable when scripts are disabled.

The module adds inline styles and native HTML disclosure controls to buffered HTML
documents and marks those responses private and non-cacheable. API routes,
downloads, streams and fragments are skipped. Request values and profiler metadata
are omitted. Keep secrets out of custom span names because the toolbar displays them.

DevTools inserts the toolbar just inside the first `atom:update-root` element so
it refreshes with Atom navigation. Without an update root, the toolbar appears
just before `</body>`. DevTools skips documents without an explicit opening and
closing body tag or with an existing toolbar.

### Views

Select the layers icon to see file-backed templates and components rendered during
the request. The toolbar count combines both kinds of render calls. The panel groups
templates by path and components by PHP class. Times are cumulative per row and
include nested renders, so adding them together can overstate request time.

A cache hit means Atom reused a parsed template. A miss means it needed to build
one. Direct file renders bypassing the template cache appear as **Uncached**.
Repeated PHP component calls do not imply cache hits. The panel excludes its own
rendering.

### Request logs

Open **Logs** to see messages emitted while DevTools handles the request.
The panel shows server time to the millisecond, PSR-3 severity and the message.
Expand **Context** for structured values. The toolbar count includes all messages,
turns amber for warnings and red for errors or higher. The panel retains the first
100 entries and limits each displayed message to 4096 bytes.

```php
use Atom\Logging\Log;

Log::info("Loaded published articles", ["count" => count($articles)]);
```

The panel captures the Atom log facade and injected PSR-3 loggers. Register
DevTools before middleware that logs. The wrapper preserves the configured
logger's lifetime and leaves its factory idle until the application requests a logger.
Singleton services can retain a singleton logger across requests,
scoped loggers are shared within a request, and transient loggers are resolved
on each lookup. The configured logger receives the original messages and context.
Logger references obtained before DevTools installs its wrapper still write
directly to the original logger. With no configured logger,
DevTools collects entries in memory for this request only. Independent logger
instances and messages written before request processing are outside this capture.

The panel masks common sensitive context keys and authorization values using the
debug request sanitizer. It omits objects and bounds nested data. Message text
is displayed verbatim, so keep secrets out of messages and use DevTools locally.

## Mount an editorial checklist

Package a publishing checklist with a small module. An editor can request the module's URL to discover where to fetch the current checklist. The application chooses the URL prefix when it installs the module.

In an Atom Starter project, create `app/BlogTools/UI/Resources/checklist.txt` with these two lines.

```text
Confirm the headline.
Check the links.
```

Create `app/BlogTools/BlogToolsModule.php` beside the `UI` directory.

```php
<?php

declare(strict_types=1);

namespace App\BlogTools;

use Atom\Http\Response;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Router\RouteEntry;

final class BlogToolsModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->resources("/resources", __DIR__ . "/UI/Resources");
        $checklist = $context->resourcePath("/resources", "checklist.txt");

        $context->route(RouteEntry::get(
            $context->mountedPath(),
            static fn(Response $response): Response => $response->json(["checklist" => $checklist])
        ));
    }
}
```

In `app/Application.php`, import `App\BlogTools\BlogToolsModule` and add this line inside the Starter's existing `modules(ModuleRegistry $modules)` method.

```php
$modules->add(new BlogToolsModule(), "/tools/blog");
```

Run `php atom serve` from the project root. In a second PowerShell terminal, request the module index and follow the resource URL it returns.

```powershell
$site = "http://127.0.0.1:8020"
$index = Invoke-RestMethod "$site/tools/blog"
$index.checklist
curl.exe -fsS "$site$($index.checklist)"
```

The first output line is `/tools/blog/resources/checklist.txt`, followed by the two checklist lines. To move the feature, change the mount path in `app/Application.php` to `/editorial` and request `$site/editorial`. The index now points to `/editorial/resources/checklist.txt` because `mountedPath()` and `resourcePath()` both use the registered prefix.

## Register module features

Modules are registered after the injector and router are ready and before `bootstrap()` runs. `registerModule()` is still available when a module must be registered manually.

`ModuleContext` currently exposes:

```php
$context->router;
$context->injector;
$context->components;
$context->bindings;
$context->basePath;

$context->mountedPath();
$context->mountedPath("/resources/app.css");
$context->resourcePath();
$context->resourcePath("/assets", "app.css");
$context->root();
$context->bind(SomeService::class)->toSelf()->singleton();
$context->route($entry);
$context->component("TagName", ComponentClass::class);
$context->component("Feature.AppShell", AppShell::class);
$context->commands(__DIR__ . "/Commands", __NAMESPACE__ . "\\Commands");
$context->jobs(FeatureJob::class);
$context->schedule(static function (Schedule $schedule): void {
    $schedule->command("feature:cleanup")->daily();
});
$context->pages(__DIR__ . "/UI/Pages", [
    ModulePageMiddleware::class,
]);
$context->resources("/resources", __DIR__ . "/UI/Resources");
```

Command directories registered through `ModuleContext::commands()` are added to the normal console discovery sources. A console resolved earlier during bootstrap discovers these directories as modules register them. Commands can extend `Command` or expose methods marked with `#[ConsoleCommand]`. Only installed modules contribute their commands.

```php
final readonly class FeatureCommands
{
    #[ConsoleCommand("feature:publish", "Publish feature scaffolding")]
    public function publish(): int
    {
        return 0;
    }
}
```

Register module commands during normal application initialization, before `ConsoleApplication` is first resolved.

The module convention is:

```text
Feature/
  UI/
    Pages/
    Components/
    Resources/
```

A module registers one wildcard `GET` route to serve files from its resource directory. With a module base path of `/tools/blog`, this call:

```php
$context->resources("/resources", __DIR__ . "/UI/Resources");
```

serves:

```text
/tools/blog/resources/app.css
```

for:

```text
UI/Resources/app.css
```

Use `resourcePath()` when a component or page needs to render a URL to a mounted resource:

```php
$context->resourcePath(); // /tools/blog/resources
$context->resourcePath("/assets", "app.css"); // /tools/blog/assets/app.css
```

Registering the same resource route more than once returns the existing route instead of creating a duplicate.

Use `root()` when a module needs to register shared routes or resources outside its mounted path:

```php
Client::resources($context->root());
```

The optional client module serves the Atom browser runtime and MorphDOM integration:

```php
use Atom\Modules\Client\Client;

Client::resources($context);
```

Its default URLs are:

```text
/atom/client/resources/atom.js
/atom/client/resources/morphdom.js
/atom/client/resources/atom-morphdom.js
```

The optional components module registers the shared PHP component tags and serves their CSS and icons:

```php
use Atom\Components\Components;
use Atom\Integration\View\ComponentModule;

$modules->add(new ComponentModule(
    Components::definitions(),
    Components::resourceDirectory(),
    Components::DEFAULT_RESOURCE_PATH
));
```

Its resources are exposed at:

```text
/atom/components/resources/atom.css
/atom/components/resources/icons/...
```

Register either module independently, or register both when an application uses both layers.

Pages discovered through `pages()` are registered under the context base path.

Then a page declared with:

```php
#[PageRoute("/settings")]
```

is served from:

```text
/tools/blog/settings
```

Components can use dotted names to keep module UI tags grouped:

```php
$context->component("BlogTools.AppShell", AppShell::class);
```

Components registered through a module context are private to that module. Every module receives a sealed child registry that falls back to application-global components. A local definition takes precedence over a global tag with the same name, without changing the application registry.

When a module provides several components, expose them as a reusable `ComponentSet` and import the set through the context:

```php
public static function definitions(): ComponentSet
{
    return ComponentSet::from([
        "BlogTools.AppShell" => AppShell::class,
        "BlogTools.ArticleList" => ArticleList::class,
    ]);
}

public function register(ModuleContext $context): void
{
    $context->importComponents(BlogTools::definitions());
}
```

The set separates component definitions from where they are registered. Another module can import the same mappings without exposing those tags to the application.

Use an explicit export only when a module intentionally provides tags to ordinary application templates:

```php
$context->exportComponent("BlogCard", BlogCard::class);
$context->exportComponents(BlogPublicComponents::definitions());
```

The built-in Components and Client modules export their definitions because applications register them specifically to use their tags. The Accounts module keeps its implementation components private.

Then a module page template can render:

```html
<BlogTools.AppShell>
    <h1>{{ $this->title }}</h1>
</BlogTools.AppShell>
```

## Module Route Scope

Every route, discovered page, page action, and new resource route registered through `ModuleContext` receives the same immutable `ModuleScope` metadata. Read it from the matched route's definition.

```php
use Atom\Module\ModuleScope;

$scope = $matchedRoute->getRouteEntry()->getMetadataOfType(ModuleScope::class);
if ($scope instanceof ModuleScope) {
    $components = $scope->components;
}
```

During dispatch, `ModuleScope` and its `ComponentRegistry` are available through dependency injection. Page rendering automatically uses that registry, including nested components and layouts. Routes registered directly on the application router have no module scope and use the application registry.

Calling `$context->root()` changes only where a module registers a route; it preserves the owning module scope. If a shared resource route already exists, its original owner remains unchanged.

Modules can also register services into the application container:

```php
final class BlogToolsModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->bind(BlogIndexer::class)->toSelf()->singleton();
    }
}
```

Module bindings are added to the same application container used by routes, pages, command handlers, and components.

When providers and modules register the same token, the last binding registered before resolution wins. Once the owning injector has created a singleton for that token, it continues returning that instance for its lifetime, even if the binding is replaced later. Register singleton overrides before the first lookup.

```php
$context->bind(Mailer::class)->to(FakeMailer::class);
```
