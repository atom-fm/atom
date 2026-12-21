import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { runInNewContext } from "node:vm";

const source = readFileSync(new URL("../../src/Modules/DevReload/Resources/reload.js", import.meta.url), "utf8");

function versionUrl(path, override = null) {
    let requested;
    runInNewContext(source, {
        URL,
        document: {
            currentScript: {
                src: "https://example.test/app/dev/" + path,
                getAttribute: name => name === "data-version-url" ? override : null
            }
        },
        window: { setInterval() {} },
        fetch(url) {
            requested = url;
            return Promise.resolve({ ok: false });
        }
    });
    return requested;
}

assert.equal(versionUrl("resources/reload.js?v=1"), "https://example.test/app/dev/reload-version");
assert.equal(versionUrl("assets/reload.js"), "https://example.test/app/dev/reload-version");
assert.equal(versionUrl("assets/js/reload.js", "/app/dev/reload-version"), "/app/dev/reload-version");
