# Atom View

Atom View parses `.atom.html` templates and renders PHP components. The package requires PHP 8.4 and is available locally in the Atom monorepo.

## Installation

```sh
composer require atom-fm/view
```

## Render templates

```php
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ViewRenderer;

$template = (new ViewParser())->parse('<h1>Hello {{ $name }}</h1>');
echo (new ViewRenderer())->render($template, ["name" => "Atom"]);
```

For inline templates, `renderString()` parses and renders in one call:

```php
echo (new ViewRenderer())->renderString('<h1>Hello {{ $name }}</h1>', ["name" => "Atom"]);
```

Pass only trusted template source and supply external input through render variables.

Use `renderFile()` to render from a path. If you render the same template
with different variables, keep the parsed template and pass it to `render()`
for each set of values.

### Observe rendering

Use `Templates::withObserver($observer, $callback)` to collect diagnostics during a
synchronous render. Implement `Atom\View\ViewObserverInterface` to receive template
cache lookups, completed file-backed template renders and completed component renders.
Times are in milliseconds and include child renders. A direct `renderFile()` call
does not consult the template cache. The previous observer is restored even if the
callback throws. Keep observers lightweight and avoid throwing from them.

## Write template markup

Supply `articles` and `listAttributes` as render variables:

```html
@if ($articles !== [])
    <ul {{ $listAttributes }}>
        @foreach ($articles as $article)
            <li><a :href="$article['url']">{{ $article['title'] }}</a></li>
        @endforeach
    </ul>
@else
    <p>No articles yet.</p>
@endif
```

`{{ ... }}` interpolates escaped text, `:href` binds an expression to an
attribute, and `{{ $listAttributes }}` spreads an attribute array into the tag
(for example, `["class" => "results"]`). Validate link destinations according
to your application's rules. Templates can execute PHP, so keep template source
trusted and pass external input as variables.

## Register and render components

Extend `TemplateComponent` and declare the inputs as public properties:

```php
use Atom\View\Component\TemplateComponent;

final class DetailPanel extends TemplateComponent
{
    public string $title = "";
}
```

Save `<section><h2>{{ $this->title }}</h2></section>` in
`DetailPanel.atom.html` beside the class. Register the tag for use in templates:

```php
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;

$components = (new ComponentRegistry())->register("DetailPanel", DetailPanel::class);
$renderer = new ViewRenderer(components: $components);

echo $renderer->renderString('<DetailPanel :title="$heading" />', [
    "heading" => "Delivery details",
]);
```

Use `renderComponent(DetailPanel::class, ["title" => "Delivery details"])`
to render the class directly. Import a `ComponentSet` to register a group of
components. A child registry created with `new ComponentRegistry($parent)`
can override tags from its parent. Call `seal()` when registration is complete.

## Pass caller content with fragments

Import `Atom\View\Component\Fragment` and add
`public ?Fragment $body = null;` to `DetailPanel`. Pass the fragment from
the calling template:

```html
<DetailPanel title="Delivery details">
    <Fragment name="body">
        <p>{{ $deliveryEstimate }}</p>
    </Fragment>
</DetailPanel>
```

Add an outlet inside the component template:

```html
<FragmentOutlet :fragment="$this->body">
    <p>No delivery estimate available.</p>
</FragmentOutlet>
```

The fragment reads `$deliveryEstimate` from the calling template. The outlet
renders its fallback children when the fragment is absent. Bind an array
with `:variables` to pass extra values into the fragment.

## Template-only components

For a presentational component, save this as `Components/Panel.atom.html`.
It uses ordinary render variables and needs no PHP class.

```html
<section>
    <h2>{{ $heading }}</h2>
    <Slot />
    <Slot name="actions">No actions</Slot>
</section>
```

Register a trusted directory. The Slot component is built in.

```php
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;

$registry = (new ComponentRegistry())
    ->discover(__DIR__ . "/Components")
    ->seal();

$view = new ViewRenderer(components: $registry, strictComponents: true);
```

```html
<Panel :heading="$product->name">
    <p>{{ $product->description }}</p>
    <Panel.Actions><a href="/products">Back</a></Panel.Actions>
</Panel>
```

Attributes become local variables (`item-price` becomes `$itemPrice`). Only supplied
inputs and the component helpers are available inside the template. Caller content
retains its original scope. Pass a typed value with `:name`, and use `??` for optional
inputs. The names `this`, `component` and `context` are reserved. For required typed
properties, context injection or an attribute bag, use a PHP component.

