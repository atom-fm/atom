# Atom for Symfony

This Symfony 7.4 bundle provides Atom View, Components, Client and Pages for PHP 8.4. The [catalogue](https://github.com/atom-fm/atom/blob/master/apps/symfony-catalogue/README.md) demonstrates form validation and Doctrine persistence.

## Base classes

Use `Atom\Symfony\Page` for pages discovered through `#[PageRoute]` and
`Atom\Symfony\Form` for form models. For a page you register and invoke
through a controller or manual route, extend `Atom\Symfony\ControllerPage`.

## Install

```sh
composer require "atom-fm/symfony:^0.5"
```

## Setup

Enable `Atom\Symfony\AtomBundle::class => ["all" => true]` in `config/bundles.php`. Enable Symfony sessions and CSRF protection for Pages. The bundle registers `Atom\Symfony\AtomView` and a `kernel.view` listener for controllers that return `Atom\Symfony\ControllerPage` objects.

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

Load the deferred scripts `/assets/atom.js`, `/assets/morphdom.js` and `/assets/atom-morphdom.js` in that order. The [catalogue layout](https://github.com/atom-fm/atom/blob/master/apps/symfony-catalogue/src/View/CatalogueLayout.atom.html) also uses the Tabler and dialog styles and places navigation inside `atom:update-root`.

## Discovered pages

Add the directories containing your page classes to `config/packages/atom.yaml`.

```yaml
atom:
    page_directories:
        - '%kernel.project_dir%/src/Page'
```

Import the route collection in `config/routes.yaml`.

```yaml
atom_pages:
    resource: Atom\Symfony\PageRoutes
    type: service
```

For example, create `src/Page/ArticlesPage.php`.

```php
<?php

namespace App\Page;

use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\Uri;
use Atom\Symfony\Page;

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

Put the following in `ArticlesPage.atom.html` in the configured template directory or beside the class. Override `template()` for a custom filename or an absolute file path.

```html
<main atom:update-root>
    <p>Page {{ $page->page }}</p>
    <Form csrf submit="next"><Button type="submit">Next</Button></Form>
</main>
```

Symfony discovers pages during container compilation. Each render uses a fresh, autowired page. Keep the classes in an autoloadable namespace and configure constructor dependencies as Symfony services. Run `php bin/console debug:router` to inspect routes. Rebuild the production cache when routes change.

`#[FromRoute]` reads path parameters and `#[FromQuery]` reads query parameters. `#[Uri]` supports two-way binding to a matching placeholder or a query field. The adapter restores state and binds typed values before `init()`. Use `$this->url(["page" => 2])` to generate a link without changing state.

A successful action changing URI values returns fresh HTML with `X-Atom-Uri` to Atom Client. An ordinary form POST receives a 303 redirect. Default values are omitted. Validation failures preserve the submitted form. Existing Symfony access controls still apply. Use `actions: false` to make a route read-only.

## Returning a page from a controller

Create a new page per request. Exclude page models with runtime constructor arguments from Symfony service discovery, as in [services.yaml](https://github.com/atom-fm/atom/blob/master/apps/symfony-catalogue/config/services.yaml).

```php
#[Route("/counter/{item}", methods: ["GET", "POST"])]
public function counter(int $item): CounterPage
{
    return new CounterPage($item);
}
```

See [CounterPage.php](https://github.com/atom-fm/atom/blob/master/packages/symfony/tests/CounterPage.php) for the page model. By default its template is `CounterPage.atom.html` beside the class. For a named view, set `public const string TEMPLATE = "index";`. The template receives `$page`, `$csrfToken` and additional variables from `viewData()`.

```html
<div atom:update-root>
    <Form method="post" submit="increment" csrf>
        <Button type="submit">Count {{ $page->count }}</Button>
    </Form>
</div>
```

The listener restores submitted `#[State]` properties. Page class and public `#[Uri]` values scope both state and CSRF tokens. Initialize URI values from Symfony route arguments.

Include a valid Symfony CSRF token. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](https://github.com/atom-fm/page#shared-page-lifecycle). Return a Symfony response for a redirect or return null to render again. Keep authorization in Symfony and perform writes inside the annotated action after token validation.

Run `composer install` and `composer test` here to test the bundle independently.

## Template-only components

Set `atom.component_directory` to a trusted template directory and `atom.strict_components` to `true` in the bundle configuration. Both options are independent and disabled by default. Atom View 1.4 recognizes `<Slot />` automatically. With View 1.3, map `Slot` to `Atom\View\Component\Slot` in `components`. See the [Atom View 1.4 guide](https://github.com/atom-fm/view/blob/v1.4.0/readme.md#template-only-components).

## Bound forms

Mark a public property with `#[FormModel]` and initialize it in the constructor or `init()`.

```php
use Atom\Page\FormModel;

// Inside the page class
#[FormModel]
public readonly ProductForm $form;
```

Extend `Atom\Symfony\Form` and list writable string properties in `protected function fields(): array`. Keep identifiers and services outside the list. Values are trimmed. Missing or non-string values become empty strings.

A nested action like `form.submit(true)` binds only its target. A page action binds all marked models using the same POST fields. Choose distinct field names when sharing a submission. Without an attribute, page actions still bind the public `$form` property.

```html
<Form :model="$this->form" submit="form.submit(true)" csrf>
    <TextField name="name" label="Product name" errorRole="alert" />
    <Button type="submit">Save</Button>
</Form>
```

In `#[PageAction] public function submit(bool $commit)`, validate before saving. Install symfony/validator and pass its validator to $this->validate($validator). Return null on failure to render field errors with HTTP 422. The form emits the host CSRF field automatically. Keep host validation enabled.

## Successful actions

Return `Atom\Page\ActionResult::saved("Product changes saved.", "/products")` from the page or its nested form action. The adapter sends a 303 redirect and exposes the message once on the next rendered page. Omit the location to return to the submitted URI. Native responses still work.

```html
@if($this->hasFlash())
    <Alert variant="success" role="status">{{ $this->flashMessage() }}</Alert>
@endif
```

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
