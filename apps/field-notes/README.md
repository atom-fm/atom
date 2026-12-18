# Field notes with Atom Pages

This is the completed migration of the [Slim](../slim-client/README.md) and [Laravel](../laravel-client/README.md) Field notes examples. The routes and browser behavior are the same. Atom now handles the page lifecycle, form binding, validation, and CSRF protection.

| In the host applications | In Atom Pages |
| --- | --- |
| Slim or Laravel GET and POST routes for the editor | [NotesPage](app/Pages/NotesPage.php) declares the route, binds the submitted note with `#[FromBody]`, and handles `save` with `#[PageAction]`. |
| An inline Atom block in PHP or Blade | The [adjacent page template](app/Pages/NotesPage.atom.html) binds the textarea by name. `<Form submit="save" csrf>` emits the action and token fields. |
| A host validator and an explicitly supplied error | The page trims and validates its bound property. On failure the action returns `null`. Atom sees the validation errors and renders the same page instance with HTTP 422, so the textarea keeps the submitted value and displays its validation error. |
| A session write, redirect, and archive route | The save action appends the note to the session and returns `ActionResult::saved("Note saved.", "/archive")`. Atom redirects with HTTP 303 and supplies the one-time message to the [archive template](app/Pages/ArchivePage.atom.html). |
| The host layout and script setup | The [layout template](app/Layout.atom.html) provides navigation and loads the client. The [application](app/Application.php) registers the components, Client module, page directory, and CSRF middleware. |

## Run locally

From the Atom repository root:

```sh
composer --working-dir=apps/field-notes install
php -S 127.0.0.1:8032 -t apps/field-notes/public
```

Open http://127.0.0.1:8032/. Submit a two-character note to see the inline error. Save a longer note to open Archive, then reload to see the saved note. Notes are scoped to the browser session.

## Browser test

Keep the server running and use a second terminal from the repository root:

```sh
cd packages/framework/tests/Client
npm install
npx playwright install chromium
node example-app.test.mjs http://127.0.0.1:8032
```

The same test runs against Slim on port 8030 and Laravel on port 8031. It covers enhanced navigation, Back, reload, form validation, redirect after save, and snackbar dismissal.
