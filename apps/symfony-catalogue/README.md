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

Open [the catalogue](http://127.0.0.1:8050/products). The database lives in `var/catalogue.db`. The seed command skips sample products already present by name.

## Follow the request

- [CatalogueController](src/Controller/CatalogueController.php) declares Symfony routes and uses Doctrine to list, add, edit, and delete products.
- [Product](src/Entity/Product.php) maps the table through Doctrine attributes. [ProductInput](src/Catalogue/ProductInput.php) defines Symfony validation rules. The database stores prices as integer cents.
- [AtomView](src/View/AtomView.php) registers the components and returns Symfony HTML responses. The add and edit screens share [the same form](src/View/form.atom.html).
- [AtomAssetsController](src/Controller/AtomAssetsController.php) serves a fixed set of stylesheet and JavaScript assets from the installed Atom packages.

Invalid inputs return HTTP 422 with field errors. Saves and deletes return HTTP 303 and show a one-time confirmation on the catalogue. The Delete link opens a server-rendered dialog. Atom Client and MorphDOM update the page, and `atom:preserve-scroll` preserves the position when opening or cancelling the dialog.
