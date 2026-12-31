# Atom Client

`atom-fm/client` enhances server-rendered HTML with navigation, form submission, and small UI interactions. It works with plain PHP templates, Slim, and other hosts that return HTML. The browser scripts run directly without a JavaScript build step.

## Install and load the client

For new applications, start with Atom Pages. In existing PHP applications, the client can enhance one server-rendered form at a time.

Install the tagged release directly from GitHub in your Composer project:

```sh
composer config repositories.atom-client vcs https://github.com/atom-fm/client
composer require "atom-fm/client:^0.1"
```

Copy [resources/atom.js](resources/atom.js) into your public assets on deployment, or serve it from an application route using `Atom\Client\Assets::DIRECTORY . "/atom.js"`. Load it once in your shared layout.

```html
<script defer src="/assets/atom.js"></script>
```

## Navigate and submit forms

Return a full HTML document with a title for each page. Give each layout the same update boundary. For example, a notes page can render this markup inside its body.

```html
<main atom:update-root>
    <a href="/archive" atom:navigate>View saved notes</a>

    <form method="post" action="/notes" atom:submit>
        <label for="note">Note</label>
        <textarea id="note" name="note" required></textarea>
        <button type="submit">Save note</button>
    </form>
</main>
```

An enhanced link sends a GET with `X-Requested-With: Atom`. Atom updates the page title, content, and browser history. Both URLs should also work on a direct visit or reload.

For the POST route, validate the submitted fields on the server. Return the form as HTML with status **422** to display errors and the submitted values. After a successful save, return **303 See Other** with a `Location` header pointing to a GET route. Use your host application's CSRF protection. Atom includes hidden form fields and can read a CSRF token from a `csrf-token` meta element or an input named `_csrf`.

## Show and dismiss a dropdown

```html
<button type="button" atom:toggle aria-controls="note-actions" aria-expanded="false">
    Note actions
</button>
<div id="note-actions" hidden atom:click-outside="hide">
    <a href="/archive" atom:navigate>View saved notes</a>
</div>
```

`atom:toggle` opens the target on the first click and closes it on the second. Use `atom:show` on a button to open the target on every activation. Both resolve a single element ID from `aria-controls` and synchronize `aria-expanded` when provided. Set its initial value to match the target's visibility.

`atom:click-outside="hide"` sets the panel's `hidden` property when the user clicks outside. A click on a descendant link can still activate that link.

## Dismiss a save notice

```html
<div class="save-notice" role="status" atom:remove-after="5000"
     atom:click-outside="remove" atom:transition>Note saved.</div>

<style>
    @media (prefers-reduced-motion: no-preference) {
        .save-notice { transition: opacity 160ms ease; }
        .save-notice[data-atom-leaving] { opacity: 0; }
    }
</style>
```

The notice leaves after five seconds or an outside click. Hovering or focusing inside pauses the countdown until both pointer and focus leave. Set the duration in whole milliseconds from 1 through 2147483647. With `atom:transition`, Atom marks the element with `data-atom-leaving` so its CSS exit can run before removal. For a one-time save confirmation, consume the flash message on the server when rendering the page.

## Optional MorphDOM updates

The default updater replaces the update root's contents. To enable DOM reconciliation, serve the bundled scripts from [resources](resources/) and load `atom.js`, `morphdom.js`, and `atom-morphdom.js` in that order. Give each new timed notice a distinct HTML ID so it gets a fresh timer when MorphDOM reuses surrounding elements.

Atom Client uses the [MIT license](LICENSE). Include the [MorphDOM license](resources/morphdom.LICENSE) when redistributing the bundled MorphDOM script.

## Request and state boundaries

Atom Client forwards the current page snapshot unchanged. Native Atom puts the snapshot in
`meta[name="atom-state"]` and reads it back from `_state`. The default signed content is
readable by the browser. Keep secrets and authorization decisions on the server. Validate
submitted fields, check CSRF and authorize each action against current server data.

The Yii, Laravel, Symfony and Slim adapters restore page state from the host session.
Use the host's session protections. Native Atom also supports encrypted snapshots
and session references. Signing alone does not hide data or prevent replay.

Run `npm run test:security` in `packages/framework/tests/Client` after installing
the test dependencies and Chromium. These tests cover browser transport only.
