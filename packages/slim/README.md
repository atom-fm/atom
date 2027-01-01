# Atom for Slim 4

The adapter combines Atom View, Components, Client and Pages with Slim 4 and PSR-7. It requires PHP 8.4 with sessions. Bring your own PSR-7 implementation. The [catalogue app](https://github.com/atom-fm/atom/blob/master/apps/slim-client/README.md) uses Slim PSR-7 and PHP-DI.

## Base classes

Use `Atom\Slim\Page` for pages discovered through `#[PageRoute]` and
`Atom\Slim\Form` for form models. For a page you register and invoke
through a controller or manual route, extend `Atom\Slim\ControllerPage`.

## Install

```sh
composer require "atom-fm/slim:^0.4.1"
```

## Setup

```php
use Atom\Slim\AtomAssets;
use Atom\Slim\AtomView;
use Atom\Slim\PageResponder;
use Slim\Factory\AppFactory;

$app = AppFactory::create();
$views = new AtomView(__DIR__ . "/Views");
$pages = new PageResponder($views);
AtomAssets::register($app);
```

Pass a component map such as `["CatalogueLayout" => Layout::class]` as the second argument to AtomView to add application components before the registry is sealed. To render a template directly, return `$views->render($response, "Products", $data)`. It resolves `Views/Products.atom.html` and writes HTML to the supplied response.

## Discover pages

Discovery is available in version 0.4 with Atom Page 1.4. With the setup above, register the directory once.

```php
$routes = new Atom\Slim\PageRoutes($pages, static fn(string $class) => new $class());
$routes->discover($app, __DIR__ . "/Pages");
```

With PHP-DI, pass `$container->make(...)` as the factory to create a fresh page for each render. Apply middleware through Slim route groups.

```php
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\Uri;
use Atom\Slim\Page;

#[PageRoute("/products", name: "products")]
final class ProductsPage extends Page
{
    #[Uri]
    public int $page = 1;

    #[PageAction]
    public function next(): void
    {
        ++$this->page;
    }
}
```

Place `ProductsPage.atom.html` beside the class or in the configured view directory. Override `template()` to select a different file. Bind a form to `next` and use `$page->url(["page" => 2])` for a direct link.

The responder restores the submitted snapshot and binds typed parameters before calling `init()`. Use `#[FromRoute]` or `#[FromQuery]` for input from a single source. Use `#[Uri]` for two-way synchronization. When an action changes the URL, Atom Client receives the destination HTML and `X-Atom-Uri`. Ordinary form submissions receive a 303 redirect. A failed CSRF check returns 403 before initialization.

## Manual routes

Map Slim routes to a fresh page instance per request. For the [counter example](https://github.com/atom-fm/atom/blob/master/packages/slim/tests/CounterPage.php), use the following route with the setup above.

```php
$app->map(["GET", "POST"], "/counter/{id:[0-9]+}", function ($request, $response, $args) use ($pages) {
    return $pages->respond($request, $response, new CounterPage((int) $args["id"]));
});
```

By default, the responder looks for [CounterPage.atom.html](https://github.com/atom-fm/atom/blob/master/packages/slim/tests/CounterPage.atom.html) beside the page class. Set `public const string TEMPLATE = "index";` to use a named view. Override `viewData()` to supply variables alongside `$page` and `$csrfToken`.

The responder reuses an active PHP session or starts one. It stores the CSRF token and optional state history under `$_SESSION["atom"]`. Public `#[Uri]` values and the page class scope the snapshot for `#[State]` properties. Initialize these values from route parameters before dispatch.

GET and HEAD render the page. POST reads the parsed form body. Include a hidden `_csrf` field bound to `$csrfToken`. The Form component's `submit` value supplies `_action`. Invalid tokens return status 403. Missing or invalid actions return 400. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle). Apply authorization in the host application.

Return a PSR-7 response from an action to redirect, or return null to render the page again.

## Client assets

The five fixed GET routes include `/assets/tabler.min.css`, `/assets/atom-dialog.css` and the following scripts. Use one consistent `atom:update-root` around the changing content and mark links with `atom:navigate`.

```html
<script defer src="/assets/atom.js"></script>
<script defer src="/assets/morphdom.js"></script>
<script defer src="/assets/atom-morphdom.js"></script>
```

Run `composer install` and `composer test` here for standalone Slim request and response tests.

## Bound forms and action results

Mark a public property with `#[FormModel]` and initialize it in the constructor or `init()`.

```php
use Atom\Page\FormModel;

// Inside the page class
#[FormModel]
public readonly ProductForm $form;
```

Extend `Atom\Slim\Form` and list writable string properties in `protected function fields(): array`. Keep identifiers and services outside the list. Values are trimmed. Missing or non-string values become empty strings.

A nested action like `form.submit(true)` binds only its target. A page action binds all marked models using the same POST fields. Choose distinct field names when sharing a submission. Without an attribute, page actions still bind the public `$form` property.

```html
<Form :model="$this->form" submit="form.submit(true)" csrf>
    <TextField name="name" label="Product name" errorRole="alert" />
    <Button type="submit">Save</Button>
</Form>
```

The adapter supplies the CSRF field. Keep host CSRF checks enabled. Pass field names mapped to lists of messages to `$this->validationResult($errors)`. Return null after failed validation to render errors with HTTP 422.

Return `Atom\Page\ActionResult::saved("Product changes saved.", "/products")` after saving. The adapter redirects with HTTP 303. On the next render, use `$this->hasFlash()` and `$this->flashMessage()` to display the message once.

## Cache discovered pages

Set the process environment variable `ATOM_PAGE_CACHE_DIR` to a private, writable directory outside the web root. Use a new directory per deployment. The first request writes the compiled route metadata. Subsequent requests skip discovery and compilation. Leave the variable unset in development.

After changing routes, page classes, action signatures, bindings or dependencies, switch to a fresh cache directory or remove the generated `atom-pages-*.json` files before serving traffic. Register dependencies with the application autoloader because only the matched page file is loaded on a cache hit.

## Page titles and missing records

Set a default on a discovered page with `#[PageRoute("/products", title: "Products")]`.
A string `$title` property set during initialization takes precedence. Use
`{{ $this->pageTitle() }}` in the page template to read the result. The method
returns `null` when neither title is set.

Call `$this->notFound("Product not found.")` from `init()` or a page action to
stop processing and return HTTP 404. The message is optional.

## View state

Signed browser snapshots are the default. Atom Client returns the current token on
each action. Tabs have independent snapshots and a fresh GET resets page state.
See [shared view state settings](https://github.com/atom-fm/page#view-state)
for encryption, session storage, signing keys and history limits.