`<Slot />` renders the default `$content`. Use `<Slot name="actions" />` for named
content and `:variables` to pass data back to the caller. The same shorthand works in
class-backed templates with fragment properties. The name is case-sensitive.
Native `<slot>` elements and HTML `slot` attributes remain untouched. Without the
shorthand you can always use `<FragmentOutlet :fragment="$content" />`.

### Registration and discovery

Component sets and explicit registrations store class names without autoloading them.
The renderer checks the component interface when it encounters a registered tag.

- To register one file, call `$registry->registerTemplate("Panel", $path)` before sealing.
- `discover($directory)` recursively registers PascalCase `*.atom.html` files by their
  short name. It skips hidden entries, symlinks and templates paired with a PHP class.
- `discover($directory, "App\\Components")` also discovers concrete, autoloadable
  PSR-4 component classes. Subdirectories extend the namespace. Discovery only runs
  when called. Use a dedicated, trusted components directory.
- A duplicate tag in the same registry fails the entire discovery operation. Use a
  child registry to override an inherited tag.

### Diagnostics

With `strictComponents: true`, an unresolved PascalCase tag such as `<TextFeild>`
raises `ViewRenderException` with a nearby registered name when available. Lowercase
HTML and hyphenated custom elements pass through. Strict mode is off by default.
Unknown properties and named fragments on typed components also suggest close names.
File-based templates report the source file and line. These are render-time checks,
so exercise conditional branches in tests.

## Supported API

The package is still used from the monorepo during local development.

| Area | Supported API |
| --- | --- |
| Rendering | `ViewParser::parse()` and `parseFile()` produce a parsed template. `ViewRenderer::render()` takes a parsed template, `renderString()` takes trusted template source, `renderFile()` takes a template path, and `renderComponent()` takes a component class and its properties. Render variables can be supplied as an array or a `ViewContext`. |
| Component registration | `ComponentRegistry` registers component tags, imports a `ComponentSet`, and supports parent registries and sealing. Pass a registry with `new ViewRenderer(components: $registry)` or `withComponents($registry)`. |
| Component authoring | Implement `ComponentInterface` to render HTML, extend `TemplateComponent` to load an adjacent `.atom.html` file, or use `ComponentView::render()` to render an adjacent `.atom.php` file. Public properties receive component inputs. `FromContext` supplies defaults from render context, `Children` collects typed child components, and `AttributeBag` receives extra attributes. |
| Composition | `Fragment`, `TemplateFragment`, and `<FragmentOutlet>` support default and named content, rendered on demand. Fragment rendering can accept variables for nested content. |
| HTML output | Use `Html` to escape text, build tags, or serialize and merge attributes. Use `HtmlString` or `$context->raw()` for trusted markup in text expressions. Native templates can use `$context->encode()`, `fragment()`, and `attributes()` to produce HTML. |
| Caching | `TemplateCache::remember()` caches parsed templates by path and file modification time. Use `clear()` to invalidate the cache explicitly. Adjacent `.atom.html` component templates use a cache automatically. |
| Icons | Register a resolver by prefix with `IconRegistry`. Implement `IconResolverInterface` to supply icons and `IconProviderInterface` to register a collection. |
| Errors | Catch `ViewParseException` for template syntax errors, `ViewRenderException` for View rendering errors, and `ComponentRegistryException` for registration and lookup errors. |

### Template behavior

- Write PHP expressions inside `{{ ... }}` for text and attribute interpolation. Use `:name="..."` for typed attribute values and `{{ $attributes }}` in a tag to spread attributes. Later attributes take precedence.
- Use conditionals and loops in `.atom.html` templates with `@if` and `@foreach`, or with the corresponding `:if` and `:foreach` attributes.
- Ordinary text and attribute interpolation escapes HTML metacharacters. `null` renders as empty text. For HTML attributes, `false` and `null` omit the attribute, `true` emits a valueless attribute, and an empty string emits an explicit empty value.
- Treat `.atom.html` and `.atom.php` sources as trusted application code. The default expression evaluator executes PHP. Pass external input through render variables.

### Framework integration

Framework supplies a component factory through `ComponentFactoryInterface` and wires `ExpressionEvaluatorInterface`, `ComponentHydrator`, cache and profiling hooks in `Templates`, and style discovery and composition. Components uses `StructuralComponentInterface`, `StructuralComponentContext`, and AST nodes for components that control how their children render.

These integration hooks evolve together with their monorepo callers. Tokenizer output, AST node layout, and the delimiter scanner are implementation details. For ordinary rendering, pass parsed templates directly from the parser to the renderer.
