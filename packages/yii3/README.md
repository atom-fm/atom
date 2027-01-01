# Atom for Yii 3

This PHP 8.4 adapter combines Atom View, Components, Client and Page with Yii 3 routing, sessions and PSR-7 responses.

## Base classes

Use `Atom\Yii3\Page` for pages discovered through `#[PageRoute]` and
`Atom\Yii3\Form` for form models. For a page you register and invoke
through a controller or manual route, extend `Atom\Yii3\ControllerPage`.

## Install

```sh
composer require "atom-fm/yii3:^0.4.1"
```

Yii needs a PSR-17 HTTP factory and a router implementation. Keep the providers already configured by your application. For a new project without either provider, install them in the same command.

```sh
composer require "atom-fm/yii3:^0.4.1" "httpsoft/http-message:^1.1" "yiisoft/router-fastroute:^4.0"
```

## Views and assets

Bind `Atom\View\Render\ViewRenderer` to a factory returning `Atom\Yii3\AtomView::renderer()`. Pass a map of component names to classes to include project components alongside the built-ins. See [web DI](https://github.com/atom-fm/atom/blob/master/apps/yii-catalogue/config/web/di/atom-view.php).

Inject `AtomView` to return HTML responses directly. Calling `$view->relativeTo($this)->render("index", $data)` looks for `index.atom.html` beside the owner, then under `@src/Web`. Configure the Yii alias and PSR-17 response and stream factories in the host.

Include `Group::create()->routes(...AtomAssets::routes())` in the Yii router. The five fixed routes provide Tabler and dialog styles plus three deferred scripts. Load `/assets/atom.js`, `/assets/morphdom.js` and `/assets/atom-morphdom.js` in that order. The [layout](https://github.com/atom-fm/atom/blob/master/apps/yii-catalogue/src/Shared/Layout/Catalogue/CatalogueLayout.atom.html) keeps the navigation and body inside one `atom:update-root`.

## Discovered pages

Register the discovered routes in `config/common/routes.php`. Use a trusted directory of autoloadable PHP classes. Keep session and CSRF middleware before the Yii router and apply any access controls to the route group.

```php
use Atom\Yii3\AtomAssets;
use Atom\Yii3\PageRoutes;
use Yiisoft\Router\Group;

return [
    Group::create()->routes(...AtomAssets::routes()),
    Group::create()->routes(...PageRoutes::discover(dirname(__DIR__, 2) . "/src/Web/Pages")),
];
```

Create `src/Web/Pages/ArticlesPage.php`.

```php
<?php

namespace App\Web\Pages;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\Uri;
use Atom\Yii3\Page;

#[PageRoute("/articles", name: "articles")]
final class ArticlesPage extends Page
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

Place `ArticlesPage.atom.html` beside it. Include the Atom Client and MorphDOM assets in your layout.

```html
<main atom:update-root>
    <p>Page {{ $page->page }}</p>
    <Form csrf submit="next"><Button type="submit">Next</Button></Form>
</main>
```

The compiler registers one named Yii route per path. Direct and nested POST actions enable POST on that route. Use `actions: false` for a read-only route. Inject services through the page constructor. The adapter restores state, binds typed request values and calls `init()` before dispatch. Use `$this->notFound()` for a missing record. Override `template()` to select another file. Relative names resolve under the configured AtomView directory or beside the page.

Use `Atom\Page\FromRoute` and `Atom\Page\FromQuery` for one-way inputs. A public writable `int` or `string` with `#[Uri]` is bound to a matching placeholder or otherwise to the query string. Generate a link with `$this->url(["page" => 2])`. Successful actions return fresh HTML and `X-Atom-Uri` for Atom Client, or redirect with HTTP 303 for a regular form POST. Default values disappear from the query. URI actions transfer state to the destination snapshot.

## Controller-based pages

Configure Yii session and CSRF middleware before routing. The host validates CSRF, authorizes access and binds route parameters. Create a fresh `ControllerPage` per request and inject `Atom\Yii3\PageResponder` into the route handler.

```php
return $this->pages->respond($request, new CounterPage($item));
```

The [counter fixture](https://github.com/atom-fm/atom/blob/master/packages/yii3/tests/CounterPage.php) shows the attributes. By default the responder looks for `CounterPage.atom.html` next to the class. Pass a third argument such as `"form"` for a named template. The template receives `$page`, `$csrfToken` and the values from `viewData()`.

GET and HEAD render the page. Include the Yii CSRF field. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle). Return a PSR-7 response for a redirect, or return null to render again.

The adapter scopes `#[State]` snapshots by page class and public `#[Uri]` values. Initialize URI properties before calling the responder.

Run `composer install` and `composer test` here for standalone checks.

## Template-only components

Pass `componentDirectory` and `strictComponents: true` as named arguments to `AtomView::renderer()`. Both options are independent and disabled by default. Atom View 1.4 recognizes `<Slot />` automatically. With View 1.3, map `Slot` to `Atom\View\Component\Slot` in `components`. See the [Atom View 1.4 guide](https://github.com/atom-fm/view/blob/v1.4.0/readme.md#template-only-components).

## Bound forms

Mark a public property with `#[FormModel]` and initialize it in the constructor or `init()`.

```php
use Atom\Page\FormModel;

// Inside the page class
#[FormModel]
public readonly ProductForm $form;
```

Extend `Atom\Yii3\Form` and list writable string properties in `protected function fields(): array`. Keep identifiers and services outside the list. Values are trimmed. Missing or non-string values become empty strings.

A nested action like `form.submit(true)` binds only its target. A page action binds all marked models using the same POST fields. Choose distinct field names when sharing a submission. Without an attribute, page actions still bind the public `$form` property.

```html
<Form :model="$this->form" submit="form.submit(true)" csrf>
    <TextField name="name" label="Product name" errorRole="alert" />
    <Button type="submit">Save</Button>
</Form>
```

In `#[PageAction] public function submit(bool $commit)`, validate before saving. Install yiisoft/validator and pass its validator to $this->validate($validator). Set csrfParam on PageResponder if the middleware uses a custom field name. Return null on failure to render field errors with HTTP 422. The form emits the host CSRF field automatically. Keep host validation enabled.

## Successful actions

Return `Atom\Page\ActionResult::saved("Product changes saved.", "/products")` from the page or its nested form action. The adapter sends a 303 redirect and exposes the message once on the next rendered page. Omit the location to return to the submitted URI. Native responses still work.

```html
@if($this->hasFlash())
    <Alert variant="success" role="status">{{ $this->flashMessage() }}</Alert>
@endif
```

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
