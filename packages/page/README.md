# Atom Page

`atom-fm/page` provides URI bindings, state serialization, and action dispatch for plain PHP models. It requires PHP 8.4.

## Install

```bash
composer require "atom-fm/page:^1.7"
```

## Routing and discovery

`#[PageRoute("/articles/{id}", name: "article")]` can be repeated on a concrete page class. Pass `actions: false` to expose a read-only route on a class that also handles form submissions.

```php
$routes = (new \Atom\Page\PageDiscovery())->discover($directory, MyPage::class);
$plans = (new \Atom\Page\PageRouteCompiler())->compile($routes);
foreach ($plans as $plan) {
    // Translate $plan->descriptor->path, $plan->placeholders and
    // $plan->actionMethods to the host router's rules.
}
```

Discovery loads PHP files recursively. Use a trusted directory containing page classes. The optional second argument limits matches to subclasses or implementations of the supplied type. Descriptors include the path, class, name, title, description and middleware. The host adapter translates parameters and enforces HTTP methods and middleware. Action discovery follows public typed nested objects up to two levels by default.

The compiler orders routes by specificity and rejects duplicate names, ambiguous path shapes and missing bindings. Match the compiled plan with the host router, then pass its parameters to the lifecycle.

```php
$parameters = $plan->parameters($page, $pathValues, $queryValues);
$lifecycle = new \Atom\Page\PageLifecycle($page, $routeId, parameters: $parameters);
// Read stored state with $lifecycle->key and pass initialize: $page->init(...) to run().
```

The lifecycle uses typed input values to identify state. It restores the stored snapshot, assigns request properties, calls the optional initializer, and then binds forms and dispatches actions. Select templates inside the render callback to observe the final page state.

## Two-way URL binding

For compiled routes, pass an `onUri` callback to `PageLifecycle::run()`. A successful POST action returning null on a page with `#[Uri]` properties supplies the destination values and serialized snapshot to this callback. Validation failures, saved results and explicit responses bypass it.

`$parameters->urlValues($page, ["page" => 2])` builds values for the host router without changing the object. It accepts property names or URI aliases, preserves matched `FromRoute` and supplied `FromQuery` parameters, and drops optional URI query values that equal their declared defaults. Unbound query parameters are omitted.

Return rendered HTML or a redirect and save the snapshot under the destination identity. Returning null keeps the ordinary render and persistence flow.

## Page attributes

- `#[FromRoute("id")]` takes a value only from a matched path placeholder. Other routes on the class keep the property default.
- `#[FromQuery("q")]` takes a value only from the query string.
- Compiled bindings support public writable `int` and `string` properties, including nullable ones. `#[Uri]` uses the path if the route declares a matching placeholder and otherwise uses the query. Invalid inputs raise `InvalidPageParameterException` with the input source.

- `#[Uri]` declares named URI values. `UriBindings::collect()` gives the host router values and defaults for URL generation. The host supplies URL generation.
- `#[State]` declares values to carry between requests. `StateSerializerInterface` defines serialization for plain objects. `JsonStateSerializer` reads and writes the existing Atom base64url JSON format. The encoding provides no integrity or authorization guarantees. Keep authoritative data on the server and choose how to protect or store state in the host application.
- `#[PageAction]` declares callable methods and their HTTP methods. `PageActionParser` parses an expression into a `PageActionCall`. `PageActionDispatcher` resolves and invokes the annotated method described by that call. Hosts can implement `PageActionInvokerInterface` to bind arguments and resolve services through their own container.

## Cache compiled route plans

`PageDiscoveryCache` combines discovery and compilation across an ordered set of directories. Pass a private, writable cache directory to the constructor or use `PageDiscoveryCache::configured()` to read `ATOM_PAGE_CACHE_DIR` from the process environment. With no directory configured, discovery runs on every call.

```php
$plans = Atom\Page\PageDiscoveryCache::configured()->routes(
    [__DIR__ . "/Pages"],
    AppPage::class,
);
```

Yii 1, Yii 2, Yii 3 and Slim use this automatically. The first lookup writes JSON metadata by atomic rename. The key includes the cache format, page base class and ordered directories. Cache hits reconstruct route descriptors, typed bindings and action methods. Call `$plan->pageClass()` to load the matched class before constructing it. Keep unrelated classes autoloadable. Routes with middleware instances use live discovery.

Treat cache contents as trusted application code. Use a directory outside the web root, writable only by the application. There is no source scan on a hit. Rotate directories on deployment or remove the generated `atom-pages-*.json` files after changing page files, actions, bindings or dependencies.

## View state

Native Atom, Yii 1, Yii 2, Yii 3, Symfony, Laravel and Slim sign browser snapshots
by default. Pages declare `#[State]` properties. The renderer emits an `atom-state`
meta element. Atom Client posts its value as `_state` and replaces it after each
render. Tabs evolve independently. A fresh GET, including a reload, starts from
page defaults. Use `#[Uri]` for bookmarkable inputs and application storage for
data that must survive reloads. Plain HTML forms need to submit the current
`_state` value to continue a snapshot.

