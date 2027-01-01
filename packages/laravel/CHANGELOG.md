# Release notes

## 0.5.0

- Use shared view state from atom-fm/page 1.7. Signed browser snapshots are the default. Encrypted browser and bounded session storage are also available.
- Each tab submits its own snapshot. Fresh GETs reset state. Refresh open pages after upgrading. Atom Client sends the current _state token automatically.

## 0.4.0

- Breaking change. Replace RoutedPage with Page for discovered pages. Use ControllerPage for manual routes and controller actions.
- Use Form for bound inputs and Atom\Page\FormModel to mark page properties. Requires atom-fm/page 1.4 or later in the 1.x series.
- Use pageTitle() for route titles and dynamic overrides, and notFound() to return HTTP 404.

## 0.3.0

- Discover pages with `#[PageRoute]`, bind typed inputs, and synchronize `#[Uri]` properties with browser history. Existing integration entry points remain available.

## 0.1.0

Use the auto-discovered service provider to render Atom views and inline Blade blocks. Return a page from a web route and use Laravel sessions, validation and redirects.

This initial release requires PHP 8.4 or later in the PHP 8 series and Atom Page 1.1. It supports typed action arguments, nested actions and session-backed state. See the [installation and setup guide](README.md).
