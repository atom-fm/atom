# Atom for Yii 3

This PHP 8.4 adapter combines Atom View, Components, Client and Page with Yii 3 routing, sessions and PSR-7 responses.

## Install

```sh
composer require "atom-fm/yii3:^0.1"
```

Yii needs a PSR-17 HTTP factory and a router implementation. Keep the providers already configured by your application. For a new project without either provider, install them in the same command.

```sh
composer require "atom-fm/yii3:^0.1" "httpsoft/http-message:^1.1" "yiisoft/router-fastroute:^4.0"
```

## Views and assets

Bind `Atom\View\Render\ViewRenderer` to a factory returning `Atom\Yii3\AtomView::renderer()`. Pass a map of component names to classes to include project components alongside the built-ins. See [web DI](https://github.com/atom-fm/atom/blob/master/apps/yii-catalogue/config/web/di/atom-view.php).

Inject `AtomView` to return HTML responses directly. Calling `$view->relativeTo($this)->render("index", $data)` looks for `index.atom.html` beside the owner, then under `@src/Web`. Configure the Yii alias and PSR-17 response and stream factories in the host.

Include `Group::create()->routes(...AtomAssets::routes())` in the Yii router. The five fixed routes provide Tabler and dialog styles plus three deferred scripts. Load `/assets/atom.js`, `/assets/morphdom.js` and `/assets/atom-morphdom.js` in that order. The [layout](https://github.com/atom-fm/atom/blob/master/apps/yii-catalogue/src/Shared/Layout/Catalogue/CatalogueLayout.atom.html) keeps the navigation and body inside one `atom:update-root`.

## Pages

Configure Yii session and CSRF middleware before routing. The host validates CSRF, authorizes access and binds route parameters. Create a fresh Page per request and inject `Atom\Yii3\PageResponder` into the route handler.

```php
return $this->pages->respond($request, new CounterPage($item));
```

The [counter fixture](https://github.com/atom-fm/atom/blob/master/packages/yii3/tests/CounterPage.php) shows the attributes. By default the responder looks for `CounterPage.atom.html` next to the class. Pass a third argument such as `"form"` for a named template. The template receives `$page`, `$csrfToken` and the values from `viewData()`.

GET and HEAD render the page. Include the Yii CSRF field. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle). Return a PSR-7 response for a redirect, or return null to render again.

The session stores `#[State]` properties by page class and public `#[Uri]` values. Initialize URI properties before calling the responder. Tabs with the same key share state. The responder ignores client-supplied state.

Run `composer install` and `composer test` here for standalone checks.

## Template-only components

Pass `componentDirectory` and `strictComponents: true` as named arguments to `AtomView::renderer()`. Both options are independent and disabled by default. To enable `<Slot />`, map `Slot` to `Atom\View\Component\Slot` in `components`. See the [Atom View 1.3 guide](https://github.com/atom-fm/view/blob/v1.3.0/readme.md#template-only-components).

## Bound forms

Expose a public `$form` on the page extending `Atom\Yii3\Form`. Return the writable string property names from `protected function fields(): array`. On POST, Pages trims these fields before calling the targeted form action. Missing or non-string values become empty strings. Page-level actions bind the default `$form`. Keep identifiers and services outside the field list.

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
