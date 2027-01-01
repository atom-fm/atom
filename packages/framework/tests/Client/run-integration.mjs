import assert from "node:assert/strict";
import { execFileSync, spawn } from "node:child_process";
import { randomBytes } from "node:crypto";
import { once } from "node:events";
import { rmSync } from "node:fs";
import { join } from "node:path";
import { fileURLToPath } from "node:url";

const apps = ["yii1-catalogue", "yii2-catalogue", "yii-catalogue", "symfony-catalogue", "laravel-client", "slim-client"];
const client = fileURLToPath(new URL(".", import.meta.url));
const php = process.env.PHP_BINARY || "php";

async function run(app, store, encrypt, prefix, full) {
    if (!apps.includes(app)) throw Error("Unknown browser app " + app);
    console.log("Testing", app, store, "encryption", encrypt);
    const cwd = join(client, "../../../../apps", app);
    const env = { ...process.env, ATOM_BROWSER_TESTS: "1" };
    const secret = randomBytes(32);
    if (full) {
        delete env.ATOM_STATE_STORE;
        delete env.ATOM_STATE_ENCRYPT;
    } else {
        env.ATOM_STATE_STORE = store;
        env.ATOM_STATE_ENCRYPT = encrypt;
    }
    env.ATOM_STATE_KEY = encrypt === "1" ? randomBytes(32).toString("hex") : "";
    const database = "browser-" + randomBytes(12).toString("hex") + ".sqlite";
    const options = ["-d", "variables_order=EGPCS"];
    const runConsole = (...args) => execFileSync(php, [...options, ...args, "--no-interaction"], { cwd, env, stdio: "inherit" });
    let file;
    let server;
    let log = "";
    try {
        if (app === "yii1-catalogue" || app === "yii2-catalogue") env.CATALOGUE_COOKIE_KEY = secret.toString("hex");
        if (app === "yii-catalogue") {
            env.APP_ENV = "dev";
            env.YII_CATALOGUE_DATABASE = file = join(cwd, "runtime", database);
            runConsole("yii", "migrate:up");
            runConsole("yii", "catalogue:seed");
        }
        if (app === "symfony-catalogue") {
            env.APP_ENV = "browser";
            env.APP_DEBUG = "0";
            env.APP_SECRET = secret.toString("hex");
            file = join(cwd, "var", database);
            env.DATABASE_URL = "sqlite:///%kernel.project_dir%/var/" + database;
            // The non-debug browser container otherwise retains old component registrations.
            runConsole("bin/console", "cache:clear");
            runConsole("bin/console", "doctrine:migrations:migrate");
            runConsole("bin/console", "catalogue:seed");
        }
        if (app === "laravel-client") {
            env.APP_KEY = "base64:" + secret.toString("base64");
            env.SESSION_DRIVER = env.CACHE_STORE = "file";
        }

        server = spawn(php, [...options, "-S", "127.0.0.1:0", "-t", "public", "public/index.php"], {
            cwd, env, windowsHide: true, stdio: ["ignore", "inherit", "pipe"],
        });
        const origin = await new Promise((resolve, reject) => {
            const timer = setTimeout(() => reject(Error("PHP startup timed out")), 10000);
            timer.unref();
            server.once("error", reject);
            server.once("exit", () => reject(Error("PHP exited before startup")));
            server.stderr.on("data", chunk => {
                log = (log + chunk).slice(-6000);
                const match = log.match(/http:\/\/127\.0\.0\.1:\d+/);
                if (match) {
                    clearTimeout(timer);
                    resolve(match[0]);
                }
            });
        });
        const tests = full ? ["state.test.mjs", "catalogue.test.mjs", "catalogue-uri.test.mjs"] : ["state.test.mjs"];
        const csrfStatus = { "yii1-catalogue": 400, "yii2-catalogue": 400, "yii-catalogue": 422, "symfony-catalogue": 403, "laravel-client": 419, "slim-client": 403 }[app];
        for (const test of tests) {
            const args = [test, origin];
            if (test === "state.test.mjs") args.push(prefix, "--check-init");
            if (test === "catalogue.test.mjs") {
                for (const [method, path, status] of [
                    ["GET", "/", 200],
                    ["HEAD", "/products", 200],
                    ["POST", "/products", csrfStatus],
                    ["GET", "/products/not-a-number/edit", 404],
                    ["GET", "/products/999999/delete", 404],
                    ["GET", "/products/new?id=999999", 200],
                    ["GET", "/products/1/edit?id=999999", 200],
                ]) {
                    const response = await fetch(origin + path, { method, redirect: "manual" });
                    await response.arrayBuffer();
                    assert.equal(response.status, status, method + " " + path);
                }
                console.log(app, "route methods, IDs and query parameter precedence passed.");
            }
            const child = spawn(process.execPath, args, {
                cwd: client, stdio: "inherit", windowsHide: true,
                env: { ...process.env, ATOM_CHECK_CATALOGUE_HOME: app.endsWith("client") ? "1" : "0" },
            });
            const [code] = await once(child, "exit");
            if (code !== 0) throw Error(app + " failed " + test);
        }
    } catch (error) {
        console.error(log);
        throw error;
    } finally {
        if (server?.pid && server.exitCode === null && server.signalCode === null) {
            const stopped = once(server, "exit");
            server.kill();
            await stopped;
        }
        if (file) rmSync(file, { force: true });
    }
}

const requested = process.argv.slice(2);
for (const app of requested.length ? requested : apps) {
    await run(app, "page", "0", "s1.", true);
    await run(app, "page", "1", "e1.", false);
    await run(app, "session", "0", "r1.", false);
    await run(app, "session", "1", "r1.", false);
}
