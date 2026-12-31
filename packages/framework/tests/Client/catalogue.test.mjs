import assert from "node:assert/strict";
import { randomUUID } from "node:crypto";
const { chromium } = await import(process.env.ATOM_PLAYWRIGHT_MODULE || "playwright");

// Pass the origins of running test catalogues with disposable data.
const origins = process.argv.slice(2);
assert.ok(origins.length, "Pass at least one catalogue origin");
const browser = await chromium.launch({
    ...(process.env.ATOM_BROWSER_PATH ? { executablePath: process.env.ATOM_BROWSER_PATH } : {}),
});

async function checkCatalogue(base) {
    const page = await browser.newPage();
    page.setDefaultTimeout(8000);
    const errors = [];
    page.on("pageerror", error => errors.push(error.message));
    const name = "Gauge " + randomUUID();
    const edit = page.getByRole("link", { name: "Edit " + name, exact: true });
    const action = page.locator('input[name="_action"]');
    const csrf = await page.request.get(base + "/products/new");
    assert.equal(csrf.status(), 200);
    const field = (await csrf.text()).includes('name="_token"') ? "_token" : "_csrf";
    const notice = page.locator('[role="status"][data-variant="success"]');
    const remove = page.getByRole("link", { name: "Delete " + name, exact: true });
    let updates = 0;

    async function checkUpdate() {
        await page.waitForFunction(previous => window.rootUpdates > previous, updates);
        assert.equal(await page.evaluate(() => window.rootUpdates), ++updates);
    }

    async function submit(label, expression, status) {
        assert.equal(await action.inputValue(), expression);
        const [response] = await Promise.all([
            page.waitForResponse(r => r.request().method() === "POST"),
            page.getByRole("button", { name: label, exact: true }).click(),
        ]);
        const request = response.request();
        assert.equal(request.resourceType(), "xhr");
        const form = await new Response(request.postDataBuffer(), {
            headers: { "content-type": request.headers()["content-type"] },
        }).formData();
        assert.deepEqual(form.getAll("_action"), [expression]);
        assert.equal(form.getAll(field).length, 1);
        assert.ok(form.get(field));
        assert.equal(response.status(), status);
        await checkUpdate();
    }

    async function persisted() {
        const list = await page.request.get(base + "/products");
        assert.equal(list.status(), 200);
        return (await list.text()).includes(name);
    }

    try {
        if (process.env.ATOM_CHECK_CATALOGUE_HOME === "1") {
            assert.equal((await page.goto(base + "/")).status(), 200);
            await page.getByRole("heading", { name: "Product catalogue", exact: true }).waitFor();
            assert.equal((await page.request.get(base + "/archive", { maxRedirects: 0 })).status(), 404);
        }
        for (const token of [{}, { [field]: "invalid" }]) {
            const rejected = await page.request.post(base + "/products/new", {
                form: { _action: "form.submit(true)", name, description: "Browser test", price: "12.03", ...token },
                maxRedirects: 0,
            });
            assert.ok([400, 403, 419, 422].includes(rejected.status()), "CSRF rejection: " + rejected.status());
            assert.equal(await persisted(), false);
        }
        assert.equal((await page.goto(base + "/products")).status(), 200);
        const heading = page.locator("header h1");
        assert.equal(await heading.textContent(), "Product catalogue");
        assert.equal(await page.locator("catalogueheader, header slot").count(), 0);
        await page.evaluate(() => {
            const root = document.querySelector("[atom\\:update-root]");
            const morph = window.morphdom;
            if (!window.Atom || !root || typeof morph !== "function") throw Error("Missing Atom or MorphDOM");
            window.rootUpdates = 0;
            window.morphdom = function (current, ...args) {
                const result = morph.call(this, current, ...args);
                if (current === root && root.isConnected) window.rootUpdates++;
                return result;
            };
        });
        await page.locator('a[href="/products/new"]').click();
        await checkUpdate();
        assert.equal(await page.locator("catalogueheader, header slot").count(), 0);
        assert.equal(await page.locator("header a[href='/products/new']").count(), 0);
        await page.locator('[name="name"]').fill(name);
        await page.locator('[name="description"]').fill("Browser test");
        const price = page.locator('[name="price"]');
        await price.fill("bad");
        await submit("Save product", "form.submit(true)", 422);
        await page.getByRole("alert").first().waitFor();
        assert.equal(await price.inputValue(), "bad");
        assert.equal(await page.locator('[name="name"]').inputValue(), name);
        assert.equal(await page.locator('[name="description"]').inputValue(), "Browser test");
        assert.equal(await price.getAttribute("aria-invalid"), "true");
        await price.fill("12.03");

        // The shipped button saves. Exercise validation only on the same live form.
        await action.evaluate(input => {
            input.value = "form.submit(false)";
            input.form.setAttribute("atom:submit", input.value);
        });
        await submit("Save product", "form.submit(false)", 200);
        assert.equal(await persisted(), false);
        assert.equal(await page.getByRole("alert").count(), 0);
        await submit("Save product", "form.submit(true)", 303);
        await edit.waitFor();
        assert.equal(await notice.textContent(), "Product added to the catalogue.");
        assert.equal(await persisted(), true);
        await edit.click();
        await checkUpdate();
        assert.equal(await price.inputValue(), "12.03");
        await price.fill("19.95");
        await submit("Save product", "form.submit(true)", 303);
        assert.equal(await notice.textContent(), "Product changes saved.");
        await edit.click();
        await checkUpdate();
        assert.equal(await price.inputValue(), "19.95");
        await page.getByRole("link", { name: "Cancel", exact: true }).click();
        await checkUpdate();
        assert.equal(await notice.count(), 0);
        await remove.click();
        await checkUpdate();
        const dialog = page.getByRole("dialog");
        assert.ok((await dialog.textContent()).includes("Remove " + name + " from the catalogue."));
        await dialog.getByRole("link", { name: "Cancel" }).click();
        await checkUpdate();
        assert.equal(await dialog.count(), 0);
        assert.equal(await persisted(), true);
        await remove.click();
        await checkUpdate();
        await submit("Delete product", "delete", 303);
        assert.equal(await persisted(), false);
        assert.equal(await notice.textContent(), "Product deleted from the catalogue.");
        assert.equal(await dialog.count(), 0);
        assert.equal(await remove.count(), 0);
        if (await page.getByRole("link", { name: /^Edit / }).count() === 0) {
            await page.getByText("No products yet. Add a product to start the catalogue.", { exact: true }).waitFor();
        }
        await page.reload();
        assert.equal(await notice.count(), 0);
        assert.equal(await dialog.count(), 0);
        assert.deepEqual(errors, []);
        console.log(base, updates, "MorphDOM updates on the original root. Validation, preview, create, edit and delete passed.");
    } finally {
        await page.close();
    }
}

try {
    for (const base of origins) {
        try {
            await checkCatalogue(base);
        } catch (error) {
            console.error(base, error);
            process.exitCode = 1;
        }
    }
} finally {
    await browser.close();
}
