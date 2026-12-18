const assert = require("node:assert/strict");
const path = require("node:path");

const playwright = process.env.PLAYWRIGHT_CORE_PATH
    || path.resolve(__dirname, "../../../../WebComponents/packages/core/node_modules/playwright-core");
const { chromium } = require(playwright);

const baseURL = process.env.ATOM_GALLERY_URL || "http://design-system.test";
const mobileViewport = { width: 320, height: 800 };
const desktopViewport = { width: 1280, height: 800 };
const routes = [
    "/", "/colors", "/typography", "/spacing", "/radius", "/shadows",
    "/component-index", "/primitives", "/buttons", "/badges",
    "/form-fields", "/common-ui", "/alerts", "/tabs", "/pagination", "/table",
    "/cards", "/icons", "/lists", "/loading-and-status", "/navigation", "/overlays",
];

async function open(page, route, theme) {
    const response = await page.goto(route);
    assert.ok(response?.ok(), `${route} must return a successful response`);
    assert.equal(await page.locator("html").getAttribute("data-theme"), theme, `${route} theme`);
    assert.equal(await page.locator("html").evaluate(element => getComputedStyle(element).colorScheme), theme, `${route} color scheme`);
    assert.equal(await page.getByRole("main").getByRole("heading", { level: 1 }).count(), 1, `${route} page heading`);
}

async function checkOverflow(page, label) {
    const dimensions = await page.evaluate(() => ({
        content: document.documentElement.scrollWidth,
        viewport: document.documentElement.clientWidth,
    }));
    assert.ok(dimensions.content <= dimensions.viewport,
        `${label}: page is ${dimensions.content}px wide inside a ${dimensions.viewport}px viewport`);
}

async function checkFocus(locator, label, showOutline = true) {
    const state = await locator.evaluate(element => {
        const style = getComputedStyle(element);
        return {
            focused: document.activeElement === element,
            visible: element.matches(":focus-visible")
                && style.outlineStyle !== "none"
                && parseFloat(style.outlineWidth) > 0,
        };
    });
    assert.ok(state.focused, `${label} should have focus`);
    if (showOutline) assert.ok(state.visible, `${label} should show a keyboard focus outline`);
}

async function checkButtonContrast(button, label, surfaceSelector, checkBoundary = true) {
    const ratios = await button.evaluate((element, { selector, checkBoundary }) => {
        const canvas = document.createElement("canvas");
        canvas.width = canvas.height = 1;
        const context = canvas.getContext("2d", { willReadFrequently: true });
        const luminance = (color, background) => {
            context.clearRect(0, 0, 1, 1);
            if (background) {
                context.fillStyle = background;
                context.fillRect(0, 0, 1, 1);
            }
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue, alpha] = context.getImageData(0, 0, 1, 1).data;
            if (alpha !== 255) throw Error("Expected an opaque contrast sample");
            const linear = channel => {
                const value = channel / 255;
                return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
            };
            return 0.2126 * linear(red) + 0.7152 * linear(green) + 0.0722 * linear(blue);
        };
        const contrast = (first, second, background) => {
            const a = luminance(first);
            const b = luminance(second, background);
            return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
        };
        const style = getComputedStyle(element);
        const surface = getComputedStyle(element.closest(selector)).backgroundColor;
        return {
            text: contrast(style.color, style.backgroundColor, surface),
            boundary: checkBoundary && parseFloat(style.borderTopWidth) > 0 ? contrast(style.borderTopColor, surface) : null,
            focus: element.matches(":focus-visible") ? contrast(style.outlineColor, surface) : null,
        };
    }, { selector: surfaceSelector, checkBoundary });

    for (const [part, threshold] of [["text", 4.5], ["boundary", 3], ["focus", 3]]) {
        if (ratios[part] === null) continue;
        assert.ok(ratios[part] >= threshold, label + " " + part + " contrast: " + ratios[part].toFixed(2) + ":1");
    }
}

