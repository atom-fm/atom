# Atom for Laravel

Use Atom Pages, View, Components and Client in a Laravel 12 application running PHP 8.4. The [catalogue app](https://github.com/atom-fm/atom/blob/master/apps/laravel-client/README.md) uses discovered pages and Atom templates directly.

## Base classes

Use `Atom\Laravel\Page` for pages discovered through `#[PageRoute]` and
`Atom\Laravel\Form` for form models. For a page you register and invoke
through a controller or manual route, extend `Atom\Laravel\ControllerPage`.

## Install

```sh
composer require "atom-fm/laravel:^0.4"
```

## Register the provider

Laravel discovers `Atom\Laravel\AtomServiceProvider` through Composer. If discovery is disabled, register the provider in `bootstrap/providers.php`.

Register the five fixed asset routes once in `routes/web.php` with `Atom\Laravel\AtomAssets::routes();`. The stylesheets are `/assets/tabler.min.css` and `/assets/atom-dialog.css`. For enhanced navigation, include these scripts in order and use one consistent `atom:update-root` around the changing content.

```html
<script defer src="/assets/atom.js"></script>
<script defer src="/assets/morphdom.js"></script>
<script defer src="/assets/atom-morphdom.js"></script>
```

## Blade and Atom views

Laravel resolves `view("products", $data)` and Blade's `@include("products")` to `resources/views/products.atom.html` when present. Atom templates take precedence if a Blade template has the same name. To render Atom components inside Blade, put the block delimiters on their own lines.

```html
@atom
    <Button href="/products" atom:navigate>{{ $label }}</Button>
@endatom
```

Both forms use the same component registry. Add custom components in `config/atom.php` with `return ["components" => ["ProjectLayout" => ProjectLayout::class]];`. Run `php artisan view:clear` after changing Blade compilation settings.

## Discovered pages

In `routes/web.php`, register `Atom\Laravel\PageRoutes::discover(app_path("Pages"));` alongside the assets. This uses the web middleware group. The route action contains plain metadata and supports `php artisan route:cache`. Rebuild the cache after changing page attributes.

Create `app/Pages/ArticlesPage.php`.

```php
<?php

namespace App\Pages;

use Atom\Laravel\Page;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\Uri;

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

Place `ArticlesPage.atom.html` beside the class or in `atom.template_directory`. Override `template()` for a specific file. Include the client scripts in the layout.

```html
<main atom:update-root>
    <p>Page {{ $page->page }}</p>
    <Form csrf submit="next"><Button type="submit">Next</Button></Form>
</main>
```

Laravel resolves a fresh page through the container. Inject services through the constructor. The adapter restores the submitted snapshot, binds `#[FromRoute]`, `#[FromQuery]` and `#[Uri]` properties, then calls `init()`. Use `actions: false` on read-only routes. Apply Laravel middleware to the route group.

Use `$this->url(["page" => 2])` for links. An action that changes a URI property returns fresh HTML and `X-Atom-Uri` to Atom Client. Ordinary POSTs redirect with HTTP 303. Default query values are omitted.

## Controller-based pages

A page implements Laravel's `Responsable` contract. Return a fresh page from a route or controller in the web middleware group so Laravel supplies sessions and CSRF validation.

```php
Route::match(["GET", "POST"], "/counter/{item}", static function (int $item) {
    return new CounterPage($item);
})->whereNumber("item");
```

The [counter model](https://github.com/atom-fm/atom/blob/master/packages/laravel/tests/CounterPage.php) demonstrates `#[Uri]`, `#[State]` and `#[PageAction]`. The default template is `CounterPage.atom.html` beside the class. Set `public const string TEMPLATE = "index";` for a named Laravel view. Override `viewData()` to add variables alongside `$page` and `$csrfToken`.

```html
<Form method="post" submit="increment">
    <input type="hidden" name="_token" :value="$csrfToken" />
    <Button type="submit">Count {{ $page->count }}</Button>
</Form>
```

Snapshots are scoped by page class and public URI bindings. Initialize these bindings from Laravel route values.

POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle). Return a redirect or other HTTP response to finish an action. Return null to render again, optionally setting `$this->status = 422` for validation errors. Keep authorization in Laravel.

Run `composer install` and `composer test` in this directory for standalone checks.

## Bound forms and action results

Mark a public property with `#[FormModel]` and initialize it in the constructor or `init()`.

```php
use Atom\Page\FormModel;

// Inside the page class
#[FormModel]
public readonly ProductForm $form;
```

Extend `Atom\Laravel\Form` and list writable string properties in `protected function fields(): array`. Keep identifiers and services outside the list. Values are trimmed. Missing or non-string values become empty strings.

A nested action like `form.submit(true)` binds only its target. A page action binds all marked models using the same POST fields. Choose distinct field names when sharing a submission. Without an attribute, page actions still bind the public `$form` property.

```html
<Form :model="$this->form" submit="form.submit(true)" csrf>
    <TextField name="name" label="Product name" errorRole="alert" />
    <Button type="submit">Save</Button>
</Form>
```

The adapter supplies the CSRF field. Keep host CSRF checks enabled. Pass field names mapped to lists of messages to `$this->validationResult($errors)`. Return null after failed validation to render errors with HTTP 422.

Return `Atom\Page\ActionResult::saved("Product changes saved.", "/products")` after saving. The adapter redirects with HTTP 303. On the next render, use `$this->hasFlash()` and `$this->flashMessage()` to display the message once.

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
