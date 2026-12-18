# Atom Framework

Atom is a small PHP 8.4 framework experiment.

The current direction is:

- pages instead of browser-facing controllers
- controllers for API-style endpoints
- a tiny DI container with request-scoped context
- a custom router with route metadata
- a component-capable `.atom.html` view engine
- optional native `.atom.php` component templates
- a lightweight database/query/ORM layer with migrations and model base classes
- console command discovery

## Start a new Atom application

Use Atom Starter and build browser screens with [Atom Pages](docs/PagesAndViews.md). A Page class handles requests and actions, and its adjacent `.atom.html` template renders the screen with reusable components.

```bash
composer create-project atom-fm/starter my-app
cd my-app
```

Follow the [Getting started guide](https://atom-framework.dev/docs/getting-started) to configure and run your app.

## Adopt Atom in an existing application

To add the framework to an existing PHP project, run `composer require atom-fm/framework`. To migrate one form at a time, the [Slim migration example](apps/slim-client/README.md) embeds Atom components in a PHP view and the [Laravel migration example](apps/laravel-client/README.md) embeds them in Blade. Each host continues to handle routing, validation, CSRF, and sessions. See [Field notes with Atom Pages](apps/field-notes/README.md) for the completed migration.

## Repository layout

The repository contains the framework, a minimal starter application, a sample API application, and a component showcase:

```text
.
├── packages/
│   ├── framework/  Core Composer package and tests
│   ├── components/ Server-rendered UI widgets and assets
│   ├── sql/        Standalone query builder and dialect compilers
│   ├── orm/        Standalone models, relations, and PDO persistence
│   └── starter/    Minimal SQLite application with Accounts login
├── apps/
│   ├── sample/     Sample application and API
│   └── showcase/   Framework component showcase
└── docs/            Framework documentation
```

## Requirements

- PHP 8.4
- Composer
- PDO SQLite for Starter and the sample app

## Set up a source checkout

From the repository root, install the development dependencies and run the checks.

```powershell
composer setup
composer check
```

Run checks individually with `composer sql:check`, `composer orm:check`, `composer framework:check`, or `composer components:check`.

## Run the sample API

From the framework root:

```powershell
cd apps/sample
composer install
copy .env.example .env
php atom migrate:fresh
php atom db:seed
php atom serve --port=8021
```

Once the server is running, open:

```text
Sample app:    http://127.0.0.1:8021/
Sample API:    http://127.0.0.1:8021/api/articles
API Explorer:  http://127.0.0.1:8021/atom/api/explorer
```

The API Explorer lists the sample API routes and lets you inspect and execute their requests. Keep the server command running while using the app or explorer.

## Run the component showcase

From the framework root, in a separate terminal if the sample API is still running:

```powershell
cd apps/showcase
composer install
php -S 127.0.0.1:8022 -t public
```

Open `http://127.0.0.1:8022/`. Use the showcase navigation to browse the framework components and their variants.

## Sample Shape

The sample app uses the newer APIs:

```text
apps/sample/app/
├── Application.php
├── Components/
│   ├── Layout.php
│   └── Layout.atom.html
├── Controllers/
│   └── ApiController.php
├── Database/
│   ├── Migrations/
│   └── Seeders/
├── Models/
│   ├── Article.php
│   └── Category.php
└── Pages/
    ├── AppPage.php
    ├── HomePage.php
    ├── HomePage.atom.html
    ├── ArticlesPage.php
    └── ArticlesPage.atom.html
```

`Application` registers database services, configures the active model database, attaches API controllers, and discovers pages:

```php
protected function bootstrap(Injector $injector): void
{
    Model::useDb($injector->get(Db::class));

    Route::attach(ApiController::class);

    Page::registerPages();
}
```

## First Page

```php
namespace App\Pages;

use Atom\Page\PageRoute;

#[PageRoute("/hello")]
final class HelloPage extends AppPage
{
    public string $title = "Hello";
    public string $message = "";

    public function get(): void
    {
        $this->message = "Hello from Atom.";
    }
}
```

Adjacent template:

```html
<section class="article">
    <h1>{{ $this->title }}</h1>
    <p>{{ $this->message }}</p>
</section>
```

`Page::registerPages()` discovers `app/Pages`, registers routes from `#[PageRoute]`, invokes the page method matching the request method (`get`, `post`, etc.), renders the adjacent `.atom.html`, and composes it with the page layout component when one is configured.

## First Model

```php
namespace App\Models;

use Atom\Orm\Model;
use Atom\Orm\Attributes\Column;
use Atom\Orm\Attributes\PrimaryKey;
use Atom\Orm\Attributes\Table;

#[Table("users")]
final class User extends Model
{
    #[PrimaryKey("id")]
    public int $id;

    #[Column("name")]
    public string $name;
}
```

Usage:

```php
$users = User::query()
    ->where("active", true)
    ->orderBy("name")
    ->all();

$user = User::find(1);

$user = new User();
$user->name = "Edin";
$user->save();
```

## Documentation

- [Documentation Index](docs/Index.md)
- [Deployment](docs/Deployment.md)
- [Pages and View Engine](docs/PagesAndViews.md)
- [Components](docs/Components.md)
- [Router](docs/Router.md)
- [Database](docs/Database.md)
- [Configuration](docs/Configuration.md)
- [Dependency Injection](docs/DependencyInjection.md)
- [Identity and Authentication](docs/Identity.md)
- [Accounts Module](docs/Accounts.md)
- [Console](docs/Console.md)
- [Service Providers](docs/ServiceProviders.md)
- [Middlewares](docs/Middlewares.md)
- [Validation](docs/Validation.md)
