# Field Notes with Slim and Atom

This Slim 4 app uses the local [Atom Slim adapter](../../packages/slim/README.md) with PHP-DI, Slim PSR-7 and PHP sessions. Composer resolves the adapter from this monorepo, so keep the package and app directories together.

## Product catalogue

Open /products to try the catalogue. The original Field Notes app remains at /. Both demos use Atom Client and MorphDOM.

All six integrations render the same [list and form templates](../yii-catalogue/src/Web/Catalogue/). Keep that folder and [the shared app files](../shared/) beside this example. Only this app needs a Composer install. Laravel and Slim use the same [product form](../shared/workshop/ProductForm.php) and store products in the current session.

## Run locally

From the Atom repository root with PHP 8.4 and Composer, run

```sh
composer --working-dir=apps/slim-client install
php -S 127.0.0.1:8030 -t apps/slim-client/public apps/slim-client/public/index.php
```

Open [Field Notes](http://127.0.0.1:8030/), select Archive and use browser Back. Submit a two-character note to see an inline error. Saving a valid note redirects to Archive and displays a one-time notice. Notes survive reloads in the same session. The form and links also work with JavaScript disabled.

## Follow a request

- [Routes](app/Routes.php) configures the layout, registers local assets and maps requests to [NotesController](app/Controllers/NotesController.php). PHP-DI injects the page responder and notes session.
- [FieldNotesPage](app/Pages/FieldNotesPage.php) validates the note after the adapter checks CSRF and dispatches the form action. Invalid notes render with status 422. A saved note produces a 303 redirect.
- [ArchivePage](app/Pages/ArchivePage.php) reads notes and consumes the notice from [NotesSession](app/Notes/NotesSession.php). Both templates use [NotesLayout](app/Components/Layout.atom.html) with Tabler, Atom Client and MorphDOM.

## Test

Keep the server running and run these commands in a second PowerShell 7 terminal from the repository root.

```powershell
./apps/slim-client/tests/pages.ps1
cd packages/framework/tests/Client
npm install
npx playwright install chromium
node slim.test.mjs http://127.0.0.1:8030 --morphdom
```

The HTTP checks use a fresh session. Chromium verifies keyboard controls, dropdowns, browser Back, validation, saving, escaped text, reloads and notice dismissal. The MorphDOM option checks that navigation and form submissions update the original root.

The form posts `form.submit(true)` to validate and save. The [HTTP tests](tests/pages.ps1) also send `form.submit(false)` to validate without writing. The original `save` action remains available.
