import { execFileSync, spawn } from "node:child_process";
import { randomBytes } from "node:crypto";
import { once } from "node:events";
import { rmSync } from "node:fs";
import { join } from "node:path";
import { fileURLToPath } from "node:url";

const apps = ["yii1-catalogue", "yii2-catalogue", "yii-catalogue", "symfony-catalogue", "laravel-client", "slim-client"];
const client = fileURLToPath(new URL(".", import.meta.url));
const php = process.env.PHP_BINARY || "php";

async function run(app) {
    if (!apps.includes(app)) throw Error("Unknown browser app " + app);
    console.log("Testing " + app);
    const cwd = join(client, "../../../../apps", app);
    const env = { ...process.env, ATOM_BROWSER_TESTS: "1" };
    const secret = randomBytes(32);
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
        for (const test of ["state.test.mjs", "catalogue.test.mjs", ...(app.endsWith("client") ? ["example-app.test.mjs"] : [])]) {
            const args = [test, origin];
            if (test === "example-app.test.mjs") args.push("--morphdom");
            const child = spawn(process.execPath, args, { cwd: client, stdio: "inherit", windowsHide: true });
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
for (const app of requested.length ? requested : apps) await run(app);
