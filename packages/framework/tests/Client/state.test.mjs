import assert from "node:assert/strict";
const { chromium } = await import(process.env.ATOM_PLAYWRIGHT_MODULE || "playwright");
const url = new URL("/browser-state", process.argv[2]).href;
const browser = await chromium.launch({
    ...(process.env.ATOM_BROWSER_PATH ? { executablePath: process.env.ATOM_BROWSER_PATH } : {}),
});

async function check(page, response, expected) {
    assert.equal(response.status(), 200, response.url());
    assert.ok((await response.text()).includes(expected), "Missing state in server HTML: " + expected);
    assert.equal(await page.locator("#summary").textContent(), expected);
}

try {
    const context = await browser.newContext();
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on("pageerror", error => errors.push(error.message));
    await check(page, await page.goto(url), "empty-0-off");

    async function add(button, expression, expected) {
        await page.evaluate(() => {
            const root = document.querySelector("[atom\\:update-root]");
            const morph = window.morphdom;
            if (!window.Atom || !root || typeof morph !== "function") throw Error("Missing Atom or MorphDOM");
            window.morphed = false;
            window.morphdom = function (current, ...args) {
                const result = morph.call(this, current, ...args);
                window.morphed = current === root && root.isConnected;
                return result;
            };
        });
        const [response] = await Promise.all([
            page.waitForResponse(r => r.url() === url && r.request().method() === "POST"),
            page.getByRole("button", { name: button }).click(),
        ]);
        const request = response.request();
        assert.equal(request.resourceType(), "xhr");
        const form = await new Response(request.postDataBuffer(), {
            headers: { "content-type": request.headers()["content-type"] },
        }).formData();
        assert.deepEqual(form.getAll("_action"), [expression]);
        assert.equal(response.status(), 200);
        await page.waitForFunction(() => window.morphed);
        await check(page, response, expected);
        await check(page, await page.reload(), expected);
        if (process.argv.includes("--check-init")) {
            assert.equal((await page.title()).match(/^Initial count (\d+)/)?.[1], expected.split("-")[1],
                "init() saw the wrong restored count: " + await page.title());
        }
    }

    await add("Add three", "draft.item.add(3, 'north', true)", "north-3-on");
    await add("Add four", "draft.item.add(4, 'south', false)", "south-7-off");
    const tab = await context.newPage();
    await check(tab, await tab.goto(url), "south-7-off");
    if (process.argv.includes("--check-init")) {
        await check(tab, await tab.goto(url + "?workspace=2"), "empty-0-off");
        assert.match(await tab.title(), /^Initial count 0 in workspace 2(?: |$)/);
        await check(tab, await tab.goto(url + "?workspace=1"), "south-7-off");
        assert.equal((await tab.request.get(url + "?workspace=invalid")).status(), 400);
    }
    const isolated = await browser.newPage();
    await check(isolated, await isolated.goto(url), "empty-0-off");
    assert.deepEqual(errors, []);
    console.log("Nested actions, MorphDOM, reloads, shared tabs and session isolation passed.");
} finally {
    await browser.close();
}
