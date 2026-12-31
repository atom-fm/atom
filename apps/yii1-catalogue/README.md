# Yii 1.1 product catalogue

This example uses the [Yii 1.1 adapter](../../packages/yii1/README.md), Yii form validation and session storage. It uses [shared product templates](../yii-catalogue/src/Web/Catalogue/) with a Yii 1 form model and shares the [layout component](../yii2-catalogue/src/CatalogueLayout.atom.html) with the other catalogues. Keep those directories in place. Only this app needs a Composer install.

## Run locally

Use PHP 8.4 and Composer. From this directory in PowerShell run

~~~powershell
composer install
$env:CATALOGUE_COOKIE_KEY = php -r 'echo bin2hex(random_bytes(32));'
php -S 127.0.0.1:8155 -t public public/index.php
~~~

Open [Products](http://127.0.0.1:8155/products). Each session starts with nine products. Filter, sort or change pages, then reload or use Back and Forward. The [entry point](public/index.php) discovers [page classes](src/Pages/) and registers their URL rules with Yii. The [shared browsing actions](../shared/catalogue/BrowsesProducts.php) keep search, sort order and pagination in the URL. Add, edit or delete a product. The [form](src/ProductForm.php) validates with CFormModel, and the [PHP layout](views/layouts/main.php) registers client assets.

## Tests

Run ./tests/pages.ps1 from another PowerShell 7 terminal with the app running. The HTTP checks share the Yii 2 scenario, including CSRF rejection, malformed actions, escaped output and validation without saving.

For [Chromium tests](../readme.md#browser-integration-tests), run `npm run test:integration -- yii1-catalogue` from packages/framework/tests/Client. This starts its own server, enables the isolated nested-state fixture and verifies MorphDOM updates, URL synchronization, ordinary form redirects and catalogue persistence.
