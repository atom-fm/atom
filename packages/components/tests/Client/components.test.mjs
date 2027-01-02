import assert from "node:assert/strict";
import { createServer } from "node:http";
import { readFile } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import { extname, resolve, sep } from "node:path";

const { chromium } = await import(process.env.ATOM_PLAYWRIGHT_MODULE || "playwright");
const root = fileURLToPath(new URL("../../", import.meta.url));
const server = createServer(async (request, response) => {
    try {
        const path = resolve(root, `.${new URL(request.url, "http://localhost").pathname}`);
        if (!path.startsWith(root.endsWith(sep) ? root : root + sep)) throw new Error("Invalid path");
        const contentTypes = { ".js": "application/javascript", ".css": "text/css" };
        response.setHeader("Content-Type", contentTypes[extname(path)] ?? "text/html");
        response.end(await readFile(path));
    } catch {
        response.writeHead(404).end();
    }
});
await new Promise(resolve => server.listen(0, "127.0.0.1", resolve));
const browser = await chromium.launch({
    headless: true,
    ...(process.env.ATOM_BROWSER_PATH ? { executablePath: process.env.ATOM_BROWSER_PATH } : {}),
});

try {
    const page = await browser.newPage();
    const errors = [];
    page.on("pageerror", error => errors.push(error.message));
    await page.goto(`http://127.0.0.1:${server.address().port}/tests/Client/fixtures/components-demo.html`);
    await page.waitForFunction(() => customElements.get("atom-lookup"));
    const input = page.locator("[data-search]");
    await input.fill("Bir");
    await page.waitForFunction(() => document.querySelector('[role="option"]')?.textContent.trim() === "Birch & Co.");
    assert.equal(await input.inputValue(), "Bir");
    assert.equal(await input.evaluate(node => node === document.activeElement), true);
    await input.press("Enter");
    assert.equal(await page.locator('input[name="customer"]').inputValue(), "2");
    assert.equal(await input.inputValue(), "Birch & Co.");

    await page.getByRole("button", { name: "Read form values" }).click();
    assert.equal(JSON.parse(await page.locator("#output").textContent()).customer, "2");
    await page.getByRole("button", { name: "Reset", exact: true }).click();
    await page.waitForFunction(() => document.querySelector('input[name="customer"]').value === "1");
    assert.equal(await input.inputValue(), "Aster Studio");

    // Deferred providers that ignore abort still cannot overwrite newer results.
    await page.evaluate(() => {
        const lookup = document.querySelector("atom-lookup");
        window.pending = [];
        lookup.search = query => new Promise(resolve => pending.push({ query, resolve }));
    });
    await input.fill("old");
    await page.waitForFunction(() => pending.some(item => item.query === "old"));
    await input.fill("new");
    await page.waitForFunction(() => pending.some(item => item.query === "new"));
    await page.evaluate(() => pending.find(item => item.query === "new").resolve([{ value: "new", label: "New result" }]));
    await page.waitForFunction(() => document.querySelector('[role="option"]')?.textContent.trim() === "New result");
    await page.evaluate(() => pending.find(item => item.query === "old").resolve([{ value: "old", label: "Old result" }]));
    await page.waitForTimeout(30);
    assert.equal((await page.locator('[role="option"]').textContent()).trim(), "New result");
    await input.press("Escape");
    assert.equal(await input.getAttribute("aria-expanded"), "false");

    await page.evaluate(() => {
        document.querySelector("atom-lookup").search = async () => { throw new Error("Unavailable"); };
    });
    await input.fill("failure");
    await page.waitForFunction(() => document.querySelector("atom-lookup [role=status]").textContent === "Unable to load results.");
    await page.evaluate(() => { document.querySelector("atom-lookup").search = async () => []; });
    await page.waitForFunction(() => document.querySelector("atom-lookup [role=status]").textContent === "No results.");
    await page.evaluate(() => { document.querySelector("atom-lookup").disabled = true; });
    assert.equal(await input.isDisabled(), true);
    assert.equal(await page.evaluate(() => new FormData(document.querySelector("form")).has("customer")), false);
    await page.evaluate(() => { document.querySelector("atom-lookup").disabled = false; });

    await page.evaluate(() => {
        const picker = document.querySelector("atom-datepicker");
        picker.value = "2026-02-28";
        picker.setAttribute("min", "2026-02-02");
        picker.setAttribute("max", "2026-03-05");
    });
    await page.locator("[data-toggle]").click();
    assert.equal(await page.locator('[data-date="2026-02-01"]').isDisabled(), true);
    assert.equal(await page.locator("[data-date]").count(), 28);
    await page.locator('[data-date="2026-02-28"]').press("ArrowRight");
    await page.waitForFunction(() => document.activeElement?.dataset.date === "2026-03-01");
    await page.keyboard.press("Enter");
    assert.equal(await page.locator('input[name="appointment"]').inputValue(), "2026-03-01");
    assert.equal(await page.locator("[data-toggle]").evaluate(node => node === document.activeElement), true);
    await page.locator('[type="reset"]').click();
    await page.waitForFunction(() => document.querySelector("atom-datepicker").value === "");

    const core = await page.evaluate(async () => {
        const { Component, html } = await import("/src/Resources/atom-component.js");
        class TestCounter extends Component {
            state = { count: 0 };
            connects = 0;
            renders = 0;
            connect() {
                this.connects++;
                this.on("click", "button", () => this.setState(state => ({ count: state.count + 1 })));
            }
            rendered() { this.renders++; }
            render() {
                return html`<button>${this.state.count}</button><div title=${'" onmouseover="alert(1)'}>
                    ${[html`<span>${"<img src=x onerror=alert(1)>"}</span>`, null]}</div>`;
            }
        }
        customElements.define("test-counter", TestCounter);
        const counter = document.createElement("test-counter");
        document.body.append(counter);
        counter.setState({ count: 1 });
        counter.setState({ count: 2 });
        await Promise.resolve();
        const batched = counter.renders === 2;
        const escaped = !counter.querySelector("img") && !counter.querySelector("[onmouseover]");
        counter.remove();
        document.body.append(counter);
        counter.querySelector("button").click();
        await Promise.resolve();
        const reconnect = counter.state.count === 3 && counter.connects === 2;
        class Parent extends Component {
            render() { return html`<test-counter id="nested"></test-counter><button>Parent</button>`; }
        }
        customElements.define("test-parent", Parent);
        const parent = document.createElement("test-parent");
        document.body.append(parent);
        const nested = parent.querySelector("test-counter");
        nested.setState({ count: 7 });
        await Promise.resolve();
        parent.update();
        const isolated = nested.querySelector("button").textContent === "7";
        let parentClicks = 0;
        parent.on("click", "button", () => parentClicks++);
        nested.querySelector("button").click();
        return { batched, escaped, reconnect, isolated, parentClicks };
    });
    assert.deepEqual(core, { batched: true, escaped: true, reconnect: true, isolated: true, parentClicks: 0 });
    await page.addScriptTag({ url: "/vendor/atom-fm/client/resources/atom.js" });
    await page.addScriptTag({ url: "/vendor/atom-fm/client/resources/atom-morphdom.js" });
    const preserved = await page.evaluate(async () => {
        const parent = document.querySelector("test-parent");
        const nested = parent.querySelector("test-counter");
        const button = nested.querySelector("button");
        const target = document.createElement("div");
        target.innerHTML = '<test-counter id="nested" title="Updated by server"></test-counter><button>Updated</button>';
        Atom.update(parent, target);
        await Promise.resolve();
        return nested.querySelector("button") === button && nested.getAttribute("title") === "Updated by server";
    });
    assert.equal(preserved, true);

    const form = page.locator("form").first();
    await page.evaluate(() => {
        const lookup = document.querySelector("atom-lookup");
        lookup.search = null;
    });
    await input.fill("Bir");
    await page.getByRole("option", { name: "Birch & Co." }).waitFor();
    await input.press("Enter");
    const lookupAfterUpdate = await form.evaluate(form => {
        const lookup = form.querySelector("atom-lookup");
        const input = lookup.querySelector("[data-search]");
        input.setSelectionRange(1, 4);
        const incoming = form.cloneNode(true);
        incoming.querySelector("atom-lookup").setAttribute("aria-describedby", "customer-help");
        Atom.update(form, incoming);
        return {
            sameInput: input === lookup.querySelector("[data-search]"),
            focused: input === document.activeElement,
            selection: [input.selectionStart, input.selectionEnd],
            value: new FormData(form).get("customer"),
        };
    });
    assert.deepEqual(lookupAfterUpdate, { sameInput: true, focused: true, selection: [1, 4], value: "2" });
    assert.equal(await input.getAttribute("aria-describedby"), "customer-help");

    await page.evaluate(() => {
        const fixtures = document.createElement("div");
        fixtures.innerHTML = `
            <form id="number-fixture">
                <atom-number-input>
                    <button type="button" data-bs-number-input-action="decrement">Decrease</button>
                    <input type="number" aria-label="Quantity" value="1" min="0" max="2" step="0.5">
                    <button type="button" data-bs-number-input-action="increment">Increase</button>
                </atom-number-input>
                <button type="reset">Reset quantity</button>
            </form>
            <atom-nav-overflow style="display:block;width:320px">
                <nav style="display:flex;white-space:nowrap">
                    <a style="flex:0 0 100px" href="#overview">Overview</a>
                    <a style="flex:0 0 100px" href="#reports">Reports</a>
                    <a style="flex:0 0 100px" href="#settings">Settings</a>
                    <button type="button" style="flex:0 0 70px" popovertarget="overflow-fixture" hidden>More</button>
                    <div id="overflow-fixture" popover>
                        <a href="#overview">Overview</a><a href="#reports">Reports</a><a href="#settings">Settings</a>
                    </div>
                </nav>
            </atom-nav-overflow>
            <input type="password" id="strength-fixture" aria-label="Sample password">
            <atom-password-strength data-atom-strength-target="strength-fixture" data-atom-strength-hint="Try a sample">
                <span class="strength"><span class="strength-segment"></span><span class="strength-segment"></span><span class="strength-segment"></span><span class="strength-segment"></span></span>
                <div class="strength-text" role="status">Try a sample</div>
            </atom-password-strength>
            <atom-scroll-spy>
                <nav aria-label="Sections">
                    <a href="#section-first" data-atom-spy-target="section-first">First</a>
                    <a href="#section-second" data-atom-spy-target="section-second">Second</a>
                </nav>
                <div data-atom-spy-body style="height:120px;overflow:auto">
                    <section id="section-first" style="height:120px">First</section>
                    <section id="section-second" style="height:120px">Second</section>
                </div>
            </atom-scroll-spy>
            <button type="button" data-atom-switch-icon aria-pressed="false">Favorite</button>
            <button type="button" id="open-overlay">Open preview</button>`;
        document.body.append(fixtures);
    });

    const number = page.getByRole("spinbutton", { name: "Quantity" });
    const increase = page.getByRole("button", { name: "Increase", exact: true });
    await increase.press("Enter");
    assert.equal(await number.inputValue(), "1.5");
    await increase.click();
    assert.equal(await number.inputValue(), "2");
    assert.equal(await increase.isDisabled(), true);
    await page.getByRole("button", { name: "Reset quantity" }).click();
    await page.waitForFunction(() => !document.querySelector('atom-number-input [data-bs-number-input-action="increment"]').disabled);
    assert.equal(await number.inputValue(), "1");

    const overflow = page.locator("atom-nav-overflow");
    const more = overflow.getByRole("button", { name: "More", exact: true, includeHidden: true });
    await more.waitFor({ state: "hidden" });
    await overflow.evaluate(element => { element.style.width = "220px"; });
    await more.waitFor();
    await more.press("Enter");
    const overflowMenu = overflow.locator(":popover-open");
    assert.deepEqual(await overflowMenu.getByRole("link").allTextContents(), ["Reports", "Settings"]);
    await overflowMenu.evaluate(menu => { menu.firstElementChild.hidden = false; });
    await page.waitForFunction(() => document.querySelector("#overflow-fixture").firstElementChild.hidden);
    assert.deepEqual(await overflowMenu.getByRole("link").allTextContents(), ["Reports", "Settings"]);
    await overflow.locator("nav > a").last().evaluate(link => link.setAttribute("data-atom-nav-keep", ""));
    await page.waitForFunction(() => !document.querySelector('atom-nav-overflow nav > a[href="#settings"]').hidden);
    assert.deepEqual(await overflowMenu.getByRole("link").allTextContents(), ["Overview", "Reports"]);
    await overflowMenu.getByRole("link", { name: "Reports" }).focus();
    await overflow.evaluate(element => { element.style.width = "320px"; });
    await more.waitFor({ state: "hidden" });
    assert.equal(await overflowMenu.count(), 0);
    assert.equal(await overflow.locator('nav > a[href="#reports"]').evaluate(link => link === document.activeElement), true);

    const strength = page.locator("atom-password-strength");
    await page.getByLabel("Sample password").fill("abcdefghijklmnop");
    assert.equal(await strength.locator(".strength-segment.active").count(), 1);
    await page.getByLabel("Sample password").fill("demo-river-sky-planet-53");
    assert.equal(await strength.locator(".strength-segment.active").count(), 4);
    await strength.locator(".strength-text").evaluate(status => { status.textContent = "Try a sample"; });
    await page.waitForFunction(() => document.querySelector(".strength-text").textContent === "Estimated strength: strong");
    await page.getByLabel("Sample password").fill("");
    assert.equal(await strength.locator(".strength-text").textContent(), "Try a sample");

    const sections = page.getByRole("navigation", { name: "Sections", exact: true });
    assert.equal(await sections.locator('[aria-current="location"]').textContent(), "First");
    await sections.getByRole("link", { name: "Second" }).press("Enter");
    await sections.locator('a[aria-current="location"]').filter({ hasText: "Second" }).waitFor();
    const favorite = page.getByRole("button", { name: "Favorite" });
    await favorite.press("Space");
    assert.equal(await favorite.getAttribute("aria-pressed"), "true");

    await page.evaluate(() => {
        const opener = document.querySelector("#open-overlay");
        opener.onclick = () => {
            const backdrop = document.createElement("div");
            backdrop.className = "atom-dialog-backdrop";
            backdrop.innerHTML = `<section role="dialog" aria-modal="true" aria-label="Preview" tabindex="-1">
                <button data-atom-overlay-close>Close preview</button><button>Confirm preview</button>
            </section>`;
            backdrop.querySelector("[data-atom-overlay-close]").onclick = () => backdrop.remove();
            opener.after(backdrop);
        };
    });
    const opener = page.getByRole("button", { name: "Open preview" });
    await opener.press("Enter");
    const preview = page.getByRole("dialog", { name: "Preview" });
    await page.waitForFunction(() => document.activeElement.textContent === "Close preview");
    await page.keyboard.press("Shift+Tab");
    assert.equal(await preview.getByRole("button", { name: "Confirm preview" }).evaluate(el => el === document.activeElement), true);
    await page.keyboard.press("Tab");
    assert.equal(await preview.getByRole("button", { name: "Close preview" }).evaluate(el => el === document.activeElement), true);
    await page.keyboard.press("Escape");
    await preview.waitFor({ state: "detached" });
    assert.equal(await opener.evaluate(el => el === document.activeElement), true);

    assert.deepEqual(errors, []);
    if (process.env.ATOM_SCREENSHOT) await page.screenshot({ path: process.env.ATOM_SCREENSHOT, fullPage: true });
    console.log("PASS: lookup, date picker, custom element lifecycle, number input, responsive navigation, strength, scroll spy, switch icons, and overlay focus.");
    const dialogPage = await browser.newPage({ viewport: { width: 375, height: 450 }, reducedMotion: "reduce" });
    await dialogPage.goto(`http://127.0.0.1:${server.address().port}/tests/Client/fixtures/components-demo.html`);
    await dialogPage.addStyleTag({ url: "/src/Resources/atom.css" });
    await dialogPage.evaluate(() => {
        document.body.innerHTML = `<div class="atom-dialog-backdrop modal">
            <section class="atom-dialog modal-content" role="dialog" aria-label="Edit details">
                <header class="modal-header">Edit details</header>
                <div class="modal-body">
                    <form id="editor" style="min-height: 900px"><input name="name" value="Birch"></form>
                </div>
                <footer class="modal-footer"><button type="submit" form="editor">Save</button></footer>
            </section>
        </div>`;
        document.querySelector("#editor").addEventListener("submit", event => {
            event.preventDefault();
            document.body.dataset.saved = new FormData(event.currentTarget).get("name");
        });
    });
    const header = dialogPage.locator(".modal-header");
    const footer = dialogPage.locator(".modal-footer");
    const headerBefore = await header.boundingBox();
    const footerBefore = await footer.boundingBox();
    assert.ok(headerBefore.y >= 0);
    assert.ok(footerBefore.y + footerBefore.height <= 450);
    const scrollTop = await dialogPage.locator(".modal-body").evaluate(body => {
        body.scrollTop = 300;
        return body.scrollTop;
    });
    assert.equal(scrollTop, 300);
    assert.deepEqual(await header.boundingBox(), headerBefore);
    assert.deepEqual(await footer.boundingBox(), footerBefore);
    await dialogPage.getByRole("button", { name: "Save" }).click();
    assert.equal(await dialogPage.locator("body").getAttribute("data-saved"), "Birch");
} finally {
    await browser.close();
    await new Promise(resolve => server.close(resolve));
}
