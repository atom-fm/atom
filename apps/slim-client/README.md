# Migrating a Slim form to Atom

Use this example to render Slim pages with Atom View and share a layout across their templates. The Field notes form uses Atom components and client navigation. Slim keeps its routes, CSRF checks, validation, and session-backed notes. For a new application, start with [Atom Pages](../../docs/PagesAndViews.md). Compare the [completed Field notes migration](../field-notes/README.md) to see the same form as an Atom Page.

From the Atom repository root, install the app and start the server.

```sh
composer --working-dir=apps/slim-client install
php -S 127.0.0.1:8030 -t apps/slim-client/public apps/slim-client/public/index.php
```

Open http://127.0.0.1:8030/, select Archive, and use Back. Both URLs also support direct visits and reloads.

Submit a two-character note to see the server return a 422 validation error. Saving a valid note redirects to Archive with HTTP 303. Notes persist in the current PHP session and survive reloads.

Keep the server running and run the browser checks in a second terminal.

```sh
cd packages/framework/tests/Client
npm install
npx playwright install chromium
node slim.test.mjs
```

Set `SLIM_CLIENT_URL` to test a different address.

## How the integration works

1. [The entry point](public/index.php) loads Composer and runs Slim. [Route registration](app/Routes.php) maps the note routes to [NotesController](app/Controllers/NotesController.php), which handles sessions, validation, and responses. Slim resolves the controller through PHP-DI. [ViewRendererFactory](app/View/ViewRendererFactory.php) configures Atom View and registers the layout. PHP-DI injects [View](app/View/View.php) and [NotesSession](app/Notes/NotesSession.php) through the controller constructor.
2. [NotesController](app/Controllers/NotesController.php) reads note and CSRF state through NotesSession. It passes template data to `$this->view->render("FieldNotes", $data)` or renders `Archive` the same way. View resolves those names under `app/Views` and uses the Slim response factory to build a fresh HTML response. The default status is 200, and the controller can pass `status: 422` for validation errors.
3. The [Field notes](app/Views/FieldNotes.atom.html) and [Archive](app/Views/Archive.atom.html) templates wrap their content in [NotesLayout](app/Components/Layout.atom.html). The layout supplies the HTML shell, navigation, and Atom Client asset. The templates use Atom components for navigation, buttons, form fields, alerts, and the archive list. The form submits to the Slim POST route.

To try the server-rendered flow, disable JavaScript and reload the page. Archive links and form submissions still work.

Composer installs the published Atom packages and autoloads the example classes under `App\`. To run a standalone copy, copy this directory without `vendor/`, run `composer install`, then start PHP from that directory with `php -S 127.0.0.1:8030 -t public public/index.php`.
