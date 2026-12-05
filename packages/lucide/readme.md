# Atom Lucide Icons

Lucide provides the SVG catalogue for the `lucide:` icon prefix. The standalone package uses `atom-fm/view` for icon resolution and `atom-fm/di` for service provider registration. Its current Composer constraints select their 0.1 series.

```powershell
composer require atom-fm/lucide
```

## Standalone use

Register the Lucide provider with a View icon registry:

```php
use Atom\Lucide\LucideServiceProvider;
use Atom\View\Icons\IconRegistry;

$icons = new IconRegistry();
(new LucideServiceProvider())->icons($icons);
echo $icons->resolve("lucide", "search");
```

For direct SVG lookup, call `(new \Atom\Lucide\LucideIconResolver())->resolve("search")`.
Use bare lowercase icon names such as `arrow-right` with the resolver.
Use the `lucide:` prefix in component attributes. Invalid or missing names
raise a `RuntimeException`. Available names are the filenames in
`resources/icons/` without the `.svg` extension.

## Framework applications

Framework registers the icon catalogue automatically when you add the provider to your application:

```php
use Atom\Di\ServiceProviderRegistry;
use Atom\Lucide\LucideServiceProvider;

protected function services(ServiceProviderRegistry $providers): void
{
    $providers->add(LucideServiceProvider::class);
}
```

Use the prefix with Atom components:

```html
<Icon icon="lucide:search" />
<Button icon="lucide:arrow-right">Continue</Button>
```

The SVG catalogue is imported from `lucide-static` 1.31.0. See `UPSTREAM.md` and `LICENSE-LUCIDE` for provenance and licensing.
