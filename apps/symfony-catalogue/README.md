# Symfony product catalogue

Workshop Supply runs on Symfony 7.4 with Doctrine ORM, SQLite, and Atom View and Components. Symfony owns routing, validation, CSRF, and flash messages. Atom renders the shared layout, product cards, form, and delete dialog.

## Run locally

Use PHP 8.4 with PDO SQLite and Composer. From this directory:

```sh
php -r "if (!file_exists('.env')) file_put_contents('.env', str_replace('APP_SECRET=', 'APP_SECRET='.bin2hex(random_bytes(32)), file_get_contents('.env.example')));"
composer install
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console catalogue:seed
php -S 127.0.0.1:8050 -t public public/index.php
```

Open [the catalogue](http://127.0.0.1:8050/products). The database lives in `var/catalogue.db`. The seed command adds nine sample products and skips names already present. On a fresh database, use Next to see the second page, or search for steel and sort by descending price. The resulting URL is `/products?q=steel&sort=price-desc`. Back, Forward and reload restore the list.

The [shared list controls](../shared/catalogue/BrowsesProducts.php) and [sample data](../shared/catalogue/SampleProducts.php) are also used by Yii2. This small demo loads products from Doctrine and filters, sorts and paginates in PHP.

## Follow the request

- [ProductsPage](src/Page/ProductsPage.php) and [ProductFormPage](src/Page/ProductFormPage.php) declare `#[PageRoute]` attributes. The [Atom bundle](../../packages/symfony/README.md) discovers them during container compilation. The [route import](config/routes.yaml) exposes the existing Symfony route names.
- `#[FromRoute]` binds product IDs. `#[Uri]` synchronizes search, sorting and pagination through Atom Client and MorphDOM. Ordinary POSTs redirect to the same destination.
- [Product](src/Entity/Product.php) maps the table through Doctrine attributes. [ProductInput](src/Catalogue/ProductInput.php) defines Symfony validation rules. The database stores prices as integer cents.
- [Bundle configuration](config/packages/atom.yaml) registers the catalogue layout and template directory. The add and edit screens share [the same form](../yii-catalogue/src/Web/Catalogue/form.atom.html).
- [AtomAssetsController](../../packages/symfony/src/AtomAssetsController.php) serves a fixed set of stylesheet and JavaScript assets from the installed Atom packages.

Invalid inputs return HTTP 422 with field errors. Saves and deletes return HTTP 303 and show a one-time confirmation on the catalogue. The Delete link opens a server-rendered dialog. Atom Client and MorphDOM update the page, and `atom:preserve-scroll` preserves the position when opening or cancelling the dialog.

## Test with a separate SQLite database

From PowerShell 7, run these commands in a fresh terminal in the catalogue directory.

```powershell
$env:DATABASE_URL = 'sqlite:///%kernel.project_dir%/var/atom-browser.db'
php bin/console doctrine:migrations:migrate --no-interaction
php -S 127.0.0.1:8158 -t public tests/router.php
```

Run `./tests/pages.ps1` in another terminal from this directory. The checks expect an empty test catalogue and remove the fixture after testing. The test router fixes the database path independently of the regular app configuration.

Open [the browser check](http://127.0.0.1:8158/products?checkMorph=1) to count MorphDOM calls as you navigate and submit forms. The counter should increase and report the same root. Only the test router adds this diagnostic.

The form posts `form.submit(true)` to validate and save. The [HTTP tests](tests/pages.ps1) also send `form.submit(false)` to validate without writing. The original `save` action remains available.
