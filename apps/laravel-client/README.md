# Product catalogue with Laravel 12 and Atom

The [route configuration](routes/web.php) discovers [pages](app/Pages/) with `#[PageRoute]`. Laravel creates fresh pages through its container and supplies the session and CSRF protection. The catalogue uses Atom templates directly. Search by name or description, change sort order and use Back or Forward. Try [/products?q=steel&sort=price-desc](http://127.0.0.1:8031/products?q=steel&sort=price-desc).

The [product list and form](../yii-catalogue/src/Web/Catalogue/) use the same templates as the other integrations. Laravel and Slim share [product validation and session storage](../shared/workshop/). Keep the app, shared files and local packages together in this checkout.

## Run locally

From this directory with PHP 8.4 and Composer, run the following in PowerShell.

```powershell
composer install
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
php -S 127.0.0.1:8031 -t public public/index.php
```

Open [the catalogue](http://127.0.0.1:8031/). Add a product with an invalid price, correct it and save. Edit and delete the product. Changes persist in the current browser session. Atom Client and MorphDOM update the list and form.

## Test

With the server running, use PowerShell 7 in this directory to run `./tests/pages.ps1`. For the Chromium suite, run `npm run test:integration -- laravel-client` in [the client test directory](../../packages/framework/tests/Client/).
