# Product catalogue with Slim 4 and Atom

The [Slim setup](app/Routes.php) discovers [page classes](app/Pages/) with `#[PageRoute]`. PHP-DI constructs each page. The adapter handles route binding, CSRF, action dispatch and state restoration.

The [product list and form](../yii-catalogue/src/Web/Catalogue/) use the same templates as the other integrations. Laravel and Slim share [product validation and session storage](../shared/workshop/). Keep the app, shared files and local packages together in this checkout.

## Run locally

From the Atom repository root with PHP 8.4 and Composer, run

```sh
composer --working-dir=apps/slim-client install
php -S 127.0.0.1:8030 -t apps/slim-client/public apps/slim-client/public/index.php
```

Open [the catalogue](http://127.0.0.1:8030/). Filter or sort the list, change pages and use Back and Forward. The shared [catalogue actions](../shared/catalogue/BrowsesProducts.php) synchronize `#[Uri]` properties with the URL. Add a product with an invalid price, correct it and save. Edit and delete the product. Changes persist in the current browser session. Atom Client and MorphDOM update the list and form.

## Test

With the server running, use PowerShell 7 in this directory to run `./tests/pages.ps1`. For the Chromium suite, run `npm run test:integration -- slim-client` in [the client test directory](../../packages/framework/tests/Client/).
