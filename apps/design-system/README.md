# Design system checks

With the gallery running at `http://design-system.test`, run this command from the design-system app directory:

```powershell
node checks/gallery.cjs
```

The check uses installed Microsoft Edge and the workspace's existing Playwright Core package. Set `PLAYWRIGHT_CORE_PATH` to use a different installed copy or `ATOM_GALLERY_URL` to point at another running gallery instance.

The check visits the gallery routes at 320 and 1280 CSS pixels in both themes. It checks for horizontal overflow, verifies that the theme toggle survives navigation, and exercises keyboard focus through the navbar, side menu, popovers, confirmation dialog, and tooltip. Tabs and pagination use static specimens. A failed check exits with a nonzero status.

Add new gallery routes to the route list in `checks/gallery.cjs`.

## Showing specimen markup

Individual source disclosures are currently turned off in the gallery.

Use `SampleSection` for top-level specimens and `SampleRow` for titled subdivisions. Add `show-source` to either component when the plain HTML example is useful to copy. The gallery shows the row's child markup as text in a collapsed **HTML source** disclosure. Give the row a unique `id` to include a **Copy HTML** action.

```html
<SampleSection id="button-sizes" title="Sizes" show-source>
    <button class="atom-button" data-size="sm" type="button">Small</button>
</SampleSection>
```