| ATOM_STATE_STORE | ATOM_STATE_ENCRYPT | Browser receives |
| --- | --- | --- |
| `page` (default) | `0` (default) | HMAC-SHA256 signed snapshot |
| `page` | `1` | AES-256-GCM encrypted snapshot |
| `session` | `0` | Reference to a session snapshot |
| `session` | `1` | Reference to an encrypted session snapshot |

Use environment variables visible to PHP. Set `ATOM_STATE_KEY` to a private
64-character hexadecimal key shared across application workers. Generate once
with `php -r "echo bin2hex(random_bytes(32));"`. Without a key, browser mode
generates one in the host session. A configured key permits snapshot reuse across
sessions. Encryption requires OpenSSL. Encrypted session storage also requires
an independent configured key. Signed content remains readable. Always enforce
CSRF, authorization and freshness separately.

Session mode keeps the newest snapshots that fit `ATOM_STATE_HISTORY_COUNT`
(default 32) and `ATOM_STATE_HISTORY_BYTES` (default 1048576). Both limits are
positive integers. The byte budget covers the serialized history array. A snapshot
larger than the whole budget raises `LengthException` without replacing the history.
Expired or invalid references return HTTP 400. Reload after upgrading from the
previous adapters, changing modes or rotating keys.

## Shared page lifecycle

The six adapters check HTTP methods and CSRF, then pass a `PageRequest` and
`PageStateManager` to `PageLifecycle::respond()`. The host applies the supplied
HTML filter after rendering, before writing the response body. Direct native
responses skip snapshot rendering. For a non-XHR URI redirect the adapter stages
a protected snapshot for the destination GET. The internal snapshot argument
is for server-created navigation only. Never pass client input there.

Use `StateSessionInterface` or wrap the host session's read and write methods in
`StateSession`. With no explicit `PageStateOptions`, the manager reads environment
settings. Instantiate it per request. No HTTP package is required.

`$lifecycle->key` is an instance property derived from the model class, optional route scope and URI bindings. Use the same key for reading and writing. The lifecycle restores state before dispatch. GET and HEAD render without invoking actions. POST accepts an `_action` expression such as `save`, `add(2)` or `cart.add(2)`.

```php
use Atom\Page\PageAction;

final class Cart
{
    public int $quantity = 0;

    #[PageAction]
    public function add(int $amount): void
    {
        $this->quantity += $amount;
    }
}
```

Initialize a public `Cart $cart` property on the page and submit `cart.add(2)`. Mark the property with `#[State]` to persist its public data. The serializer restores nested public fields with concrete class types recursively, including backed enums. It reuses initialized objects, including those held by readonly properties. Arrays remain arrays. Keep services and request objects out of serialized state. Each target segment must be an initialized public instance property containing an object. Only public methods annotated for the request method can run. Validate business rules and permissions in the application.

For encrypted transports, `JsonStateSerializer` implements `RawJsonStateSerializerInterface`.
Use `serializeJson()` and `deserializeJson()` to omit the Base64URL wrapper when the transport
already encodes its output. The normal `serialize()` and `deserialize()` methods keep their
existing format.

The default dispatcher checks positional arguments, including optional and variadic parameters. Quoted strings, integers, floats, booleans and null retain their types. Invalid input raises `InvalidPageActionInputException`, which the adapters map to HTTP 400. Exceptions inside an action propagate.

The lower-level `PageLifecycle::run()` accepts a host-provided serialized snapshot and optional persistence callback. With a callback, both rendered and direct responses persist state after successful completion. A null value clears previous state.

## Binding forms

In the six framework adapters, declare public instance properties with `#[Atom\Page\FormModel]` and initialize them before the action runs. A form extends `BoundForm` and lists writable string fields in `fields()`. The page can use any property name.

```php
use Atom\Page\BoundForm;
use Atom\Page\FormModel;
use Atom\Page\PageAction;

final class Filters extends BoundForm
{
    public string $search = "";

    protected function fields(): array
    {
        return ["search"];
    }
}

final class Catalogue
{
    #[FormModel]
    public readonly Filters $filters;

    public string $query = "";

    public function __construct()
    {
        $this->filters = new Filters();
    }

    #[PageAction]
    public function apply(): void
    {
        $this->query = $this->filters->search;
    }
}
```

After the dispatcher checks the action and arguments, a page action binds every marked model from the same flat POST body. A nullable property set to `null` is skipped. When no properties are marked, the conventional public `$form` still works. A nested action binds only its target when it extends `BoundForm`. Use nested actions for independent forms with overlapping field names.

Binding trims strings and clears missing or non-string fields. Keep identifiers, dependencies and computed properties outside `fields()`. Validation errors on any bound model trigger the invalid-form callback for a null result and prevent URI navigation.

## Test in isolation

The runtime requires only PHP. PHPUnit is a development dependency. From this directory run:

~~~bash
composer install
composer test
~~~

The tests exercise plain PHP models and check that the manifest declares only PHP as a runtime requirement. Host-specific argument binding and service resolution belong in the host's invoker. Request handling, session storage, and rendering belong to the host.
