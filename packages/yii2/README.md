# Atom for Yii 2

Until Atom Page 1.1 is released, include the local `atom-fm/page` path repository and `^1.1@dev` requirement from the [example manifest](../../apps/yii2-catalogue/composer.json) in the consuming project.

Use Yii controllers and layouts with Atom View and the bundled Atom Components. Requires PHP 8.4 or later within PHP 8.x and Yii 2.0.50 or later within Yii 2.

For local development, add a Composer path repository for this directory with the version override shown in [the example](../../apps/yii2-catalogue/composer.json). Require `atom-fm/yii2:0.1.x-dev` and retain your Yii application’s asset repository configuration.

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

Use the standard Yii page and body hooks and ensure the asset manager can write to `@webroot/assets`. Yii publishes Atom Client, MorphDOM and the MorphDOM adapter in that order as deferred scripts. Remove any manual script tags for those files. Keep an `atom:update-root` element in the rendered body and use `atom:navigate` on links. See the [catalogue layout](../../apps/yii2-catalogue/views/layouts/main.php).

## Pages

Register a page class in a Yii web controller's `actions()` map, for example `["counter" => CounterPage::class]`. Map GET and POST to that action in the Yii URL manager. Yii binds route parameters to `run()` and applies controller filters and CSRF validation.

```php
<?php

declare(strict_types=1);

use Atom\Page\PageAction;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Yii2\Page;
use yii\web\Response;

final class CounterPage extends Page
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

Place `CounterPage.atom.html` beside the PHP class. With Yii's default CSRF field name, use

```html
<div atom:update-root>
    <Form method="post" submit="increment">
        <input type="hidden" name="_csrf" :value="$csrfToken">
        <Button type="submit">Count {{ $page->count }}</Button>
    </Form>
</div>
```

- Call `respond("form")` to use a named Yii view instead. Override `viewData(): array` to add template variables. The adapter supplies `$page` and `$csrfToken`.
- Assign public `#[Uri]` properties from Yii route arguments before calling `respond()`. The page class, Yii action ID and URI bindings identify the session entry. Tabs on the same entry share state. Only `#[State]` properties persist. Posted state is ignored.
- GET and HEAD render the page. POST accepts `_action` expressions such as `save`, `add(2)` and `form.submit(true)`. Only public `#[PageAction]` methods on the page or initialized public child objects can run. Invalid targets, argument counts and types return HTTP 400. See the [shared lifecycle](../page/README.md#shared-page-lifecycle). Read and validate inputs through Yii. Return a Yii response for a redirect, or return nothing to render again.
- Keep access checks in Yii. The adapter uses Yii routes and does not scan for framework page routes.

See [ProductFormPage](../../apps/yii2-catalogue/src/ProductFormPage.php) for validation and redirects.