async function checkButtonStates(page, theme) {
    const semantic = page.locator("#semantic-buttons");
    const specimens = [
        ...["Primary", "Secondary", "Link", "Link danger"].map(name => ({
            button: page.getByRole("button", { name, exact: true }),
            name,
            surface: ".sample-section",
        })),
        { button: semantic.locator('[data-variant="success"]:not([data-appearance])'), name: "Solid success", surface: "#semantic-buttons" },
        { button: semantic.locator('[data-variant="danger"][data-appearance="outline"]'), name: "Outline danger", surface: "#semantic-buttons" },
        { button: semantic.locator('[data-variant="danger"][data-appearance="soft"]'), name: "Soft danger", surface: "#semantic-buttons", checkBoundary: false },
    ];

    for (const { button, name, surface, checkBoundary } of specimens) {
        const label = theme + " " + name;
        await checkButtonContrast(button, label, surface, checkBoundary);
        await button.hover();
        await checkButtonContrast(button, label + " on hover", surface, checkBoundary);
        await page.mouse.down();
        try {
            assert.ok(await button.evaluate(element => element.matches(":active")));
            await checkButtonContrast(button, label + " while pressed", surface, checkBoundary);
        } finally {
            await page.mouse.up();
            await page.mouse.move(0, 0);
        }
    }
}

