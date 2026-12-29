# Atom for Slim 4

The adapter combines Atom View, Components, Client and Pages with Slim 4 and PSR-7. It requires PHP 8.4 with sessions. Bring your own PSR-7 implementation. The [Field Notes app](https://github.com/atom-fm/atom/blob/master/apps/slim-client/README.md) uses Slim PSR-7 and PHP-DI.

## Install

```sh
composer require "atom-fm/slim:^0.1"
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

Pass a component map such as `["NotesLayout" => Layout::class]` as the second argument to AtomView to add application components before the registry is sealed. To render a template directly, return `$views->render($response, "Archive", $data)`. It resolves `Views/Archive.atom.html` and writes HTML to the supplied response.

## Pages

Map Slim routes to a fresh page instance per request. For the [counter example](https://github.com/atom-fm/atom/blob/master/packages/slim/tests/CounterPage.php), use the following route with the setup above.

```php
$app->map(["GET", "POST"], "/counter/{id:[0-9]+}", function ($request, $response, $args) use ($pages) {
    return $pages->respond($request, $response, new CounterPage((int) $args["id"]));
});
```

By default, the responder looks for [CounterPage.atom.html](https://github.com/atom-fm/atom/blob/master/packages/slim/tests/CounterPage.atom.html) beside the page class. Set `public const string TEMPLATE = "FieldNotes";` to use a named view. Override `viewData()` to supply variables alongside `$page` and `$csrfToken`.

The responder reuses an active PHP session or starts one. It stores the CSRF token and page state under `$_SESSION["atom"]`. Public `#[Uri]` values and the page class identify the session entry for `#[State]` properties. Initialize these values from route parameters before dispatch. Tabs with the same key share state.

GET and HEAD render the page. POST reads the parsed form body. Include a hidden `_csrf` field bound to `$csrfToken`. The Form component's `submit` value supplies `_action`. Invalid tokens render the page with status 403. Missing or invalid actions return 400. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle). Apply authorization in the host application.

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

Expose a public `$form` extending `Atom\Page\BoundForm` on the page. List its writable text properties in `protected function fields(): array`. The adapter binds trimmed strings before the annotated action runs. Missing or non-string values become empty strings. Keep identifiers and dependencies outside the list.

```html
<Form :model="$this->form" submit="form.submit(true)" csrf>
    <TextField name="name" label="Product name" errorRole="alert" />
    <Button type="submit">Save</Button>
</Form>
```

The adapter supplies the CSRF field. Keep host CSRF checks enabled. Pass field names mapped to lists of messages to `$this->validationResult($errors)`. Return null after failed validation to render errors with HTTP 422.

Return `Atom\Page\ActionResult::saved("Product changes saved.", "/products")` after saving. The adapter redirects with HTTP 303. On the next render, use `$this->hasFlash()` and `$this->flashMessage()` to display the message once.
