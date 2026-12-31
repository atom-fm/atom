# Release notes

## 0.4.0

- Breaking change. Replace RoutedPage with Page for discovered pages. Use ControllerPage for manual routes and controller actions.
- Use Form for bound inputs and Atom\Page\FormModel to mark page properties. Requires atom-fm/page 1.4 or later in the 1.x series.
- Use pageTitle() for route titles and dynamic overrides, and notFound() to return HTTP 404.
- Supply a page factory to controllerMap() for constructor injection during initial requests and URI updates.

## 0.3.0

- Discover pages with `#[PageRoute]`, bind typed inputs, and synchronize `#[Uri]` properties with browser history. Existing integration entry points remain available.
