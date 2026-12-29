# Atom for Laravel

Until Atom Page 1.1 is released, include the local `atom-fm/page` path repository and `^1.1@dev` requirement from the [example manifest](../../apps/laravel-client/composer.json) in the consuming project.

Use Atom Pages, View, Components and Client in a Laravel 12 application running PHP 8.4. The [Field Notes app](../../apps/laravel-client/README.md) shows how to keep a Blade layout while moving one form to Atom.

## Install and register

For local development, add a Composer path repository for this directory with the version override in the [example manifest](../../apps/laravel-client/composer.json). Require `atom-fm/laravel:0.1.x-dev`. Laravel discovers `Atom\Laravel\AtomServiceProvider` through Composer. If discovery is disabled, register the provider in `bootstrap/providers.php`.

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

The [counter model](tests/CounterPage.php) demonstrates `#[Uri]`, `#[State]` and `#[PageAction]`. The default template is `CounterPage.atom.html` beside the class. Set `public const string TEMPLATE = "notes";` for a named Laravel view. Override `viewData()` to add variables alongside `$page` and `$csrfToken`.

```html
<Form method="post" submit="increment">
    <input type="hidden" name="_token" :value="$csrfToken" />
    <Button type="submit">Count {{ $page->count }}</Button>
</Form>
```

The session stores declared state by page class and public URI bindings. Initialize these bindings from Laravel route values. Tabs using the same key share state. Posted state is ignored.

POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](../page/README.md#shared-page-lifecycle). Return a redirect or other HTTP response to finish an action. Return null to render again, optionally setting `$this->status = 422` for validation errors. Keep authorization in Laravel.

Run `composer install` and `composer test` in this directory for standalone checks.
