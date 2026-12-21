import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const { chromium } = await import(process.env.ATOM_PLAYWRIGHT_MODULE || "playwright");
const browser = await chromium.launch({
    ...(process.env.ATOM_BROWSER_PATH ? { executablePath: process.env.ATOM_BROWSER_PATH } : {}),
});

try {
    const page = await browser.newPage();
    page.setDefaultTimeout(4000);
    const panel = '<details class="atom-dev-queries"><summary>Queries</summary>' +
        '<select class="atom-dev-editor" data-root="D:/My Project" hidden></select>' +
        '<div class="atom-dev-query"><button class="atom-dev-copy" hidden>Copy SQL</button><code></code>' +
        '<a class="atom-dev-query-source" data-file="D:/My Project/app/A &amp; B#1.php" data-line="42">Source</a></div></details>';
    const sql = "  select count(\"id\"), 'it''s <img>', 42\nFROM items WHERE id = :id /* <script> */ AND x = $1 OR y = ?  ";
    await page.route("http://atom.test/**", route => route.fulfill({
        contentType: "text/html", body: '<div id="atom-devtools">' + panel + '</div>'
    }));
    await page.goto("http://atom.test/");
    const editorScript = readFileSync(new URL("../../src/Modules/editor-links.js", import.meta.url), "utf8");
    const queries = readFileSync(new URL("../../src/Modules/DevTools/queries.js", import.meta.url), "utf8");
    await page.evaluate(() => Object.defineProperty(navigator, "clipboard", {
        value: { writeText: async value => { window.copied = value; } }
    }));
    await page.addScriptTag({ content: "(() => {\n" + editorScript + "\n" + queries + "\n})();" });
    const code = page.locator("code");
    const button = page.locator("button");
    await code.evaluate((node, text) => node.textContent = text, sql);
    await page.locator("summary").click();
    await button.click();
    assert.equal(await button.textContent(), "Copied");
    assert.equal(await page.evaluate(() => window.copied), sql);
    assert.equal(await code.textContent(), sql);
    assert.equal(await code.locator("img, script").count(), 0);
    const source = page.locator("a");
    assert.equal(await source.getAttribute("href"), "vscode://file/D:/My%20Project/app/A%20%26%20B%231.php:42:1");
    await page.locator("select").selectOption("phpstorm");
    assert.equal(await source.getAttribute("href"),
        "jetbrains://php-storm/navigate/reference?project=My%20Project&path=app%2FA%20%26%20B%231.php:42:1");
    assert.deepEqual(await code.locator('[data-sql="parameter"]').allTextContents(), [":id", "$1", "?"]);
    for (const kind of ["keyword", "identifier", "function", "string", "number", "comment"]) {
        assert.ok(await code.locator('[data-sql="' + kind + '"]').count(), kind);
    }

    // Reopening a prepared panel should keep its existing controls.
    const option = await page.locator("option:checked").elementHandle();
    await page.locator("summary").click();
    await page.locator("summary").click();
    await button.click();
    assert.ok(await option.evaluate(node => node.isConnected && node.selected));

    await page.locator("#atom-devtools").evaluate((node, html) => node.innerHTML = html, panel);
    await page.evaluate(() => { navigator.clipboard.writeText = async () => { throw new Error("Denied"); }; });
    await code.evaluate(node => node.textContent = "SELECT 2");
    await page.locator("summary").click();
    await button.click();
    assert.equal(await button.textContent(), "Copy manually");
    assert.equal(await page.locator("select").inputValue(), "phpstorm");
    assert.equal(await source.getAttribute("title"), "Open in PhpStorm");
    assert.equal(await page.evaluate(() => window.getSelection().toString()), "SELECT 2");

    await page.goto("http://atom.test/error");
    await page.setContent('<main class="atom-error">' +
        '<select class="atom-dev-editor" data-root="D:/My Project" hidden></select>' +
        '<details><summary>Frame <a data-file="D:\\My Project\\app\\Orders.php" data-line="17">Orders.php:17</a></summary>' +
        'Source preview</details></main>');
    await page.locator("main").evaluate((main, script) => {
        const element = document.createElement("script");
        element.textContent = script;
        main.append(element);
    }, "(() => {\n" + editorScript + "\nprepareSources(document.currentScript.closest('.atom-error'));\n})();");
    assert.equal(await page.locator("select").inputValue(), "phpstorm");
    assert.equal(await source.getAttribute("href"),
        "jetbrains://php-storm/navigate/reference?project=My%20Project&path=app%2FOrders.php:17:1");
    await page.locator("select").selectOption("vscode");
    assert.equal(await source.getAttribute("href"), "vscode://file/D:/My%20Project/app/Orders.php:17:1");
    await source.evaluate(link => link.addEventListener("click", event => event.preventDefault()));
    await source.click();
    assert.equal(await page.locator("details").evaluate(node => node.open), false);
    await page.locator("summary").press("Enter");
    assert.equal(await page.locator("details").evaluate(node => node.open), true);
} finally {
    await browser.close();
}
