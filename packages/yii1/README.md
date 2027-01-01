# Atom for Yii 1.1

Use Atom templates, components, page actions and MorphDOM in a Yii 1.1 application running PHP 8.4 or later in the PHP 8 series. This adapter targets Composer package `yiisoft/yii` 1.1.33 or newer in the 1.x series.

## Base classes

Use `Atom\Yii1\Page` for pages discovered through `#[PageRoute]` and
`Atom\Yii1\Form` for form models. For a page you register and invoke
through a controller or manual route, extend `Atom\Yii1\ControllerPage`.

## Installation

    composer require atom-fm/yii1:^0.4.1

## Local setup

The [catalogue](https://github.com/atom-fm/atom/blob/master/apps/yii1-catalogue/README.md) uses a Composer path repository for the adapter. See its [manifest](https://github.com/atom-fm/atom/blob/master/apps/yii1-catalogue/composer.json). Load Composer's autoloader and Yii's `framework/yii.php` before creating the application.

Register the renderer in the Yii application configuration. Keep a private, stable cookie validation key in the host environment.

~~~php
"components" => [
    "viewRenderer" => [
        "class" => Atom\Yii1\AtomViewRenderer::class,
        "components" => ["CatalogueLayout" => Catalogue\CatalogueLayout::class],
    ],
    "request" => [
        "enableCsrfValidation" => true,
        "csrfTokenName" => "_csrf",
        "enableCookieValidation" => true,
    ],
    "securityManager" => ["validationKey" => getenv("CATALOGUE_COOKIE_KEY")],
],
~~~

The component map is optional. Built-in Atom components are registered automatically.

## Discover pages

Version 0.4 uses Atom Page 1.4. Discover trusted page directories before creating the Yii application. Merge the controller map and rules into the configuration above, placing page rules before catch-all patterns.

~~~php
$pages = Atom\Yii1\PageRoutes::discover(__DIR__ . "/src/Pages");
$config["controllerMap"] = $pages->controllerMap() + ($config["controllerMap"] ?? []);
$config["components"]["urlManager"] = [
    "urlFormat" => "path",
    "showScriptName" => false,
    "useStrictParsing" => true,
    "rules" => $pages->rules(),
];
Yii::createWebApplication($config)->run();
~~~

The adapter uses the controller ID `atom`. Page classes can declare multiple routes and need no application controller or action map.

~~~php
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\Uri;
use Atom\Yii1\Page;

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
~~~

Put `ProductsPage.atom.html` beside the class or pass a template directory to `controllerMap()`. Override `template()` to select another file. Yii still renders the layout and registers client scripts.

The adapter restores the submitted snapshot and binds typed inputs before calling `init()`. Use `#[FromRoute]` for path parameters and `#[FromQuery]` for query inputs. Use `#[Uri]` to synchronize a property in both directions. Generate a link with `$page->url(["page" => 2])`. A form action that changes the URL returns updated HTML with `X-Atom-Uri` to Atom Client or a 303 redirect to an ordinary browser submission.

## Existing controllers

Add the trait to controllers that render Atom views. It handles Yii's final-extension check for .atom.html and delegates PHP views and layouts to Yii.

~~~php
final class CounterController extends CController
{
    use Atom\Yii1\AtomViews;

    public function actions(): array
    {
        return ["show" => CounterPage::class];
    }
}
~~~

Use the fully qualified class name in the action map when using Composer PSR-4. In your PHP layout call `Atom\Yii1\AtomClient::register()` before emitting the document. Yii publishes the scripts through CAssetManager and CClientScript adds Atom Client, MorphDOM and the adapter in that order. Keep the asset directory writable and use one atom:update-root per document.

## Manual action pages

~~~php
final class CounterPage extends Atom\Yii1\ControllerPage
{
    #[Atom\Page\State]
    public int $count = 0;

    public function run(): void
    {
        $this->respond();
    }

    #[Atom\Page\PageAction]
    public function add(int $amount): void
    {
        $this->count += $amount;
    }
}
~~~

Place CounterPage.atom.html beside the class. Use the configured CSRF field name.

~~~html
<main atom:update-root>
    <Form method="post" submit="add(2)">
        <input type="hidden" name="_csrf" :value="$csrfToken">
        <Button type="submit">Count {{ $page->count }}</Button>
    </Form>
</main>
~~~

Call `$this->respond("form")` for a named view. Override viewData() to add variables. Set #[Uri] properties from route arguments before responding. Page state is scoped by class, controller action and URI values.

Only annotated POST actions run. The [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle) handles typed arguments and nested targets such as form.submit(true). Keep authorization and input validation in your application. Return null or void to render again. Return `new Atom\Yii1\Redirect("/products")` to save state before Yii sends a 303 redirect. Calling Yii's terminating redirect inside an action would skip persistence.

Run `composer install` and `composer test` from this directory for standalone checks.

## Template-only components

Set `componentDirectory` to a trusted template directory and `strictComponents` to `true` on `AtomViewRenderer`. Both options are independent and disabled by default. Atom View 1.4 recognizes `<Slot />` automatically. With View 1.3, map `Slot` to `Atom\View\Component\Slot` in `components`. See the [Atom View 1.4 guide](https://github.com/atom-fm/view/blob/v1.4.0/readme.md#template-only-components).

## Bound forms and action results

Mark a public property with `#[FormModel]` and initialize it in the constructor or `init()`.

```php
use Atom\Page\FormModel;

// Inside the page class
#[FormModel]
public readonly ProductForm $form;
```

Extend `Atom\Yii1\Form` and list writable string properties in `protected function fields(): array`. Keep identifiers and services outside the list. Values are trimmed. Missing or non-string values become empty strings.

A nested action like `form.submit(true)` binds only its target. A page action binds all marked models using the same POST fields. Choose distinct field names when sharing a submission. Without an attribute, page actions still bind the public `$form` property.

```html
<Form :model="$this->form" submit="form.submit(true)" csrf>
    <TextField name="name" label="Product name" errorRole="alert" />
    <Button type="submit">Save</Button>
</Form>
```

The adapter supplies the CSRF field. Keep host CSRF checks enabled. Pass a Yii form model to `$this->validate($model)`. Return null after failed validation to render errors with HTTP 422.

Return `Atom\Page\ActionResult::saved("Product changes saved.", "/products")` after saving. The adapter redirects with HTTP 303. On the next render, use `$this->hasFlash()` and `$this->flashMessage()` to display the message once.

## Constructor injection

Pass a callable to `controllerMap()` to build discovered pages with your container.
The factory receives a page class name and must return a fresh instance, including
when a URI change renders a second page in the same request. Without a factory,
the adapter uses `Yii::createComponent()`.

With the optional `atom-fm/di` package, register services once per application.

```php
$bindings = Atom\Di\Bindings::create();
$bindings->type(Products::class)->singleton();
$injector = Atom\Di\Injector::create($bindings);
$config["controllerMap"] = $pages->controllerMap(pageFactory: $injector->get(...));
```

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
