import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { randomBytes } from "node:crypto";
import { once } from "node:events";
import { createServer } from "node:net";
import { fileURLToPath } from "node:url";
import { setTimeout as delay } from "node:timers/promises";
import { chromium } from "playwright";

const browser = await chromium.launch();
try {
    for (const [store, encrypt, prefix, fallback] of [
        ["page", "0", "s1.", true],
        ["page", "0", "s1.", false],
        ["page", "1", "e1.", false],
        ["session", "0", "r1.", false],
        ["session", "1", "r1.", false],
    ]) {
        const listener = createServer().listen(0, "127.0.0.1");
        await once(listener, "listening");
        const address = "127.0.0.1:" + listener.address().port;
        await new Promise(resolve => listener.close(resolve));
        const url = "http://" + address + "/counter";
        const server = spawn(process.env.PHP_BINARY || "php", ["-S", address, "index.php"], {
            cwd: new URL("fixtures/view-state/", import.meta.url),
            env: { ...process.env, ATOM_STATE_STORE: store, ATOM_STATE_ENCRYPT: encrypt,
                ATOM_STATE_HISTORY_COUNT: encrypt === "0" ? "3" : "32",
                ATOM_STATE_HISTORY_BYTES: encrypt === "1" ? "768" : "1048576",
                ATOM_STATE_KEY: fallback ? "" : randomBytes(32).toString("hex") },
        });
        let log = "";
        server.stderr.on("data", chunk => log += chunk);
        const context = await browser.newContext();
        context.setDefaultTimeout(5000);
        try {
            for (let i = 0; i < 60; i++) {
                try {
                    const response = await fetch(url);
                    assert.equal(response.status, 200, (await response.text()).slice(0, 300));
                    break;
                } catch (error) {
                    if (i === 59 || !(error instanceof TypeError)) throw error;
                    await delay(100);
                }
            }
            const pages = [];
            for (const morph of [false, true]) {
                const page = await context.newPage();
                await page.goto(url);
                for (const file of morph ? ["atom.js", "morphdom.js", "atom-morphdom.js"] : ["atom.js"]) {
                    await page.addScriptTag({ path: fileURLToPath(new URL("../../../client/resources/" + file, import.meta.url)) });
                }
                pages.push(page);
            }
            for (const [tab, count] of [[0, 1], [0, 2], [1, 1], [0, 3], [1, 2]]) {
                const page = pages[tab];
                const meta = page.locator('meta[name="atom-state"]');
                const before = await meta.getAttribute("content");
                assert.ok(before.startsWith(prefix));
                const pending = page.waitForResponse(url);
                await page.getByRole("button").click();
                const response = await pending;
                assert.equal(response.status(), 200, (await response.text()).slice(0, 200));
                await page.locator("output").getByText(String(count), { exact: true }).waitFor();
                assert.notEqual(await meta.getAttribute("content"), before);
            }
            if (store === "session") {
                // Exercise count-based eviction in plain mode and byte-based eviction in encrypted mode.
                const other = await context.newPage();
                for (let i = 0; i < 6; i++) {
                    assert.equal((await other.goto(url)).status(), 200);
                }
                const expired = pages[0].waitForResponse(url);
                await pages[0].getByRole("button").click();
                assert.equal((await expired).status(), 400);
            }
            console.log("Passed", { store, encrypt, fallback });
        } catch (error) {
            console.error(log.slice(-1300));
            throw error;
        } finally {
            server.kill();
            await context.close();
        }
    }
} finally {
    await browser.close();
}