async function checkComponentPages(page, theme) {
    await open(page, "/icons", theme);
    const photoAvatar = page.getByRole("img", { name: "Jamie Chen" });
    assert.ok(await photoAvatar.evaluate(image => {
        const imageBounds = image.getBoundingClientRect();
        const frameBounds = image.parentElement.getBoundingClientRect();
        return image.naturalWidth > 0
            && imageBounds.width === frameBounds.width
            && imageBounds.height === frameBounds.height
            && getComputedStyle(image).objectFit === "cover";
    }), "Avatar photo should load and fill its frame");
    const [plainIcon, softIcon] = await page.locator("#icon-appearances .atom-icon").evaluateAll(icons =>
        icons.map(icon => ({
            wrapper: icon.getBoundingClientRect().width,
            graphic: icon.querySelector("svg").getBoundingClientRect().width,
            background: getComputedStyle(icon).backgroundColor,
        })));
    assert.equal(softIcon.graphic, plainIcon.graphic, "Soft appearance should preserve the graphic size");
    assert.ok(softIcon.wrapper > plainIcon.wrapper, "Soft appearance should add space around the graphic");
    assert.notEqual(softIcon.background, plainIcon.background, "Soft appearance should add a tint");
    await page.emulateMedia({ forcedColors: "active" });
    const iconOutlines = await page.locator("#icon-appearances .atom-icon").evaluateAll(icons =>
        icons.map(icon => getComputedStyle(icon).outlineStyle));
    assert.deepEqual(iconOutlines, ["none", "solid"], "Only the soft icon should have a frame in forced colors");
    await page.emulateMedia({ forcedColors: null });
    const press = key => page.keyboard.press(key);
    const about = page.getByRole("button", { name: "About this example" });
    const aboutContent = page.locator("#identity-help");
    const menuTrigger = page.getByRole("button", { name: "Jump to example" });
    const menu = page.getByRole("navigation", { name: "Example links" });
    const archive = page.getByRole("button", { name: "Review archive action" });
    const dialog = page.getByRole("dialog", { name: "Archive this draft?" });
    const tooltipTrigger = page.getByText("Archive help", { exact: true });
    const tooltip = page.getByRole("tooltip");

    const banner = page.getByRole("banner");
    await press("Tab");
    await checkFocus(banner.getByRole("link", { name: "Atom design system" }), "Home link");
    await press("Tab");
    await checkFocus(banner.getByRole("button", { name: "Dark theme" }), "Theme toggle");
    const sideMenu = page.getByRole("navigation", { name: "Design system", exact: true });
    for (const link of await sideMenu.getByRole("link").all()) {
        await press("Tab");
        await checkFocus(link, "Side menu link: " + await link.innerText());
    }
    await press("Tab");
    await checkFocus(about, "First gallery control");
    await press("Space");
    await aboutContent.waitFor({ state: "visible" });
    await checkFocus(aboutContent, "About popover", false);
    await press("Escape");
    await aboutContent.waitFor({ state: "hidden" });
    await checkFocus(about, "About popover trigger after Escape");

    await open(page, "/navigation", theme);
    const firstBreadcrumb = page.getByRole("navigation", { name: "Example breadcrumbs" })
        .getByRole("link", { name: "Design system" });
    await firstBreadcrumb.focus();
    await checkFocus(firstBreadcrumb, "First breadcrumb");
    await press("Tab");
    await checkFocus(page.getByRole("link", { name: "Components", exact: true }), "Second breadcrumb");
    await press("Tab");
    await checkFocus(menuTrigger, "Example links trigger");
    await press("Enter");
    await press("Tab");
    await checkFocus(menu.getByRole("link", { name: "Buttons" }), "First example link");
    await press("Tab");
    await checkFocus(menu.getByRole("link", { name: "Badges" }), "Second example link");
    await press("Escape");
    await menu.waitFor({ state: "hidden" });
    await checkFocus(menuTrigger, "Example links trigger after Escape");

    await open(page, "/overlays", theme);
    await archive.focus();
    await checkFocus(archive, "Archive trigger");
    await checkButtonContrast(archive, theme + " archive trigger", ".sample-section");
    await press("Enter");
    await checkFocus(dialog.getByRole("button", { name: "Cancel" }), "Initial dialog focus");
    await press("Tab");
    const confirmation = dialog.getByRole("button", { name: "Archive" });
    await checkFocus(confirmation, "Confirmation action");
    await checkButtonContrast(confirmation, theme + " confirmation action", "dialog");
    await press("Shift+Tab");
    await checkFocus(dialog.getByRole("button", { name: "Cancel" }), "Reverse dialog tab order");
    await press("Escape");
    await dialog.waitFor({ state: "hidden" });
    await checkFocus(archive, "Archive trigger after Escape");
    await page.setViewportSize({ ...mobileViewport, width: 375 });
    await press("Tab");
    await checkFocus(tooltipTrigger, "Tooltip beside the archive trigger");
    await tooltip.waitFor({ state: "visible" });
    const fits = await tooltip.evaluate(element => {
        const bounds = element.getBoundingClientRect();
        return bounds.left >= 0 && bounds.right <= document.documentElement.clientWidth;
    });
    assert.ok(fits, `${theme} tooltip should fit within the 375px viewport`);
    await press("Shift+Tab");
    await page.setViewportSize(mobileViewport);
    await press("Enter");
    await press("Tab");
    await press("Enter");
    await page.getByText("Draft archived in this example.").waitFor();
    await checkFocus(archive, "Archive trigger after confirmation");

    await press("Tab");
    await checkFocus(tooltipTrigger, "Tooltip trigger");
    await tooltip.waitFor({ state: "visible" });
    await checkOverflow(page, `${theme} gallery with tooltip open`);
    await press("Escape");
    await tooltip.waitFor({ state: "hidden" });
    await checkFocus(tooltipTrigger, "Tooltip trigger after Escape");

    await open(page, "/loading-and-status", theme);
    const spinner = page.locator('#loading .atom-spinner[data-size="lg"]');
    const smallSpinner = page.locator('#loading .atom-spinner[data-size="sm"]');
    assert.equal(await smallSpinner.evaluate(element => getComputedStyle(element).inlineSize), "16px");
    const animation = () => spinner.evaluate(element => getComputedStyle(element).animationName);
    await page.emulateMedia({ reducedMotion: "no-preference" });
    assert.notEqual(await animation(), "none", "Spinner should animate with motion enabled");
    await page.emulateMedia({ reducedMotion: "reduce" });
    assert.equal(await animation(), "none", "Spinner should respect reduced motion");
    await page.emulateMedia({ reducedMotion: null });
    await page.emulateMedia({ forcedColors: "active" });
    assert.ok(await spinner.evaluate(element => {
        const { borderRightColor, borderTopColor } = getComputedStyle(element);
        return borderRightColor === "rgba(0, 0, 0, 0)" && borderTopColor !== borderRightColor;
    }), "Spinner should retain its open edge in forced colors");
    await page.emulateMedia({ forcedColors: null });
}

