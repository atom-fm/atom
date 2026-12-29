# Yii 2 product catalogue

This example loads the local [Yii 2 adapter](../../packages/yii2/README.md) through Composer. It shares the [templates](../yii-catalogue/src/Web/Catalogue/) for the listing and form with the adjacent Yii3 app. Keep both directories in place. Only the Yii 2 app needs a Composer install.

From this directory in PowerShell with PHP 8.4 and Composer, run

```powershell
composer install
$env:CATALOGUE_COOKIE_KEY = php -r 'echo bin2hex(random_bytes(32));'
php -S 127.0.0.1:8156 -t public public/index.php
```

Open [Products](http://127.0.0.1:8156/products). Add, edit and delete products in your own session. A new session starts with two products. No database setup is needed.

Yii handles routing, CSRF, validation and redirects. The adapter renders the templates. The [Yii layout](views/layouts/main.php) registers AtomClientAsset and publishes the two component stylesheets through Yii. The local CatalogueLayout component supplies the navigation and update root. Keep public/assets writable.

## Pages and tests

[ProductController](src/ProductController.php) maps Yii actions to [ProductsPage](src/ProductsPage.php) and [ProductFormPage](src/ProductFormPage.php). Each page uses the shared named Yii view. Atom dispatches the form and delete actions after Yii checks CSRF.

With the server running on port 8156, run `./tests/pages.ps1` in PowerShell 7. It uses a fresh session to check the listing, validation, action rejection, CSRF, escaping and create, edit and delete flows.

The form posts `form.submit(true)` to validate and save. The [HTTP tests](tests/pages.ps1) also send `form.submit(false)` to validate without writing. The original `save` action remains available.
