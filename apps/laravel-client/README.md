# Migrating a Laravel form to Atom

Use this example to migrate a form inside an existing Blade layout. The Field notes form uses Atom components and client navigation. Laravel keeps its routes, CSRF middleware, validator, and sessions. For a new application, start with [Atom Pages](../../docs/PagesAndViews.md). Compare the [completed Field notes migration](../field-notes/README.md) to see the same form as an Atom Page.

This two-page Laravel 12 app uses Blade, the web middleware group, file-backed sessions, and `atom-fm/client` from Packagist. Notes belong to the current browser session. The example uses Tabler CSS from unpkg.

## Run locally

From this directory in PowerShell, run the following commands on first setup.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php -S 127.0.0.1:8031 -t public public/index.php
```

Open http://127.0.0.1:8031/. Use **Note actions** to navigate to Archive and Back to return. Submit a two-character note for an inline validation error. A valid note redirects to Archive, where it survives reloads.

The [web routes](routes/web.php) validate the POST and return a Blade page with HTTP 422 or a 303 redirect with a flash message. The [Blade layout](resources/views/notes.blade.php) passes Laravel's CSRF token and validator to the Atom form.

## Browser test

Keep the server running. In a second terminal, run these commands from the Atom repository root.

```sh
cd packages/framework/tests/Client
npm install
npx playwright install chromium
node example-app.test.mjs http://127.0.0.1:8031
```

This runs the same Chromium scenarios as the Slim app, including dropdown navigation, Back, reload, validation, saving, and snackbar dismissal.

The [Blade view](resources/views/notes.blade.php) groups the entire form in an `@atom` block. The [app bootstrap](bootstrap/app.php) registers this Blade extension. Put `@atom` and `@endatom` on their own lines and use Atom bindings inside.
