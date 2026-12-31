import assert from "node:assert/strict";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";

const resources = new URL("../../../client/resources/", import.meta.url);
const browser = await chromium.launch();
try {
    for (const morph of [false, true]) {
        for (const source of ["meta", "input", "none"]) {
            const page = await browser.newPage();
            page.setDefaultTimeout(5000);
            const token = source === "meta" ? '<meta name="csrf-token" content="meta">' : "";
            const input = source === "none" ? "" : '<input type="hidden" name="_csrf" value="input">';
            const requests = [];
            await page.route("https://atom.test/**", async route => {
                const req = route.request();
                requests.push(req);
                await route.fulfill({ contentType: "text/html", body: `<!doctype html>
                    ${token}<meta name="atom-state" content="snapshot-${requests.length}">
                    <main atom:update-root>${input}
                        <button atom:action="save">Save</button>
                        <a atom:navigate href="/next">Next</a>
                        <output>${requests.length}</output>
                    </main>` });
            });
            await page.goto("https://atom.test/");
            for (const file of morph ? ["atom.js", "morphdom.js", "atom-morphdom.js"] : ["atom.js"]) {
                await page.addScriptTag({ path: fileURLToPath(new URL(file, resources)) });
            }
            for (const step of [2, 3]) {
                await page.getByText("Save").click();
                await page.locator("output").getByText(String(step)).waitFor();
                const post = requests.at(-1);
                assert.equal(post.method(), "POST");
                assert.equal(post.headers()["x-csrf-token"], source === "none" ? undefined : source);
                const fields = await new Response(post.postDataBuffer(), { headers: post.headers() }).formData();
                assert.deepEqual(fields.getAll("_state"), [`snapshot-${step - 1}`]);
                assert.equal(fields.get("_action"), "save");
            }
            await page.getByText("Next").click();
            await page.locator("output").getByText("4").waitFor();
            const get = requests.at(-1);
            assert.equal(get.method(), "GET");
            assert.equal(get.headers()["x-requested-with"], "Atom");
            assert.equal(get.headers()["x-csrf-token"], undefined);
            assert.equal(get.url(), "https://atom.test/next");
            assert.equal(get.postDataBuffer(), null);
            await page.close();
            console.log(`Passed CSRF and state transport (morphdom=${morph}, token=${source})`);
        }
    }
} finally {
    await browser.close();
}
