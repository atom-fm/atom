# Yii3 product catalogue

A server-rendered product catalogue built from the Yii3 web starter. Yii3 handles routing, validation, CSRF, and database persistence. Atom View and Components render the shared layout, product cards, and form.

## Run locally

Use PHP 8.4 or newer within PHP 8.x with PDO SQLite and Composer. From this directory:

```sh
composer install
php yii migrate:up --no-interaction
php yii catalogue:seed
php -S 127.0.0.1:8040 -t public public/index.php
```

Open [the catalogue](http://127.0.0.1:8040/products). Try adding a product, then reload to see it again. The database lives in the git-ignored `runtime/catalogue.sqlite`. Running the seed command again skips the sample names already present.

## Browse the catalogue

A fresh seed adds nine products, six per page. Use Next to reach `/products?page=2`, or search for steel and sort by descending price to get `/products?q=steel&sort=price-desc`. Reload, Back and Forward restore the list. The [list controls](../shared/catalogue/BrowsesProducts.php) are shared with Yii2 and Symfony. This small demo filters, sorts and paginates the Active Record results in PHP.

## Follow the request

- [Routes](config/common/routes.php) discover `#[PageRoute]` attributes on [ProductsPage](src/Web/Catalogue/ProductsPage.php) and [ProductFormPage](src/Web/Catalogue/ProductFormPage.php). The adapter creates a fresh page and binds the product ID before `init()`. Missing products return 404.
- GET and POST now use the same route names. Use `products.create`, `products.edit` and `products.confirm-delete` in place of the old POST names `products.store`, `products.update` and `products.delete`. The URL paths are unchanged.
- [ProductInput](src/Catalogue/ProductInput.php) defines the Yii validation rules. [Products](src/Catalogue/Products.php) uses the Yii Active Record [Product model](src/Catalogue/Product.php) for reads and writes. Active Record registers the configured SQLite connection as its default during Yii bootstrap. Prices are saved as integer cents.
- [Yii web DI](config/web/di/atom-view.php) registers the layout through [atom-fm/yii3](../../packages/yii3/README.md). The pages use the existing index and form templates. The 404 handler uses AtomView directly.
- The [migration](src/Migration/M261210000001CreateProduct.php) manages the table. The [seed command](src/Console/SeedProducts.php) populates the sample catalogue separately.

Yii3 rejects submissions with an invalid CSRF token. A form with invalid product data returns 422 with inline errors. A valid submission redirects to the catalogue with 303.

The shared layout loads Atom Client, MorphDOM, and then the Atom MorphDOM adapter. It also loads the Tabler stylesheet bundled with Atom Components. Yii serves these files from fixed routes in [AtomAssets](../../packages/yii3/src/AtomAssets.php).

Select Add product and then Catalogue or Cancel to try enhanced navigation. Atom Client fetches the next Yii response and MorphDOM updates the shared root that contains the navigation and page content.

Select Delete on a product card to open an Atom Dialog. Cancel returns to the list, and Delete product submits a CSRF-protected POST. The catalogue then shows a one-time confirmation.

Select Edit to open the same form with the current product values. Saving valid changes returns to the catalogue with a one-time confirmation. Opening or cancelling the delete dialog preserves the catalogue scroll position.

## Exercise the page actions

For an isolated test, use PowerShell 7 in this directory. Start the server with a fresh database and leave it unseeded.

```powershell
$env:YII_CATALOGUE_DATABASE = Join-Path $env:TEMP "yii3-check-$([guid]::NewGuid()).sqlite"
php yii migrate:up --no-interaction
php -S 127.0.0.1:8157 -t public public/index.php
```

Run `./tests/pages.ps1` in another terminal from the same directory. It checks the empty catalogue, 404 page, assets, CSRF, validation and product actions. Stop the server and clear the environment variable to resume using the default database.

The form posts `form.submit(true)` to validate and save. The [HTTP tests](tests/pages.ps1) also send `form.submit(false)` to validate without writing. The original `save` action remains available.
