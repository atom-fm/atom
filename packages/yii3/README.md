# Atom for Yii 3

Until Atom Page 1.1 is released, include the local `atom-fm/page` path repository and `^1.1@dev` requirement from the [example manifest](../../apps/yii-catalogue/composer.json) in the consuming project.

This PHP 8.4 adapter combines Atom View, Components, Client and Page with Yii 3 routing, sessions and PSR-7 responses. For local development, use the path repository and `atom-fm/yii3:0.1.x-dev` requirement from the [catalogue manifest](../../apps/yii-catalogue/composer.json).

## Views and assets

Bind `Atom\View\Render\ViewRenderer` to a factory returning `Atom\Yii3\AtomView::renderer()`. Pass a map of component names to classes to include project components alongside the built-ins. See [web DI](../../apps/yii-catalogue/config/web/di/atom-view.php).

Inject `AtomView` to return HTML responses directly. Calling `$view->relativeTo($this)->render("index", $data)` looks for `index.atom.html` beside the owner, then under `@src/Web`. Configure the Yii alias and PSR-17 response and stream factories in the host.

Include `Group::create()->routes(...AtomAssets::routes())` in the Yii router. The five fixed routes provide Tabler and dialog styles plus three deferred scripts. Load `/assets/atom.js`, `/assets/morphdom.js` and `/assets/atom-morphdom.js` in that order. The [layout](../../apps/yii-catalogue/src/Shared/Layout/Catalogue/CatalogueLayout.atom.html) keeps the navigation and body inside one `atom:update-root`.

## Pages

Configure Yii session and CSRF middleware before routing. The host validates CSRF, authorizes access and binds route parameters. Create a fresh Page per request and inject `Atom\Yii3\PageResponder` into the route handler.

```php
return $this->pages->respond($request, new CounterPage($item));
```

The [counter fixture](tests/CounterPage.php) shows the attributes. By default the responder looks for `CounterPage.atom.html` next to the class. Pass a third argument such as `"form"` for a named template. The template receives `$page`, `$csrfToken` and the values from `viewData()`.

GET and HEAD render the page. Include the Yii CSRF field. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](../page/README.md#shared-page-lifecycle). Return a PSR-7 response for a redirect, or return null to render again. Set `$this->status = 422` for validation errors.

The session stores `#[State]` properties by page class and public `#[Uri]` values. Initialize URI properties before calling the responder. Tabs with the same key share state. The responder ignores client-supplied state.

Run `composer install` and `composer test` here for standalone checks.