async function checkPrimitives(page, theme) {
    await open(page, "/primitives", theme);
    const navbarExample = page.getByRole("region", { name: "Scrollable navbar example" });
    const navbarGeometry = await navbarExample.evaluate(region => {
        const navbar = region.querySelector(".atom-navbar");
        const initialOffset = navbar.getBoundingClientRect().top - region.getBoundingClientRect().top;
        region.scrollTop = region.scrollHeight;
        return {
            initialOffset,
            finalOffset: navbar.getBoundingClientRect().top - region.getBoundingClientRect().top,
            scrollTop: region.scrollTop,
            navbarWidth: navbar.offsetWidth,
            regionWidth: region.clientWidth,
        };
    });
    assert.ok(navbarGeometry.scrollTop > 0, "Navbar example should scroll");
    assert.equal(navbarGeometry.finalOffset, navbarGeometry.initialOffset, "Sticky navbar should stay at the top");
    assert.equal(navbarGeometry.navbarWidth, navbarGeometry.regionWidth, "Full navbar should span its container");

    const code = page.getByRole("region", { name: "JSON source" });
    await page.locator("#code-block").getByRole("button", { name: "Copy" }).focus();
    await page.keyboard.press("Tab");
    await checkFocus(code, "Scrollable code");
    await page.keyboard.press("ArrowRight");
    await page.waitForFunction(() => document.getElementById("code-example").parentElement.scrollLeft > 0);

    const queueSummary = page.locator(".atom-details > summary").getByText("Queue diagnostics");
    await queueSummary.press("Enter");
    await checkFocus(queueSummary, "Grouped disclosure summary");
    assert.deepEqual(await page.locator('details[name="diagnostic-details"][open] > summary')
        .allTextContents(), ["Queue diagnostics"]);

    await open(page, "/tabs", theme);
    const preview = page.getByRole("group", { name: "API response tabs preview" });
    const currentTab = preview.locator('[aria-current="true"]');
    assert.equal(await currentTab.innerText(), "Body");
    assert.ok(await currentTab.evaluate(element => {
        const style = getComputedStyle(element);
        return style.borderBlockEndColor === style.color && parseFloat(style.borderBlockEndWidth) > 0;
    }), "Current tab should show its underline");
    assert.equal(await preview.getByRole("button").count(), 0);
    assert.equal(await page.locator(".atom-tabs__panel").count(), 1);
    const responseBody = page.getByRole("region", { name: "JSON response body" });
    await responseBody.focus();
    await checkFocus(responseBody, "Scrollable JSON response body");
    await page.keyboard.press("ArrowRight");
    await page.waitForFunction(() => document.querySelector(".atom-tabs__panel pre").scrollLeft > 0);
    await page.emulateMedia({ forcedColors: "active" });
    const disabledTab = preview.locator('[aria-disabled="true"]');
    assert.ok(await disabledTab.evaluate(element => {
        const style = getComputedStyle(element);
        return style.opacity === "1" && style.color !== getComputedStyle(element.previousElementSibling).color;
    }), "Disabled tab should use a distinct system color at full opacity");
    await page.emulateMedia({ forcedColors: null });

    await open(page, "/table", theme);
    await page.emulateMedia({ forcedColors: "active" });
    for (const [direction, edge] of [["ascending", "End"], ["descending", "Start"]]) {
        const indicator = page.locator(`[aria-sort="${direction}"] .atom-table__sort-indicator`);
        assert.equal(await indicator.evaluate((element, edge) =>
            getComputedStyle(element)[`borderBlock${edge}Width`], edge), "6px");
        assert.ok(await indicator.evaluate((element, edge) => {
            const style = getComputedStyle(element);
            return style[`borderBlock${edge}Color`] === style.color
                && style.borderInlineStartColor === "rgba(0, 0, 0, 0)"
                && style.borderInlineEndColor === "rgba(0, 0, 0, 0)";
        }, edge), `${direction} arrow should retain its filled edge and transparent sides in forced colors`);
    }
    await page.emulateMedia({ forcedColors: null });
    const scrollRegion = page.getByRole("region", { name: "Scrollable service checks" });
    const serviceTable = scrollRegion.getByRole("table", { name: "Latest service checks" });
    assert.equal(await serviceTable.getByRole("columnheader").count(), 4);
    assert.equal(await serviceTable.getByRole("rowheader").count(), 3);
    assert.equal(await serviceTable.locator("tfoot td[data-align]").evaluate(cell =>
        getComputedStyle(cell).textAlign), "end");
    assert.equal(await serviceTable.locator("tfoot td[data-align]").evaluate(cell =>
        getComputedStyle(cell).fontVariantNumeric), "tabular-nums");
    await scrollRegion.focus();
    await checkFocus(scrollRegion, "Scrollable table region");
    await page.keyboard.press("ArrowRight");
    await page.waitForFunction(() => document.querySelector(".atom-table-wrap[role=region]").scrollLeft > 0);
    await checkOverflow(page, theme + " table after keyboard scrolling");

    await open(page, "/pagination", theme);
    const pagination = page.getByRole("group", { name: "First page preview" });
    assert.equal(await pagination.locator('.atom-pagination__item.is-active[aria-current="page"]').innerText(), "1");
    assert.equal(await pagination.locator('.atom-pagination__item.is-disabled[aria-disabled="true"]').innerText(), "Previous");
    assert.equal(await pagination.getByRole("button").count(), 0);
    assert.equal(await pagination.getByRole("link").count(), 0);
    const lastPage = page.getByRole("group", { name: "Last page preview" });
    assert.equal(await lastPage.locator('[aria-current="page"]').innerText(), "3");
    assert.equal(await lastPage.locator('[aria-disabled="true"]').innerText(), "Next");
    await page.emulateMedia({ forcedColors: "active" });
    const truncated = page.getByRole("group", { name: "Truncated pagination preview" });
    assert.equal(await truncated.locator('[aria-current="page"]').evaluate(element =>
        getComputedStyle(element).textDecorationLine), "underline");
    assert.ok(await lastPage.locator('[aria-disabled="true"]').evaluate(element =>
        getComputedStyle(element).color !== getComputedStyle(element.previousElementSibling).color));
    await page.emulateMedia({ forcedColors: null });
}

