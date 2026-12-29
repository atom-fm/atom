# Atom for Laravel

Use Atom Pages, View, Components and Client in a Laravel 12 application running PHP 8.4. The [Field Notes app](https://github.com/atom-fm/atom/blob/master/apps/laravel-client/README.md) shows how to keep a Blade layout while moving one form to Atom.

## Install

```sh
composer require "atom-fm/laravel:^0.1"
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

Laravel resolves `view("archive", $data)` and Blade's `@include("archive")` to `resources/views/archive.atom.html` when present. Atom templates take precedence if a Blade template has the same name. To render Atom components inside Blade, put the block delimiters on their own lines.

```html
@atom
    <Button href="/archive" atom:navigate>{{ $label }}</Button>
@endatom
```

Both forms use the same component registry. Add custom components in `config/atom.php` with `return ["components" => ["ProjectLayout" => ProjectLayout::class]];`. Run `php artisan view:clear` after changing Blade compilation settings.

## Pages

A page implements Laravel's `Responsable` contract. Return a fresh page from a route or controller in the web middleware group so Laravel supplies sessions and CSRF validation.

```php
Route::match(["GET", "POST"], "/counter/{item}", static function (int $item) {
    return new CounterPage($item);
})->whereNumber("item");
```

The [counter model](https://github.com/atom-fm/atom/blob/master/packages/laravel/tests/CounterPage.php) demonstrates `#[Uri]`, `#[State]` and `#[PageAction]`. The default template is `CounterPage.atom.html` beside the class. Set `public const string TEMPLATE = "notes";` for a named Laravel view. Override `viewData()` to add variables alongside `$page` and `$csrfToken`.

```html
<Form method="post" submit="increment">
    <input type="hidden" name="_token" :value="$csrfToken" />
    <Button type="submit">Count {{ $page->count }}</Button>
</Form>
```

The session stores declared state by page class and public URI bindings. Initialize these bindings from Laravel route values. Tabs using the same key share state. Posted state is ignored.

POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle). Return a redirect or other HTTP response to finish an action. Return null to render again, optionally setting `$this->status = 422` for validation errors. Keep authorization in Laravel.

Run `composer install` and `composer test` in this directory for standalone checks.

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
