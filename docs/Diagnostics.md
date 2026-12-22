# Diagnostics history

[Atom Framework](Index.md)

Diagnostics records HTTP requests in a dedicated SQLite file. The module provides
an optional Atom Pages overview and a PHP read API.
The [development toolbar](Modules.md#development-toolbar)
is optional. When both modules are enabled, they share the same request, query,
view and log collectors. With the toolbar disabled, Diagnostics counts template
and component renders without keeping per-view timings or cache statistics.

## Enable collection

Install the PHP `pdo_sqlite` extension. For the sample application, set
`APP_DEBUG=true` and `ATOM_DIAGNOSTICS=true` in the local environment. Add
`ATOM_DEVTOOLS=true` to display the toolbar too. Both switches default to off.

In another application, register Diagnostics before the middleware you want
to observe. The following example shows the defaults.

```php
use Atom\Config\Env;
use Atom\Module\ModuleRegistry;
use Atom\Modules\Diagnostics\Diagnostics;

protected function modules(ModuleRegistry $modules): void
{
    if (Env::bool("APP_DEBUG") && Env::bool("ATOM_DIAGNOSTICS")) {
        $modules->add(Diagnostics::module(
            database: "@root/storage/diagnostics.sqlite",
            slowQueryMs: 100,
            retentionDays: 7,
        ), "/diagnostics");
    }
}
```

Choose a private, writable file outside the public directory. Relative paths
resolve from the application root. Use `:memory:` for tests. Diagnostics creates
the directory and schema on first use. It initializes only empty SQLite files
with both application ID and user version set to zero. It rejects unrelated
databases and unsupported Diagnostics schema versions without modifying them.
It uses its own PDO connection, independently of the application database.

The first open of a version 1 Diagnostics database automatically adds the
log timestamp index and upgrades the schema to version 2 in one transaction.
Existing history is preserved. The upgrade needs write access and may take
longer for large log tables. No manual migration command is required.

## Open the overview

With the sample app running locally, visit an application page and open
`/diagnostics`. The overview requires `Atom\Page\PageServices` and a non-root
mount path. Omit the mount path for collection alone.

The mounted dashboard registers Atom's client resources and loads the
versioned Atom and morphdom scripts. No separate client registration is
required. Links and GET filters use `atom:navigate` and still work with
JavaScript disabled. Request detail section links use native fragments.
Changing filters or the time range returns to the first page. **Older**
and **Newer** keep the selected filters in the URL.

Choose the last hour, 24 hours (default) or seven days. Totals, average duration,
slow queries, HTTP 5xx errors, request activity and the status breakdown cover
all retained requests in the selected interval. The table shows the ten latest.
Times use the server timezone. Refreshing the overview and loading its assets
do not add requests to history or show the toolbar.

The page accepts direct loopback requests only and rejects `Forwarded` and
`X-Forwarded-For` headers. Keep the module disabled on public deployments.
A local reverse proxy can hide the original client address.

## Inspect a request

Open **Requests** at `/diagnostics/requests` or select a recent request on
the overview. The list uses the selected time range and shows 20 requests per
page. The exception count includes handled exceptions, even for HTTP 200.

Search by any part of a stored route pattern, such as `articles` or `{id}`.
Search treats `%` and `_` literally. Use `Unmatched` for requests without a
matched route. The HTTP method and status menus show values recorded during
the selected time range. Combine them to narrow the list, then press Enter
or choose **Apply filters**. **Clear** keeps the time range.

For example, `/diagnostics/requests?range=7d&route=articles&method=GET&status=200`
shows matching GET requests that returned HTTP 200 during the last seven days.

Select a route to open `/diagnostics/requests/{id}`. The detail page shows
the stored request summary, slow SQL, log messages with expandable context
and exception locations for that request. Links from Slow queries, Logs and
Exceptions open the same detail page. **Back to requests** restores the
list's filters and page number when you opened the request from that list.

Direct links work while the request is retained, independently of the list's
time range. Missing, expired and cleared requests return HTTP 404.

## Inspect slow queries

Open **Slow queries** from the navigation or the overview card. The sample
path is `/diagnostics/slow-queries`. Both links keep the selected time range.
The page lists 20 statements at a time, newest requests first. Each entry
shows the recorded SQL, execution time in milliseconds, application file and
line when available, HTTP method, route pattern and request start time.

Search the recorded SQL and route pattern by substring. Both fields treat
`%` and `_` literally. Enter a minimum duration in milliseconds to include
queries at or above that value. For example,
`/diagnostics/slow-queries?range=7d&sql=SELECT&route=articles&min_ms=150.25`
finds recorded queries containing SELECT on routes containing articles that
took at least 150.25 ms. **Clear** keeps the selected time range.

Search terms appear in the URL. Avoid pasting sensitive SQL literals.
Filtering only affects the displayed history.

The current threshold applies to new recordings. Changing it does not
reclassify stored queries. The overview counts every slow execution, while
the list can only show the first 100 captured per request.

## Browse logs

Open **Logs** in Diagnostics or visit `/diagnostics/logs` in the sample app.
The page shows 20 messages at a time, newest first. Each timestamp includes
milliseconds and the original UTC offset. Expand **Context** to inspect the
sanitized JSON recorded with a message.

Search by message, sanitized JSON context (keys or values) and route pattern.
Choosing a PSR-3 severity applies the current search terms. **All levels**
keeps the search and removes the severity restriction. **Clear** resets all
filters except the time range.

For example, `/diagnostics/logs?range=1h&level=warning&message=retry&context=import&route=jobs`
shows warnings from the last hour matching all three terms. Search terms
appear in the URL, so avoid entering secrets. Changing the time range keeps
the filters. Refresh returns to the latest matching messages.

## Browse exceptions

Open **Exceptions** or visit `/diagnostics/exceptions` in the sample app.
The page lists 20 exceptions at a time, newest requests first. Each entry
shows the exception class, source filename and line, request ID, HTTP method,
route pattern, response status and request start time. When present, the
error ID matches the reference shown on the error page.

Search by any part of the exception type, source filename or route pattern.
For example, `/diagnostics/exceptions?type=Runtime&file=Controller.php&route=articles`
shows exceptions matching all three terms. The source search uses the filename
without its directory. Search for `Unmatched` to find requests without a route.
Changing the time range keeps your filters. **Clear** keeps the time range.

An exception passed to the logger can belong to a successful request.
Multiple exceptions with the same request ID came from one request.
Use `$store->request($id)` to inspect its stored summary.

## Inspect history

Inject `Atom\Diagnostics\DiagnosticStore` or get it from an initialized application.

```php
use Atom\Diagnostics\DiagnosticStore;

$store = $app->getInjector()->get(DiagnosticStore::class);
$recent = $store->requests(limit: 20);
if ($recent !== []) {
    $id = $recent[0]["id"];
    $request = $store->request($id);
    $logs = $store->logs(requestId: $id);
    $queries = $store->slowQueries(requestId: $id);
    $exceptions = $store->exceptions(requestId: $id);
}
```

Lists return associative rows, newest first, with a default limit of 50 and a
maximum of 100. Use `offset` for subsequent pages. Omit `requestId` for entries
across requests. The SQLite request ID links each entry to its summary.

- **Requests** include the start time as Unix seconds, method, matched route pattern,
  status, elapsed milliseconds, PHP peak memory in bytes, query counts and timing,
  log severity counts and template and component counts. Unmatched routes have a
  null pattern. Timing covers the middleware call before storage and toolbar rendering.
- **Logs** retain the first 100 PSR-3 messages per request, including timestamp,
  level and sanitized context. Messages are limited to 4,096 bytes.
- **Slow queries** retain up to 100 statements meeting the threshold, with the
  execution time and application location when available. Set `slowQueryMs: 0`
  to collect every statement up to that limit. The toolbar keeps its own 100 ms
  warning threshold. Only registered ORM connections participate. Bound values
  and direct PDO calls are excluded. Stored SQL is limited to 16,384 bytes.
- **Exceptions** retain up to 20 locations per request, with the type, filename,
  line and error reference when available. These come from PSR-3 exception
  context or a failure escaping the middleware. Exception messages, arguments
  and stack traces are excluded from exception records.

Request summaries omit concrete URLs, request bodies, headers and query parameters.
Log messages and SQL literals can still contain private data. Use placeholders,
avoid logging secrets and restrict access to the database and its journal files.

## Retention and failures

Each request writes its summary and related entries in one transaction. Successful
writes also prune expired requests and their entries. Call `$store->prune()` to
remove expired history on demand or `$store->clear()` to remove all history.

If a write fails, the application response is preserved. Inspect `$store->lastError`
on the same instance for the latest write error. A successful write resets it.
Explicit reads and maintenance calls report database errors to their caller.