async function checkFormFields(page, theme) {
    await open(page, "/form-fields", theme);
    const development = page.getByRole("radio", { name: "Development" });
    const staging = page.getByRole("radio", { name: "Staging" });
    await development.press("ArrowRight");
    assert.ok(await staging.isChecked(), "ArrowRight should skip the disabled radio and select Staging");
    await checkFocus(staging, "Staging radio");

    const timestamps = page.getByRole("switch", { name: "Show timestamps" });
    await timestamps.press("Space");
    assert.equal(await timestamps.isChecked(), false, "Space should turn the switch off");
    await checkFocus(timestamps, "Show timestamps switch");
    await page.emulateMedia({ forcedColors: "active" });
    await timestamps.press("Space");
    assert.ok(await timestamps.isChecked(), "Space should also toggle the switch in forced colors");
    const auditLogging = page.getByRole("switch", { name: "Enable audit logging" });
    assert.ok(await auditLogging.isDisabled());
    assert.deepEqual(await auditLogging.evaluate(element => {
        const style = getComputedStyle(element);
        return [style.appearance, style.opacity, getComputedStyle(element, "::before").content];
    }), ["auto", "1", "none"], "Disabled switch should use its native appearance in forced colors");
    const invalidSelect = page.locator("#field-1-error");
    assert.equal(await invalidSelect.evaluate(element => getComputedStyle(element).borderTopStyle), "dashed");
    assert.equal(await page.locator("#field-1-example").evaluate(element =>
        getComputedStyle(element).borderTopStyle), "solid");
    await page.emulateMedia({ forcedColors: null });
    const errorLink = page.getByRole("link", { name: "Choose an environment", exact: true });
    const invalidBorder = () => invalidSelect.evaluate(element => getComputedStyle(element).borderTopColor);
    const restingErrorBorder = await invalidBorder();
    await errorLink.press("Enter");
    await checkFocus(invalidSelect, "Environment field after following the error link");
    assert.equal(await invalidBorder(), restingErrorBorder, "Focused invalid field should keep its error border");
    assert.equal(await invalidSelect.getAttribute("aria-invalid"), "true");

    await page.getByRole("button", { name: "Check project name" }).press("Enter");
    const requiredProject = page.locator("#required-project");
    await checkFocus(requiredProject, "Required project field after validation");
    assert.ok(await requiredProject.evaluate(element => element.matches(":user-invalid")));
    assert.equal(await requiredProject.evaluate(element =>
        getComputedStyle(element).borderTopColor), restingErrorBorder);

    const attachment = page.getByLabel("Attachment");
    await attachment.setInputFiles({
        name: "example.log",
        mimeType: "text/plain",
        buffer: Buffer.from("Example log"),
    });
    assert.equal(await attachment.evaluate(input => input.files[0]?.name), "example.log");

    const filter = page.getByRole("textbox", { name: "Filter logs" });
    const fieldBorder = () => filter.evaluate(input =>
        getComputedStyle(input.closest(".atom-field-control")).borderTopColor);
    const restingBorder = await fieldBorder();
    assert.ok(await page.getByLabel("Upload unavailable").isDisabled());
    await attachment.press("Tab");
    await checkFocus(filter, "Filter field after tabbing past the disabled file picker");
    await filter.fill("warning");
    const focusedBorder = await fieldBorder();
    assert.notEqual(focusedBorder, restingBorder, "Grouped field border should change on focus");
    await page.keyboard.press("Tab");
    const clear = page.getByRole("button", { name: "Clear", exact: true });
    await checkFocus(clear, "Filter Clear action");
    assert.equal(await fieldBorder(), focusedBorder, "Grouped field border should stay accented on Clear");
    await page.keyboard.press("Enter");
    assert.equal(await filter.inputValue(), "", "Clear should reset the filter");
    await checkFocus(clear, "Filter Clear action after reset");

    const controlFits = await filter.evaluate(input => {
        const control = input.closest(".atom-field-control");
        return control.scrollWidth <= control.clientWidth
            && control.getBoundingClientRect().width <= control.parentElement.clientWidth;
    });
    assert.ok(controlFits, "The filter control should fit inside its own panel");
    await checkOverflow(page, theme + " form fields after selecting a file");
}

