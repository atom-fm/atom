# Atom for Yii 1.1

Use Atom templates, components, page actions and MorphDOM in a Yii 1.1 application running PHP 8.4 or later in the PHP 8 series. This adapter targets Composer package `yiisoft/yii` 1.1.33 or newer in the 1.x series.

## Installation

    composer require atom-fm/yii1:^0.1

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

The component map is optional. Built-in Atom components are registered automatically. Add the trait to controllers that render Atom views. It handles Yii's final-extension check for .atom.html and delegates PHP views and layouts to Yii.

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

## Pages

~~~php
final class CounterPage extends Atom\Yii1\Page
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

Call `$this->respond("form")` for a named view. Override viewData() to add variables. Set #[Uri] properties from route arguments before responding. Session state is scoped by class, controller action and URI values.

Only annotated POST actions run. The [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle) handles typed arguments and nested targets such as form.submit(true). Keep authorization and input validation in your application. Return null or void to render again. Return `new Atom\Yii1\Redirect("/products")` to save state before Yii sends a 303 redirect. Calling Yii's terminating redirect inside an action would skip persistence.

Run `composer install` and `composer test` from this directory for standalone checks.

## Template-only components

Set `componentDirectory` to a trusted template directory and `strictComponents` to `true` on `AtomViewRenderer`. Both options are independent and disabled by default. To enable `<Slot />`, map `Slot` to `Atom\View\Component\Slot` in `components`. See the [Atom View 1.3 guide](https://github.com/atom-fm/view/blob/v1.3.0/readme.md#template-only-components).

## Bound forms and action results

Expose a public `$form` extending `Atom\Yii1\Form` on the page. List its writable text properties in `protected function fields(): array`. The adapter binds trimmed strings before the annotated action runs. Missing or non-string values become empty strings. Keep identifiers and dependencies outside the list.

```html
<Form :model="$this->form" submit="form.submit(true)" csrf>
    <TextField name="name" label="Product name" errorRole="alert" />
    <Button type="submit">Save</Button>
</Form>
```

The adapter supplies the CSRF field. Keep host CSRF checks enabled. Pass a Yii form model to `$this->validate($model)`. Return null after failed validation to render errors with HTTP 422.

Return `Atom\Page\ActionResult::saved("Product changes saved.", "/products")` after saving. The adapter redirects with HTTP 303. On the next render, use `$this->hasFlash()` and `$this->flashMessage()` to display the message once.
