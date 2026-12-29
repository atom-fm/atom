# Field Notes with Laravel and Atom

This Laravel 12 example uses the local [Atom Laravel package](../../packages/laravel/README.md). The [Blade layout](resources/views/notes.blade.php) wraps an Atom form in an `@atom` block and includes a standalone [Atom archive view](resources/views/archive.atom.html). Laravel handles validation, CSRF, session storage and redirects.

## Product catalogue

Open /products to try the catalogue. The original Field Notes app remains at /. Both demos use Atom Client and MorphDOM.

All six integrations render the same [list and form templates](../yii-catalogue/src/Web/Catalogue/). Keep that folder and [the shared app files](../shared/) beside this example. Only this app needs a Composer install. Laravel and Slim use the same [product form](../shared/workshop/ProductForm.php) and store products in the current session.

## Run locally

From this directory with PHP 8.4 and Composer, run the following in PowerShell.

```powershell
composer install
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
php artisan view:clear
php -S 127.0.0.1:8031 -t public public/index.php
```

Open [Field Notes](http://127.0.0.1:8031/). Try Note actions, View saved notes and browser Back. Submit a two-character note for an inline error. A valid note redirects to Archive and survives reloads in the same browser session.

The [routes](routes/web.php) register local assets and return a fresh [NotesPage](app/Pages/NotesPage.php). Its save action returns HTTP 422 on validation failure or a 303 redirect with a one-time notice. The layout loads Tabler, Atom Client, MorphDOM and the adapter from the package.

## Test

Keep the server running. Run `./tests/pages.ps1` in another PowerShell 7 terminal from this directory. These checks use a separate session.

For Chromium, run the following from the repository root.

```sh
cd packages/framework/tests/Client
npm install
npx playwright install chromium
node example-app.test.mjs http://127.0.0.1:8031 --morphdom
```

The browser test checks dropdown and keyboard interactions, Back, reload, validation, escaping, saving and notice dismissal. The MorphDOM option verifies updates on the original root during navigation and form submission.

The form posts `form.submit(true)` to validate and save. The [HTTP tests](tests/pages.ps1) also send `form.submit(false)` to validate without writing. The original `save` action remains available.
