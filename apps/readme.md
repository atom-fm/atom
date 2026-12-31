# Applications

Runnable applications used to develop and exercise Atom live here.

- [`starter-minimal/`](starter-minimal/README.md) demonstrates Pages, a JSON API and customizable account, email and error templates.
- `sample/` demonstrates application and API development.
- [`pokedex/`](pokedex/readme.md) walks through SQLite migrations, seeders, models, and REST controllers.
- `showcase/` is the interactive framework component catalogue.
- [`view-lab/`](view-lab/readme.md) previews and checks components using View on its own.
- [`slim-client/`](slim-client/README.md) uses Slim 4, Atom Pages and PHP sessions for the product catalogue.
- [`laravel-client/`](laravel-client/README.md) uses discovered Atom Pages with Laravel sessions and CSRF protection.
- [`symfony-catalogue/`](symfony-catalogue/README.md) uses the Atom Symfony bundle with Doctrine and SQLite.
- [`yii-catalogue/`](yii-catalogue/README.md) uses the Yii 3 adapter with SQLite, Atom Pages and MorphDOM.
- [`yii1-catalogue/`](yii1-catalogue/README.md) uses discovered Atom pages, Yii 1.1 form validation and client scripts with the shared catalogue templates.
- [`yii2-catalogue/`](yii2-catalogue/README.md) renders the shared catalogue templates through discovered Yii 2 pages and Atom Components.

The applications use local Composer path repositories for the Atom packages they depend on.

## Browser integration tests

All six integrations serve /products using the same [list](yii-catalogue/src/Web/Catalogue/index.atom.html), [form](yii-catalogue/src/Web/Catalogue/form.atom.html) and [header](shared/catalogue/CatalogueHeader.atom.html). The list and form match native Atom inside the catalogue layout. Keep these directories together when running the examples. Laravel and Slim also share the [workshop form and session store](shared/workshop/).

The [Quality workflow](../.github/workflows/quality.yml) runs a Chromium job for each of the six framework apps on pushes and pull requests. Each job runs the [nested state test](../packages/framework/tests/Client/state.test.mjs) and the [catalogue flow](../packages/framework/tests/Client/catalogue.test.mjs). All six apps exercise [URL-bound sorting, search, pagination and browser history](../packages/framework/tests/Client/catalogue-uri.test.mjs).

For local runs, use PHP 8.4 with PDO SQLite, Composer and Node.js 22. In each selected app directory, copy `.env.example` to `.env` if the example exists and you have no local file, then run `composer install`. From the repository root, run

```sh
cd packages/framework/tests/Client
npm ci
npx playwright install chromium
npm run test:integration -- yii2-catalogue
```

Omit the app name to run all six, or pass any combination of `yii1-catalogue`, `yii2-catalogue`, `yii-catalogue`, `symfony-catalogue`, `laravel-client` and `slim-client`. On Windows with a PHP batch wrapper, set `$env:PHP_BINARY = php -r "echo PHP_BINARY;"` in PowerShell first.

The [runner](../packages/framework/tests/Client/run-integration.mjs) starts a loopback PHP server on a free port for each app. It creates disposable SQLite databases for Yii 3 and Symfony and removes them after the run. The [shared fixture](tests/state/StatePage.atom.html) is available at `/browser-state` under Symfony's `browser` environment or through the PHP development server with `ATOM_BROWSER_TESTS=1` in the other apps.

The test submits two nested actions with integer, string and boolean arguments. It checks the response HTML and the original MorphDOM root, reloads after each action, opens a second tab in the same session and verifies that an isolated session starts with fresh state.
