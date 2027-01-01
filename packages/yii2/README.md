# Atom for Yii 2

Use Yii controllers and layouts with Atom View and the bundled Atom Components. Requires PHP 8.4 or later within PHP 8.x and Yii 2.0.50 or later within Yii 2.

## Base classes

Use `Atom\Yii2\Page` for pages discovered through `#[PageRoute]` and
`Atom\Yii2\Form` for form models. For a page you register and invoke
through a controller or manual route, extend `Atom\Yii2\ControllerPage`.

## Install

```sh
composer require "atom-fm/yii2:^0.4.1"
```

Keep the asset repository configured in your Yii application. For a standalone checkout, Composer uses Asset Packagist for Yii Bower dependencies.

## Configure the view renderer

Configure the application’s `components.view` entry as follows.

```php
"view" => [
    "defaultExtension" => "atom.html",
    "renderers" => [
        "html" => [
            "class" => \Atom\Yii2\AtomViewRenderer::class,
            "components" => ["ProjectLayout" => ProjectLayout::class],
        ],
    ],
],
```

Omit `components` if you only use the bundled components. Each renderer registers the supplied classes alongside the built-ins and seals its registry. Duplicate names are rejected.

Call `$this->render("index", ["label" => "Save"])` from a Yii controller. In `index.atom.html`, use `<Button>{{ $label }}</Button>`. Disable the Yii layout for templates that already render a full document.

Yii dispatches on the last extension. This configuration reserves `html` for Atom and rejects ordinary `.html` files. To keep PHP as the default, omit `defaultExtension` and call `render("index.atom.html", ...)` explicitly. The host application manages component styles.

Run `composer install` and `composer test` in this directory to check rendering, escaping and PHP fallback.

## Atom Client

Register the bundle in a Yii PHP layout before calling `$this->head()`.

```php
\Atom\Yii2\AtomClientAsset::register($this);
```

Use the standard Yii page and body hooks and ensure the asset manager can write to `@webroot/assets`. Yii publishes Atom Client, MorphDOM and the MorphDOM adapter in that order as deferred scripts. Remove any manual script tags for those files. Keep an `atom:update-root` element in the rendered body and use `atom:navigate` on links. See the [catalogue layout](https://github.com/atom-fm/atom/blob/master/apps/yii2-catalogue/views/layouts/main.php).

## Discovered pages

Register `PageBootstrap` once in the web application configuration alongside the view renderer.

```php
"bootstrap" => [
    ["class" => \Atom\Yii2\PageBootstrap::class, "directory" => "@app/Pages"],
],
"components" => [
    "urlManager" => [
        "enablePrettyUrl" => true,
        "enableStrictParsing" => true,
        "showScriptName" => false,
    ],
    // Configure the view renderer here too.
],
```

Create `Pages/Article.php` and put `<h1>Article {{ $page->id }}</h1>` in `Pages/Article.atom.html`.

```php
<?php

namespace app\Pages;

use Atom\Page\PageRoute;
use Atom\Page\FromRoute;
use Atom\Yii2\Page;

#[PageRoute("/articles/{id}", name: "article", title: "Article")]
final class Article extends Page
{
    #[FromRoute]
    public int $id;
}
```

Yii builds the page through its container. The adapter restores state, assigns request values, calls `init()`, then binds forms and dispatches actions. For a readonly nested state object, initialize it in the constructor or use `$this->draft ??= new Draft();` in `init()` to preserve a restored instance.

Use public writable `int` or `string` properties with these attributes from `Atom\Page`.

- `#[FromRoute("id")]` reads only the path. Use a nullable default for a page with both create and edit routes.
- `#[FromQuery("q")]` reads only the query. Invalid input returns HTTP 400.
- `#[Uri]` reads the path when a matching placeholder exists and otherwise reads the query.

The route and bound values scope the snapshot. Integer path IDs use canonical unsigned decimal notation. Invalid paths return HTTP 404. Generate a named URL with `Url::to(["/atom-page/article", "id" => 42])`.

The adapter registers GET and HEAD, plus POST for pages with direct or nested POST actions. Use `actions: false` on a read-only route. Existing Yii rules take precedence. Strict parsing prevents access through alternate controller URLs. The internal Yii controller performs CSRF checks. Configure Yii filters through the bootstrap's `behaviors` array. Atom middleware is unsupported here and causes a configuration error.

For shared templates, set `templateDirectory` on the bootstrap, for example `@app/Templates`. An explicit `public function template(): ?string` can return an absolute file or a filename relative to that directory (otherwise relative to the page). Without an override, the locator looks for `Article.atom.html` in the configured directory and then beside the PHP file. Named Yii views still work through `viewPath` and `view()`. Use a different `controllerId` for each additional discovery directory.

### Synchronizing the browser URL

On a discovered page, change a `#[Uri]` property from an action to update the URL.

```php
#[Uri]
public int $page = 1;

#[PageAction]
public function next(): void
{
    ++$this->page;
}
```

Import `Uri` and `PageAction` from `Atom\Page`. Use `$this->url(["page" => 2])` to generate a link without changing the current page. Use `#[Uri("q")]` to give a property a shorter URL name.

The adapter binds the new parameters to a fresh page and restores the action snapshot before `init()`. Atom Client receives the HTML with `X-Atom-Uri` and updates browser history. An ordinary form submission receives a 303 redirect. Explicit responses and failed validation keep their normal behavior. Use `#[FromRoute]` and `#[FromQuery]` for one-way inputs.

## Controller-based pages

Register a page class in a Yii web controller's `actions()` map, for example `["counter" => CounterPage::class]`. Map GET and POST to that action in the Yii URL manager. Yii binds route parameters to `run()` and applies controller filters and CSRF validation.

```php
<?php

declare(strict_types=1);

use Atom\Page\PageAction;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Yii2\ControllerPage;
use yii\web\Response;

final class CounterPage extends ControllerPage
{
    #[Uri]
    public int $item;

    #[State]
    public int $count = 0;

    public function run(int $item): string|Response
    {
        $this->item = $item;
        return $this->respond();
    }

    #[PageAction]
    public function increment(): void
    {
        ++$this->count;
    }
}
```

Place `CounterPage.atom.html` beside the PHP class. Use

```html
<div atom:update-root>
    <Form method="post" submit="increment" csrf>
        <Button type="submit">Count {{ $page->count }}</Button>
    </Form>
</div>
```

- Call `respond("form")` to use a named Yii view instead. Override `viewData(): array` to add template variables. The adapter supplies `$page` and `$csrfToken`.
- Assign public `#[Uri]` properties from Yii route arguments before calling `respond()`. The page class, Yii action ID and URI bindings scope the snapshot. Only `#[State]` properties persist.
- GET and HEAD render the page. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle). Read and validate inputs through Yii. Return a Yii response for a redirect, or return nothing to render again.
- Keep access checks in Yii. The adapter uses Yii routes and does not scan for framework page routes.