async function checkTheme(browser, theme) {
    const page = await browser.newPage({
        baseURL,
        colorScheme: theme,
        viewport: mobileViewport,
    });
    page.setDefaultTimeout(6000);
    const errors = [];
    page.on("pageerror", error => errors.push(error.message));
    try {
        await open(page, "/", theme);
        await page.getByRole("heading", { name: "Atom Design System", exact: true }).waitFor();
        const indexLinks = await page.getByRole("main").getByRole("link").evaluateAll(links => links
            .map(link => new URL(link.href))
            .filter(url => url.origin === location.origin)
            .map(url => ({ route: url.pathname + url.search, fragment: decodeURIComponent(url.hash.slice(1)) })));
        assert.ok(indexLinks.length, "Component index must link to gallery examples");
        for (const link of indexLinks) {
            assert.ok(routes.includes(link.route), `${link.route} from the Component index must be in the route check`);
        }

        for (const route of routes) {
            await open(page, route, theme);
            const structure = await page.getByRole("main").evaluate(main => ({
                sections: main.querySelectorAll(":scope > .sample-section > header > h2").length,
                misplacedRows: [...main.querySelectorAll(".sample-row")].filter(row =>
                    !row.matches(".sample-section > .specimen-row > .sample-row, .sample-section > .specimen-row > form > .sample-row")).length,
            }));
            assert.ok(structure.sections, route + " should have a top-level SampleSection");
            assert.equal(structure.misplacedRows, 0, route + " should nest SampleRows within SampleSections");
            if (route === "/buttons") {
                const actions = page.locator("#form-example form > #form-actions");
                assert.equal(await actions.getByRole("heading").count(), 0, "Untitled SampleRow should omit its heading");
                assert.deepEqual(await actions.getByRole("button").allTextContents(), ["Save", "Cancel"]);
                const title = page.getByLabel("Example title");
                await title.fill("Edited article");
                await actions.getByRole("button", { name: "Cancel" }).press("Enter");
                assert.equal(await title.inputValue(), "Draft article", "Cancel should restore the initial title");
                await title.fill("Revised article");
                await Promise.all([
                    page.waitForURL(url => url.pathname === "/buttons"
                        && url.searchParams.get("title") === "Revised article"
                        && url.hash === "#form-example"),
                    actions.getByRole("button", { name: "Save" }).press("Enter"),
                ]);
                await checkButtonStates(page, theme);
                await page.emulateMedia({ forcedColors: "active" });
                const disabledLink = page.getByText("Disabled link", { exact: true });
                assert.equal(await disabledLink.getAttribute("href"), null);
                assert.ok(await disabledLink.evaluate(element => {
                    const style = getComputedStyle(element);
                    const enabledStyle = getComputedStyle(element.previousElementSibling);
                    return style.color === style.borderTopColor && style.color !== enabledStyle.color;
                }), "Disabled button link should have a distinct system color");
                await page.emulateMedia({ forcedColors: null });
                const group = page.getByRole("group", { name: "Change view" });
                const selectedView = group.getByRole("button", { name: "List", pressed: true });
                await selectedView.press("Tab");
                const nextView = group.getByRole("button", { name: "Table", pressed: false });
                await checkFocus(nextView, "View button beside the selected view");
                const stackingOrder = button => button.evaluate(element => Number(getComputedStyle(element).zIndex));
                assert.ok(await stackingOrder(nextView) > await stackingOrder(selectedView),
                    "Keyboard focus should render above the selected button’s seam");
                assert.ok(await group.evaluate(element => {
                    const parent = document.createElement("div");
                    parent.style.inlineSize = "180px";
                    const sample = element.cloneNode(true);
                    sample.firstElementChild.lastChild.textContent = "DocumentationRevisions";
                    parent.append(sample);
                    element.after(parent);
                    try {
                        const icon = sample.querySelector(".atom-icon");
                        return sample.scrollWidth <= parent.clientWidth
                            && icon.getBoundingClientRect().width === parseFloat(getComputedStyle(sample.firstElementChild).fontSize);
                    } finally {
                        parent.remove();
                    }
                }), `${theme} narrow button group should fit without shrinking its icon`);
            }
            if (route === "/badges") {
                const heights = await page.locator("#badge-sizes .atom-badge").evaluateAll(badges =>
                    badges.map(badge => badge.getBoundingClientRect().height));
                assert.deepEqual(heights, [16, 20, 24, 28, 32], `${theme} badge size scale`);
                const groups = page.locator(".atom-badge-group");
                assert.equal(await groups.count(), 2);
                for (const group of await groups.all()) {
                    assert.ok(await group.evaluate(element => {
                        const [first, last] = element.children;
                        for (const direction of ["ltr", "rtl"]) {
                            element.dir = direction;
                            const firstStyle = getComputedStyle(first);
                            const lastStyle = getComputedStyle(last);
                            if (firstStyle.borderStartEndRadius !== "0px"
                                || lastStyle.borderStartStartRadius !== "0px"
                                || firstStyle.borderStartStartRadius === "0px"
                                || lastStyle.borderStartEndRadius === "0px"
                                || lastStyle.marginInlineStart !== "-1px") {
                                element.removeAttribute("dir");
                                return false;
                            }
                        }
                        element.removeAttribute("dir");
                        return true;
                    }), `${theme} badge group should retain its outer corners and join its inner edges`);
                }
            }
            await checkOverflow(page, `${theme} ${route} at ${mobileViewport.width}px`);
            await page.setViewportSize(desktopViewport);
            await checkOverflow(page, `${theme} ${route} at ${desktopViewport.width}px`);
            await page.setViewportSize(mobileViewport);
            for (const { fragment } of indexLinks.filter(link => link.route === route && link.fragment)) {
                const targets = await page.evaluate(id => document.querySelectorAll("#" + CSS.escape(id)).length, fragment);
                assert.equal(targets, 1, `Component index link ${route}#${fragment} should have one target`);
            }
        }
        await checkComponentPages(page, theme);
        await checkPrimitives(page, theme);
        await open(page, "/cards", theme);
        const statCardRows = () => page.locator("#data .atom-grid > .atom-panel").evaluateAll(cards =>
            new Set(cards.map(card => card.offsetTop)).size);
        assert.equal(await statCardRows(), 3, "Stat cards should stack on mobile");
        await page.setViewportSize(desktopViewport);
        assert.equal(await statCardRows(), 1, "Stat cards should share a row on desktop");
        await page.setViewportSize(mobileViewport);
        const cardShadows = await page.locator("#card-variants .atom-card").evaluateAll(cards =>
            cards.map(card => getComputedStyle(card).boxShadow));
        assert.equal(cardShadows[0], "none", "Flat card should have no shadow");
        assert.equal(new Set(cardShadows).size, 3, "Card elevations should have three distinct shadow levels");
        const statCard = page.getByRole("link", { name: /Requests today/ });
        const statLabel = statCard.getByRole("heading", { name: "Requests today" });
        await statCard.focus();
        await checkFocus(statCard, "Linked stat card");
        assert.equal(await statLabel.evaluate(element => getComputedStyle(element).textDecorationLine), "underline");
        await Promise.all([
            page.waitForURL(new URL("/table", baseURL).href),
            statCard.press("Enter"),
        ]);
        await checkFormFields(page, theme);
        const otherTheme = theme === "light" ? "dark" : "light";
        await page.getByRole("button", { name: "Dark theme" }).press("Enter");
        await open(page, "/icons", otherTheme);
        const themeToggle = page.getByRole("button", { name: "Dark theme" });
        assert.equal(await themeToggle.evaluate(button => getComputedStyle(button).boxShadow !== "none"),
            otherTheme === "dark", "Theme toggle should show its pressed state");
        assert.equal(await themeToggle.getAttribute("aria-pressed"),
            String(otherTheme === "dark"), "Theme toggle should reflect the saved theme");
        const home = page.getByRole("banner").getByRole("link", { name: "Atom design system", exact: true });
        assert.equal(await home.getAttribute("aria-current"), null);
        await Promise.all([page.waitForURL(new URL("/", baseURL).href), home.press("Enter")]);
        assert.equal(await home.getAttribute("aria-current"), "page");
        await page.getByRole("heading", { name: "Atom Design System", exact: true }).waitFor();
        assert.deepEqual(errors, [], "Browser script errors");
        console.log(`${theme}: ${routes.length} routes, mobile and desktop fit, keyboard controls, focus restoration, and theme persistence`);
    } finally {
        await page.close();
    }
}

async function main() {
    const browser = await chromium.launch({ channel: "msedge" });
    try {
        for (const theme of ["light", "dark"]) await checkTheme(browser, theme);
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
