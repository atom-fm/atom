# Atom Framework Documentation

For a new application, start with [Atom Starter](../readme.md#start-a-new-atom-application) and build your first screen with [Atom Pages](PagesAndViews.md).

For an existing application, follow the [Slim migration example](../apps/slim-client/README.md) or [Laravel migration example](../apps/laravel-client/README.md) to adopt Atom one form at a time. Compare them with [Field notes after migration to Atom Pages](../apps/field-notes/README.md).

The main concepts are:

- [Deployment](Deployment.md)
- [Application and Service Providers](ServiceProviders.md)
- [Request lifecycle](ServiceProviders.md#request-lifecycle)
- [Pages and View Engine](PagesAndViews.md)
- [Standalone Atom client](StandaloneClient.md)
- [Page actions](PageActions.md)
- [Components](Components.md)
- [Router](Router.md)
- [Modules](Modules.md)
- [Paths](Paths.md)
- [Logging](Logging.md)
- [Diagnostics history](Diagnostics.md)
- [Identity and Authentication](Identity.md)
- [Authorization](Authorization.md)
- [Accounts Module](Accounts.md)
- [Mail](Mail.md)
- [Events and listeners](Events.md)
- [Background Jobs and Queues](Queue.md)
- [Task Scheduler](Scheduler.md)
- [Sessions](Sessions.md)
- [Cookies](Cookies.md)
- [CSRF Protection](Csrf.md)
- [Security Headers](SecurityHeaders.md)
- [Trusted Proxies](TrustedProxies.md)
- [Trusted Hosts](TrustedHosts.md)
- [CORS](Cors.md)
- [Request Middleware](RequestMiddleware.md)
- [Cache](Cache.md)
- [Rate Limiting](RateLimiting.md)
- [Error Pages](ErrorPages.md)
- [API Explorer](ApiExplorer.md)
- [Database](Database.md)
- [PostgreSQL Support Plan](PostgreSQLSupport.md)
- [Configuration](Configuration.md)
- [Dependency Injection](DependencyInjection.md)
- [Console](Console.md)
- [Publishing Files](Publishing.md)
- [Middlewares](Middlewares.md)
- [Validation](Validation.md)
- [Hydration](Hydration.md)

## Application Flow

At runtime the base application:

1. registers default path aliases and applies path overrides
2. loads environment files
3. creates typed config
4. registers framework and application service providers
5. creates the injector
6. configures the shared router
7. registers application event listeners and job types
8. registers application scheduled tasks
9. registers application modules and their listeners, jobs and schedules
10. registers application components
11. registers application page directories
12. runs service provider bootstrappers
13. runs application bootstrap
14. dispatches the request through the middleware pipeline

The sample application's bootstrap is intentionally small:

```php
protected function bootstrap(Injector $injector): void
{
    Route::attach(ApiController::class);
}
```

Pages own browser-facing workflows. Controllers are still useful for APIs.

## Repository Layout

```text
.
├── packages/
│   ├── framework/
│   └── starter/
├── docs/
└── apps/
    ├── sample/
    └── showcase/
```

The sample app depends on the local framework package through:

```json
{
  "repositories": [
    {
      "type": "path",
      "url": "../../packages/framework"
    }
  ]
}
```

This keeps framework and sample development together while still leaving room to split packages later.

Local sample configuration can live in `apps/sample/.env`:

```env
APP_ENV=local
APP_DEBUG=true
DB_DRIVER=sqlite
DB_DATABASE=storage/atom_sample.sqlite
```
