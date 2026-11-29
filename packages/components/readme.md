# Atom Components

Server-rendered PHP components for Atom View. Slim and Laravel can render them inside their own layouts. The only required Composer package is `atom-fm/view`. When `atom-fm/profiler` is installed, `FormView` records a `view.parse` span while parsing a form template.

Install the package in your application.

```bash
composer require atom-fm/components
```

For a new application, use [Atom Pages](../../docs/PagesAndViews.md) and follow the [Atom Framework integration](#atom-framework-integration) below to register components.

## Migrate a form in an existing Slim or Laravel app

For a group of components, write Atom markup in the host view. The Laravel example registers an `@atom` block in its [bootstrap](../../apps/laravel-client/bootstrap/app.php). Place the delimiters on their own lines. Inside, Atom owns the markup and can read the Blade view variables.

```blade
@atom
    <Form method="post" action="/" submit="save">
        <input type="hidden" name="_token" :value="csrf_token()" />
        <TextAreaField name="note" label="Note" :value="$note ?? ''" />
        <Button type="submit" variant="primary">Save note</Button>
    </Form>
@endatom
```

In a Slim PHP view, use a nowdoc for the block and pass dynamic values separately:

```php
<?= \Atom\Components\Components::renderer()->renderString(<<<'ATOM'
    <Button type="submit" variant="primary">{{ $label }}</Button>
    ATOM, ["label" => "Save note"]) ?>
```

The template source should be developer-authored. Supply request data as variables so its contents remain data when Atom parses the block.

Call `ViewRenderer::renderComponent()` with the component class and its properties to embed a control in an existing view. For example, in Blade:

```blade
@inject('components', 'Atom\View\Render\ViewRenderer')
{!! $components->renderComponent(\Atom\Components\Button::class, ["type" => "submit", "text" => "Save"]) !!}
```

In a PHP view:

```php
<?php $components = new \Atom\View\Render\ViewRenderer(); ?>
<?= $components->renderComponent(\Atom\Components\Button::class, ["type" => "submit", "text" => "Save"]) ?>
```

The return value is rendered HTML. Pass user-entered text as component properties so the component can escape it. See the [Slim PHP view](../../apps/slim-client/page.php) and [Laravel Blade view](../../apps/laravel-client/resources/views/notes.blade.php) for forms with host-managed CSRF and validation. Add `atom-fm/client` for enhanced navigation and form submission.

For a dedicated Atom template, import the component definitions into a registry:

```php
use Atom\Components\Components;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;

$registry = (new ComponentRegistry())->import(Components::definitions())->seal();
$renderer = new ViewRenderer(components: $registry);
$html = $renderer->renderFile($templatePath, $variables);
```

## Atom Framework integration

Page actions, framework-managed CSRF, and `FormView` for Atom page forms use the optional framework integration. In an Atom application, add the module to its registry.

```php
use Atom\Components\Components;
use Atom\Integration\View\ComponentModule;

$modules->add(new ComponentModule(
    Components::definitions(),
    Components::resourceDirectory(),
    Components::DEFAULT_RESOURCE_PATH
));
```

Load the supplied stylesheet in the layout. Load the component scripts after the framework's browser runtime for password reveal and the Lookup and DatePicker controls.

```html
<ComponentsStyles />
<ClientScripts morphdom />
<ComponentsScripts />
```

Register the framework's Client module to use `ClientScripts`. The component and client resources are served under their respective module paths.

## Develop in the monorepo

Run `composer setup` from the repository root to install the package and showcase. Run `composer components:check` for component PHP tests and static analysis.

Start the [showcase](https://github.com/atom-fm/atom/tree/master/apps/showcase) from its directory.

```bash
php -S 127.0.0.1:8022 -t public
```

See the [browser controls guide](https://github.com/atom-fm/atom/blob/master/docs/client-components.md) for the demo and browser tests.
