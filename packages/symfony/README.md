# Atom for Symfony

Until Atom Page 1.1 is released, include the local `atom-fm/page` path repository and `^1.1@dev` requirement from the [example manifest](../../apps/symfony-catalogue/composer.json) in the consuming project.

This Symfony 7.4 bundle provides Atom View, Components, Client and Pages for PHP 8.4. The [catalogue](../../apps/symfony-catalogue/README.md) uses the local Composer path repository for `atom-fm/symfony:0.1.x-dev`.

## Setup

Enable `Atom\Symfony\AtomBundle::class => ["all" => true]` in `config/bundles.php`. Enable Symfony sessions and CSRF protection for Pages. The bundle registers `Atom\Symfony\AtomView` and a `kernel.view` listener for controllers that return `Atom\Symfony\Page` objects.

Named templates default to the project's templates directory. To register a custom layout and change the directory, add `config/packages/atom.yaml`:

```yaml
atom:
    directory: '%kernel.project_dir%/src/View'
    components:
        CatalogueLayout: App\View\CatalogueLayout
```

Inject `AtomView` and call `$view->render("index", $data)` to return an HTML response directly.

For the bundled assets, add this import in `config/routes.yaml`:

```yaml
atom_assets:
    resource: '@AtomBundle/src/AtomAssetsController.php'
    type: attribute
```

Load the deferred scripts `/assets/atom.js`, `/assets/morphdom.js` and `/assets/atom-morphdom.js` in that order. The [catalogue layout](../../apps/symfony-catalogue/src/View/CatalogueLayout.atom.html) also uses the Tabler and dialog styles and places navigation inside `atom:update-root`.

## Returning a page

Create a new page per request. Exclude page models with runtime constructor arguments from Symfony service discovery, as in [services.yaml](../../apps/symfony-catalogue/config/services.yaml).

```php
#[Route("/counter/{item}", methods: ["GET", "POST"])]
public function counter(int $item): CounterPage
{
    return new CounterPage($item);
}
```

See [CounterPage.php](tests/CounterPage.php) for the page model. By default its template is `CounterPage.atom.html` beside the class. For a named view, set `public const string TEMPLATE = "index";`. The template receives `$page`, `$csrfToken` and additional variables from `viewData()`.

```html
<div atom:update-root>
    <Form method="post" submit="increment">
        <input type="hidden" name="_csrf" :value="$csrfToken">
        <Button type="submit">Count {{ $page->count }}</Button>
    </Form>
</div>
```

The listener restores session-backed `#[State]` properties. Page class and public `#[Uri]` values scope both state and CSRF tokens. Initialize URI values from Symfony route arguments. Tabs with the same key share state.

Include a valid Symfony CSRF token. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](../page/README.md#shared-page-lifecycle). Return a Symfony response for a redirect or return null to render again. For validation errors, set `$this->status = 422`. Keep authorization in Symfony and perform writes inside the annotated action after token validation.

Run `composer install` and `composer test` here to test the bundle independently.
