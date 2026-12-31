import assert from "node:assert/strict";
const { chromium } = await import(process.env.ATOM_PLAYWRIGHT_MODULE || "playwright");
const base = process.argv[2];
const browser = await chromium.launch({
    ...(process.env.ATOM_BROWSER_PATH ? { executablePath: process.env.ATOM_BROWSER_PATH } : {}),
});

try {
    const page = await browser.newPage();
    page.setDefaultTimeout(5000);
    const errors = [];
    page.on("pageerror", error => errors.push(error.message));
    const button = name => page.getByRole("button", { name, exact: true });
    const search = page.getByRole("searchbox");
    const sort = page.getByRole("combobox");
    const names = () => page.getByRole("link", { name: /^Edit / }).evaluateAll(links =>
        links.map(link => link.getAttribute("aria-label").slice(5)));
    await page.goto(base + "/products");
    await page.evaluate(() => {
        window.original = document.querySelector("[atom\\:update-root]");
        const morph = window.morphdom;
        window.updates = 0;
        window.morphdom = function (root, ...args) {
            if (root === window.original) window.updates++;
            return morph.call(this, root, ...args);
        };
    });

    async function submit(label, path) {
        const before = await page.evaluate(() => window.updates);
        const [response] = await Promise.all([
            page.waitForResponse(r => r.request().method() === "POST"),
            button(label).click(),
        ]);
        assert.equal(response.status(), 200);
        assert.equal(response.request().resourceType(), "xhr");
        const uri = response.headers()["x-atom-uri"];
        assert.equal(uri?.replaceAll("%20", "+"), path);
        assert.match(response.headers()["cache-control"], /no-store/);
        await page.waitForFunction(count => window.updates > count, before);
        assert.equal(page.url(), base + uri);
        assert.equal(await page.evaluate(() => window.original.isConnected), true);
    }

    assert.equal((await names()).length, 6);
    assert.equal(await sort.inputValue(), "newest");
    assert.ok(await button("Previous").isDisabled());
    await submit("Next", "/products?page=2");
    assert.deepEqual(await names(), ["Utility knife", "Claw hammer", "Steel ruler"]);
    assert.ok(await button("Next").isDisabled());
    await page.goBack();
    await page.getByText("Page 1 of 2").waitFor();
    await page.goForward();
    await page.getByText("Page 2 of 2").waitFor();
    await submit("Previous", "/products");
    await sort.selectOption("price");
    await submit("Apply", "/products?sort=price");
    assert.deepEqual((await names()).slice(0, 3), ["Safety glasses", "Bench brush", "Steel ruler"]);
    await submit("Next", "/products?sort=price&page=2");
    await search.fill("steel");
    await sort.selectOption("price-desc");
    await submit("Apply", "/products?q=steel&sort=price-desc");
    const steel = ["Hex key set", "Tape measure", "Utility knife", "Steel ruler"];
    assert.deepEqual(await names(), steel);
    assert.equal(await button("Next").count(), 0);
    await search.fill("A&B + #");
    await submit("Apply", "/products?q=A%26B+%2B+%23&sort=price-desc");
    await page.getByText("No matching products. Try another search.").waitFor();
    await submit("Clear filters", "/products");
    assert.equal(await search.inputValue(), "");
    assert.equal(await sort.inputValue(), "newest");
    await page.goBack();
    await page.getByText("No matching products. Try another search.").waitFor();
    assert.equal(await search.inputValue(), "A&B + #");
    await page.goBack();
    await page.getByText("4 results").waitFor();
    assert.deepEqual(await names(), steel);
    assert.equal(await page.evaluate(() => window.original.isConnected), true);
    await page.reload();
    assert.equal(await search.inputValue(), "steel");
    assert.equal(await sort.inputValue(), "price-desc");
    assert.deepEqual(await names(), steel);
    await sort.selectOption("name");
    await button("Apply").click();
    await page.waitForURL(base + "/products?q=steel&sort=name");
    assert.deepEqual(await names(), ["Hex key set", "Steel ruler", "Tape measure", "Utility knife"]);
    assert.deepEqual(errors, []);

    const plain = await browser.newPage({ javaScriptEnabled: false });
    plain.setDefaultTimeout(5000);
    await plain.goto(base + "/products");
    const [redirect] = await Promise.all([
        plain.waitForResponse(r => r.request().method() === "POST"),
        plain.getByRole("button", { name: "Next" }).click(),
    ]);
    assert.equal(redirect.status(), 303);
    await plain.waitForURL(base + "/products?page=2");
    await plain.getByText("Page 2 of 2").waitFor();
    console.log("URI pagination, filtering, sorting, MorphDOM, history, reload and HTML redirects passed.");
} finally {
    await browser.close();
}
