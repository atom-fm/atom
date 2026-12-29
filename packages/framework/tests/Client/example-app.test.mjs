import assert from "node:assert/strict";
const { chromium } = await import(process.env.ATOM_PLAYWRIGHT_MODULE || "playwright");
const base = process.argv[2] || process.env.SLIM_CLIENT_URL || "http://127.0.0.1:8030";
const browser = await chromium.launch({
    ...(process.env.ATOM_BROWSER_PATH ? { executablePath: process.env.ATOM_BROWSER_PATH } : {}),
});

try {
    const page = await browser.newPage();
    page.setDefaultTimeout(5000);
    const verifyMorphdom = process.argv.includes("--morphdom");
    async function markDocument() {
        await page.evaluate(verify => {
            window.navigationMarker = true;
            if (!verify) return;
            const original = window.morphdom;
            const root = document.querySelector("[atom\\:update-root]");
            if (!root || typeof original !== "function") throw new Error("Missing MorphDOM or update root");
            window.morphCount = 0;
            window.morphdom = function (current, ...args) {
                const result = original.call(this, current, ...args);
                if (current === root && root.isConnected) window.morphCount++;
                return result;
            };
        }, verifyMorphdom);
    }
    async function checkUpdate(count) {
        assert.equal(await page.evaluate(() => window.navigationMarker), true);
        if (verifyMorphdom) assert.equal(await page.evaluate(() => window.morphCount), count);
    }
    async function check(path, title) {
        await page.getByRole("heading", { name: title, exact: true }).waitFor();
        assert.equal(page.url(), new URL(path, base).href);
        assert.equal(await page.title(), title);
    }

    assert.equal((await page.goto(base)).status(), 200);
    await check("/", "Field notes");
    await markDocument();
    const tips = page.locator("#note-help");
    const showTips = page.getByRole("button", { name: "Writing tips" });
    assert.equal(await tips.isHidden(), true);
    await showTips.focus();
    await showTips.press("Enter");
    assert.equal(await showTips.getAttribute("aria-expanded"), "true");
    await tips.locator("small").click();
    assert.equal(await tips.isVisible(), true);
    await page.getByLabel("Note", { exact: true }).click();
    assert.equal(await tips.evaluate(element => element.hidden), true);
    assert.equal(await showTips.getAttribute("aria-expanded"), "false");
    await showTips.click();
    assert.equal(await showTips.getAttribute("aria-expanded"), "true");
    assert.equal(await tips.isVisible(), true);
    const openArchive = () => page.getByRole("link", { name: "Archive" }).click();
    const actions = page.getByRole("button", { name: "Note actions" });
    const dropdown = page.locator("#note-actions");
    assert.equal(await dropdown.isHidden(), true);
    assert.equal(await actions.getAttribute("aria-expanded"), "false");
    await actions.click();
    assert.equal(await dropdown.isVisible(), true);
    assert.equal(await actions.getAttribute("aria-expanded"), "true");
    await actions.click();
    assert.equal(await dropdown.isHidden(), true);
    assert.equal(await actions.getAttribute("aria-expanded"), "false");
    await actions.press("Enter");
    assert.equal(await dropdown.isVisible(), true);
    assert.equal(await actions.getAttribute("aria-expanded"), "true");
    await page.getByRole("heading", { name: "Field notes" }).click();
    assert.equal(await dropdown.isHidden(), true);
    assert.equal(await actions.getAttribute("aria-expanded"), "false");
    await actions.click();
    const selectSavedNotes = () => dropdown.getByRole("link", { name: "View saved notes" }).click();
    for (const [action, path, title, count] of [
        [selectSavedNotes, "/archive", "Archive", 1],
        [() => page.goBack(), "/", "Field notes", 2],
    ]) {
        const [response] = await Promise.all([
            page.waitForResponse(response => response.url() === new URL(path, base).href),
            action(),
        ]);
        assert.equal(response.status(), 200);
        assert.equal(response.request().headers()["x-requested-with"], "Atom");
        await check(path, title);
        assert.equal(await dropdown.isHidden(), true);
        await checkUpdate(count);
    }
    for (const [path, title] of [["/", "Field notes"], ["/archive", "Archive"]]) {
        if (path === "/archive") await openArchive();
        await check(path, title);
        assert.equal((await page.reload()).status(), 200);
        await check(path, title);
        assert.equal(await page.evaluate(() => window.navigationMarker), undefined);
    }
    await page.getByRole("link", { name: "Field notes" }).click();
    await check("/", "Field notes");
    await markDocument();

    async function submitNote(value) {
        await page.getByLabel("Note", { exact: true }).fill(value);
        const [response] = await Promise.all([
            page.waitForResponse(response => response.request().method() === "POST"
                && response.url() === new URL("/", base).href),
            page.getByRole("button", { name: "Save note" }).click(),
        ]);
        assert.equal(response.request().headers()["x-requested-with"], "Atom");
        return response;
    }

    assert.equal((await submitNote("Hi")).status(), 422);
    await page.getByRole("alert").filter({ hasText: "Enter at least 3 characters." }).waitFor();
    assert.equal(await page.getByLabel("Note", { exact: true }).inputValue(), "Hi");
    await check("/", "Field notes");
    await checkUpdate(1);

    const note = "Check the <north> trail";
    const saved = await submitNote(note);
    assert.equal(saved.status(), 303);
    assert.equal(new URL(saved.headers().location, base).href, new URL("/archive", base).href);
    await check("/archive", "Archive");
    await checkUpdate(2);
    const entry = page.getByRole("listitem").filter({ hasText: note });
    await entry.waitFor();
    const notice = page.getByRole("status").filter({ hasText: "Note saved." });
    // Capture actual CSS events while the notice is still attached.
    async function trackFade() {
        return notice.evaluate(element => {
            window.noticeFade = [];
            element.addEventListener("transitionstart", event => {
                if (event.propertyName !== "opacity") return;
                const fade = element.getAnimations().find(animation => animation.transitionProperty === "opacity");
                window.noticeFade.push(fade.effect.getKeyframes().map(frame => frame.opacity));
                fade.finished.then(() => window.noticeFade.push("finished"));
            });
            return element.id;
        });
    }
    async function verifyFade(id) {
        await page.locator("#" + id).waitFor({ state: "detached", timeout: 8000 });
        assert.deepEqual(await page.evaluate(() => window.noticeFade), [["1", "0"], "finished"]);
    }
    await notice.waitFor();
    const timedId = await trackFade();
    await page.mouse.move(0, 0);
    await verifyFade(timedId);
    await page.reload();
    assert.equal(await notice.count(), 0);
    await entry.waitFor();
    assert.equal(await entry.count(), 1);
    await page.getByRole("link", { name: "Field notes" }).click();
    await check("/", "Field notes");
    await submitNote("Second observation");
    await check("/archive", "Archive");
    const clickedId = await trackFade();
    await notice.locator("span").click();
    assert.equal(await notice.isVisible(), true);
    await page.getByRole("heading", { name: "Archive" }).click();
    assert.equal(await notice.count(), 0);
    await verifyFade(clickedId);
    console.log(`Navigation, validation, save, timed removal, and outside clicks passed on ${base}.`);
} finally {
    await browser.close();
}
