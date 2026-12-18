# Standalone Atom client

For new applications, start with [Atom Pages](PagesAndViews.md). This guide covers adopting the client in an existing server-rendered application. The [Slim migration example](../apps/slim-client/README.md) and [Laravel migration example](../apps/laravel-client/README.md) demonstrate that process with the Field notes form.

See the [package README](../packages/client/README.md) for installation and a form submission example.

Install the client from Packagist with `composer require atom-fm/client:^0.1`. The Slim and Laravel examples use this release series.

Serve `atom.js` from `Atom\Client\Assets::DIRECTORY` or copy it into your public asset directory during deployment. Load it once in the shared layout. For optional morphing, load `atom.js`, `morphdom.js`, then `atom-morphdom.js`. Include the bundled morphdom license when distributing it.

Give each page a GET route returning a complete HTML document with a title. Place the changing content in a consistent `atom:update-root` element and mark same-origin links with `atom:navigate`. The client requests the destination with `X-Requested-With: Atom` and updates the content, document title, and browser history. Return the same HTML for enhanced requests, direct visits, and reloads. Run the [Slim example](../apps/slim-client/README.md) or the [Laravel example](../apps/laravel-client/README.md) to exercise these interactions.

## Timed removal

Add `atom:remove-after="5000"` to a transient notice to remove it after five seconds. The value is a positive whole number of milliseconds up to 2147483647. Missing or invalid values disable removal. Pointer hover and keyboard focus inside the element pause the countdown. It resumes with the remaining time once both leave.

The timer starts on initial render or DOM insertion. Changing the duration starts a fresh countdown. A surviving element keeps its timer through unrelated updates. Give each new notice a distinct HTML ID when using MorphDOM so it receives a new timer even if its text is identical. Consume server-side flash messages when rendering them so subsequent requests do not recreate dismissed notices.

## Outside clicks

Use `atom:click-outside="remove"` on a transient element to detach it from the DOM, or `atom:click-outside="hide"` to set its `hidden` property. Clicks on the element or its descendants leave it open. Outside clicks can still follow links, submit forms, or activate other controls. A trigger with `atom:show` can reopen a hidden element. The Slim demo uses these behaviors for its save notice and writing tips.

## Show on click

Add `atom:show` to a button and put the target element's ID in `aria-controls`. Activating the button clears the target's `hidden` property. Repeated activation keeps it open. Atom updates the trigger's `aria-expanded` value when present, including when an outside click hides the target.

```html
<button type="button" atom:show aria-controls="tips" aria-expanded="false">Writing tips</button>
<div id="tips" hidden atom:click-outside="hide">Include the location and what you observed.</div>
```

## Animate removal

Add `atom:transition` to an element with `atom:remove-after` or `atom:click-outside="remove"`. Both triggers apply `data-atom-leaving` before detaching the element. Style that attribute to define the exit. The Slim save notice transitions opacity to zero over 160 ms when the user allows motion. Elements without `atom:transition` detach immediately.

## Toggle on click

Use `atom:toggle` with a single target ID in `aria-controls` to alternate between showing and hiding that element. Set the initial `aria-expanded` on the button to match the target. Atom keeps it synchronized on toggle and outside-click dismissal.

```html
<button type="button" atom:toggle aria-controls="actions" aria-expanded="false">Note actions</button>
<div id="actions" hidden atom:click-outside="hide"><a href="/archive">View saved notes</a></div>
```
