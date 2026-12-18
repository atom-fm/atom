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

## Follow the request

- [Routes](config/common/routes.php) map the catalogue and create form to [CatalogueController](src/Web/Catalogue/CatalogueController.php).
- [ProductInput](src/Catalogue/ProductInput.php) defines the Yii validation rules. [Products](src/Catalogue/Products.php) uses the Yii Active Record [Product model](src/Catalogue/Product.php) for reads and writes. Active Record registers the configured SQLite connection as its default during Yii bootstrap. Prices are saved as integer cents.
- [Yii web DI](config/web/di/atom-view.php) configures Atom's renderer. The controller calls `$this->view->render('index', $data)` on [AtomView](src/Shared/View/AtomView.php), which returns a PSR-7 response. Both the controller and 404 handler bind their view via `$view->relativeTo($this)`. The bound view looks beside the receiving class first, then falls back to `src/Web`. The templates sit beside the controller and use the shared [CatalogueLayout](src/Shared/Layout/Catalogue/CatalogueLayout.atom.html).
- The [migration](src/Migration/M261210000001CreateProduct.php) manages the table. The [seed command](src/Console/SeedProducts.php) populates the sample catalogue separately.

Yii3 rejects submissions with an invalid CSRF token. A form with invalid product data returns 422 with inline errors. A valid submission redirects to the catalogue with 303.

The shared layout loads Atom Client, MorphDOM, and then the Atom MorphDOM adapter. It also loads the Tabler stylesheet bundled with Atom Components. Yii serves these files from fixed routes in [AtomAssets](src/Web/Assets/AtomAssets.php).

Select Add product and then Catalogue or Cancel to try enhanced navigation. Atom Client fetches the next Yii response and MorphDOM updates the shared root that contains the navigation and page content.

Select Delete on a product card to open an Atom Dialog. Cancel returns to the list, and Delete product submits a CSRF-protected POST. The catalogue then shows a one-time confirmation.

Select Edit to open the same form with the current product values. Saving valid changes returns to the catalogue with a one-time confirmation. Opening or cancelling the delete dialog preserves the catalogue scroll position.
