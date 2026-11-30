import assert from "node:assert/strict";
import { fileURLToPath } from "node:url";

const { chromium } = await import(process.env.ATOM_PLAYWRIGHT_MODULE || "playwright");
const resources = new URL("../../vendor/atom-fm/client/resources/", import.meta.url);
const browser = await chromium.launch({
    ...(process.env.ATOM_BROWSER_PATH ? { executablePath: process.env.ATOM_BROWSER_PATH } : {}),
});

try {
    for (const morph of [false, true]) {
        const page = await browser.newPage();
        const notice = id => `<button id="${id}" atom:remove-after="1000">Saved</button>`;
        const update = html => page.evaluate(html => {
            const root = document.querySelector("main");
            const next = root.cloneNode(false);
            next.innerHTML = html;
            window.Atom.update(root, next);
        }, html);
        await page.setContent('<main>' + notice("first") + '</main><aside atom:remove-after="0">Persistent</aside>');
        await page.mouse.move(600, 400);
        await page.clock.install();
        const files = morph ? ["atom.js", "morphdom.js", "atom-morphdom.js"] : ["atom.js"];
        for (const file of files) await page.addScriptTag({ path: fileURLToPath(new URL(file, resources)) });

        await page.clock.runFor(600);
        await page.locator("#first").hover();
        await page.locator("#first").focus();
        await page.mouse.move(600, 400);
        await page.clock.runFor(1500);
        assert.equal(await page.locator("#first").count(), 1);
        await page.locator("#first").blur();
        await page.clock.runFor(500);
        assert.equal(await page.locator("#first").count(), 0);

        await update(notice("second"));
        await page.clock.runFor(600);
        await update(notice("second") + "<p>Updated</p>");
        await page.clock.runFor(500);
        assert.equal(await page.locator("#second").count(), morph ? 0 : 1);

        await update(notice("old"));
        await page.clock.runFor(600);
        await update(notice("new"));
        await page.clock.runFor(500);
        assert.equal(await page.locator("#new").count(), 1);
        await page.clock.runFor(600);
        assert.equal(await page.locator("#new").count(), 0);
        assert.equal(await page.locator("aside").count(), 1);
        await page.close();
    }
    console.log("Timed removal passed with both update engines.");
} finally {
    await browser.close();
}
