# Atom DI

Atom DI provides constructor injection, scoped services, and service provider registration for PHP 8.4.

Install the package with Composer:

```sh
composer require atom-fm/di
```

The Atom monorepo already configures local Composer path repositories for development.

```php
use Atom\Di\Bindings;
use Atom\Di\Injector;

$bindings = Bindings::create()->value(Clock::class, new SystemClock());
$report = Injector::create($bindings)->get(Report::class);
```

In this example, `Report` declares a `Clock` constructor parameter. Use an `InjectionContext` to share scoped services across resolutions in one operation.

## Bind services and choose lifetimes

```php
use Atom\Di\Bindings;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;

$bindings = Bindings::create();
$bindings->bind(Clock::class)->to(SystemClock::class)->singleton();
$bindings->bind(RequestState::class)->toSelf()->scoped();
$bindings->bind('report.timezone')->toValue('UTC');
$bindings->bind('clock')->toExisting(Clock::class);
$bindings->bind(ReportWriter::class)->toFactory(
    static fn (Injector $injector, InjectionContext $context): ReportWriter =>
        new ReportWriter($injector->get(Clock::class, $context))
)->transient();

$injector = Injector::create($bindings);
$context = new InjectionContext();
$state = $injector->get(RequestState::class, $context);
$sameState = $injector->get(RequestState::class, $context);
```

`Bindings::type()`, `value()`, `factory()`, and `existing()` are shortcuts
for the same registrations. Type and factory bindings are transient by default.
An alias resolves its target with the target's lifetime. Use one context per
request, job, or other operation. You can also seed the context with an existing
value using `$context->set(RequestState::class, $state)`.

## Dispose services

Implement `Atom\Di\Disposable` with a public `dispose(): void` method on a
service that owns resources. Register it normally. Only resolved instances
are tracked, and aliases share the original instance's lifetime.

| Service | Owner |
| --- | --- |
| Singleton | Injector that owns the registration |
| Scoped | Current injection context |
| Transient, including autowired types | Current context or the singleton being constructed |
| Value binding or `$context->set()` | Caller |

A factory transfers ownership of its result to DI. Use a value binding for
an externally owned object. Without an explicit context, a standalone
lookup gets fresh scoped instances and the injector owns their disposal.

```php
$injector = new Atom\Di\Injector($bindings);
try {
    $context = new Atom\Di\InjectionContext();
    try {
        $injector->withContext($context, static function () use ($injector): void {
            $injector->get(ReportWriter::class)->write();
        });
    } finally {
        $context->dispose();
    }
} finally {
    $injector->dispose();
}
```

`withContext()` makes implicit lookups use that context until the callback
returns or throws. It restores the previous context and leaves disposal to
the caller. Dispose child injectors before their parent. Each owner releases
services once in reverse creation order and rejects further resolutions.
If disposal fails, the remaining services still run and the first failure
is rethrown. Repeated disposal is harmless.

## Inject named values and invoke callables

Use `#[Inject]` for a named token. Pass named arguments to `instantiate()` or
`invoke()` when the caller should supply a parameter directly.

```php
use Atom\Di\Attributes\Inject;

final class Report
{
    public function __construct(
        public Clock $clock,
        #[Inject('report.timezone')]
        public string $timezone
    ) {
    }
}

$report = $injector->instantiate(Report::class, ['timezone' => 'Europe/Sarajevo'], $context);
$result = $injector->invoke(
    static fn (ReportWriter $writer, Report $report) => $writer->write($report),
    ['report' => $report],
    $context
);
```

## Compose providers and child injectors

Implement `ServiceProviderInterface::register(Bindings $bindings): void` to group
registrations by feature. The registry accepts provider instances or class names
that can be constructed without arguments. Use `bindings()` to obtain a fresh
set of registrations, `register($bindings)` to populate an existing set, or
`injector()` to build an injector directly.

```php
use Atom\Di\ServiceProviderRegistry;

$injector = ServiceProviderRegistry::create()
    ->add(ReportingServices::class)
    ->injector();

$overrides = Bindings::create()->value(Clock::class, new FrozenClock());
$testInjector = $injector->createChild($overrides);
```

To wrap a registered service, install a decorated provider in the same bindings
before resolving scoped services for the request.

```php
$bindings->setProvider($injector->decoratedProvider(
    Clock::class,
    static fn(Clock $clock) => new TracingClock($clock)
));
```

The provider keeps its lifetime. Factories stay lazy, while existing singleton
instances and bound values are wrapped immediately.

Use child injectors to override selected tokens. A singleton inherited from the
parent is resolved by the parent with its own dependencies. Register a service in
the child if that service should be constructed using the child's overrides.

## Match unregistered types

Use a type factory when a family of classes follows the same construction rule.
`TypeInfo` can match a namespace, base class, or attribute. The factory receives
the requested class name, injector, and active context.

```php
use Atom\Di\TypeFactory;
use Atom\Di\TypeInfo;

$bindings->addTypeFactory(TypeFactory::match(
    static fn (TypeInfo $type): bool => $type->hasAttribute(UseReportingTimezone::class),
    static fn (string $class, Injector $injector, InjectionContext $context): object =>
        $injector->instantiate(
            $class,
            ['timezone' => $injector->get('report.timezone', $context)],
            $context
        )
));
```

Here the attribute marks classes with a `timezone` constructor parameter.
`instantiate()` constructs the class directly. Use it inside the factory to
avoid resolving the same token again through `get()`.

## Supported API

| Area | Contract |
| --- | --- |
| Registration | Use `Bindings` to register types, values, factories, and aliases. Type and factory bindings support transient, singleton, and scoped lifetimes. `Provider` also supports building an injector from an iterable of registrations. |
| Resolution | Use `Injector::get()` to look up a token or autowire a concrete class, `instantiate()` to construct a class with named arguments, and `invoke()` to inject arguments into a callable. `has()` checks for a registered token or an existing class. |
| Arguments | Named arguments take precedence over `#[Inject]` and type-based resolution. A missing dependency resolved by nullable type can fall back to `null`. Resolution failures propagate, and an explicit `#[Inject]` token must resolve. |
| Composition | Use `ServiceProviderInterface` and `ServiceProviderRegistry` to group registrations. A child injector can override bindings and inherits its parent's singleton when resolving an inherited binding. |
| Lifetimes | Transient services are resolved on each lookup. Singletons are cached per injector that owns the binding. Replacing a binding invalidates its singleton for future lookups. Use an `InjectionContext` to share scoped services across an operation and supply pre-resolved values. A singleton cannot capture a scoped service. |
| Type factories | Use `TypeFactory::match()` and `TypeInfo` to construct matching unregistered types. Lookup checks explicit providers first, then factories from local `Bindings`, factories registered directly on the injector, and finally inherited factories. |
| Errors | Catch `DependencyResolutionException` for dependency resolution errors. `CircularDependencyException` and `ScopedDependencyException` report invalid dependency graphs. Integrations can extend `UnrecoverableDependencyException` to propagate a domain-specific failure unchanged. |

Provider factories receive the owning injector and the active context. Forward the context when a factory resolves dependencies. DI manages the resolution stack and binding revision bookkeeping internally.

An inherited scoped binding shares its cached instance with the parent in the same context. A child override has its own scoped instance. Use the injector to resolve scoped services and `InjectionContext::set()`, `has()`, and `get()` to manage explicit context values.