See [ProductFormPage](https://github.com/atom-fm/atom/blob/master/apps/yii2-catalogue/src/ProductFormPage.php) for validation and redirects.

## Template-only components

Set `componentDirectory` to a trusted template directory and `strictComponents` to `true` on `AtomViewRenderer`. Both options are independent and disabled by default. Atom View 1.4 recognizes `<Slot />` automatically. With View 1.3, map `Slot` to `Atom\View\Component\Slot` in `components`. See the [Atom View 1.4 guide](https://github.com/atom-fm/view/blob/v1.4.0/readme.md#template-only-components).

## Bound forms

Mark a public property with `#[FormModel]` and initialize it in the constructor or `init()`.

```php
use Atom\Page\FormModel;

// Inside the page class
#[FormModel]
public readonly ProductForm $form;
```

Extend `Atom\Yii2\Form` and list writable string properties in `protected function fields(): array`. Keep identifiers and services outside the list. Values are trimmed. Missing or non-string values become empty strings.

A nested action like `form.submit(true)` binds only its target. A page action binds all marked models using the same POST fields. Choose distinct field names when sharing a submission. Without an attribute, page actions still bind the public `$form` property.

```html
<Form :model="$this->form" submit="form.submit(true)" csrf>
    <TextField name="name" label="Product name" errorRole="alert" />
    <Button type="submit">Save</Button>
</Form>
```

In `#[PageAction] public function submit(bool $commit)`, validate before saving. Pass Yii rules to $this->validate($rules). Yii validates the selected values using DynamicModel. Return null on failure to render field errors with HTTP 422. The form emits the host CSRF field automatically. Keep host validation enabled.

## Successful actions

Return `Atom\Page\ActionResult::saved("Product changes saved.", "/products")` from the page or its nested form action. The adapter sends a 303 redirect and exposes the message once on the next rendered page. Omit the location to return to the submitted URI. Native responses still work.

```html
@if($this->hasFlash())
    <Alert variant="success" role="status">{{ $this->flashMessage() }}</Alert>
@endif
```

## Constructor injection

Yii uses `Yii::createObject()` for initial requests and URI updates. Declare
dependencies on the page constructor, for example
`public function __construct(protected readonly Products $store) {}`.
Register shared services in the application configuration with
`"container" => ["singletons" => [Products::class => Products::class]]`.
Keep pages transient so each render receives a fresh page instance.

## Cache discovered pages

Set the process environment variable `ATOM_PAGE_CACHE_DIR` to a private, writable directory outside the web root. Use a new directory per deployment. The first request writes the compiled route metadata. Subsequent requests skip discovery and compilation. Leave the variable unset in development.

After changing routes, page classes, action signatures, bindings or dependencies, switch to a fresh cache directory or remove the generated `atom-pages-*.json` files before serving traffic. Register dependencies with the application autoloader because only the matched page file is loaded on a cache hit.

## Page titles and missing records

Set a default on a discovered page with `#[PageRoute("/products", title: "Products")]`.
A string `$title` property set during initialization takes precedence. Use
`{{ $this->pageTitle() }}` in the page template to read the result. The method
returns `null` when neither title is set.
The adapter also sets the native Yii layout title before rendering.

Call `$this->notFound("Product not found.")` from `init()` or a page action to
stop processing and return HTTP 404. The message is optional.

## View state

Signed browser snapshots are the default. Atom Client returns the current token on
each action. Tabs have independent snapshots and a fresh GET resets page state.
See [shared view state settings](https://github.com/atom-fm/page#view-state)
for encryption, session storage, signing keys and history limits.
