# Events and listeners

[Atom Framework](Index.md)

Events are ordinary PHP objects. A listener class can handle several events.
Place each class in its own file under your application's PSR-4 namespace.

```php
namespace App\Events;

final readonly class ArticlePublished
{
    public function __construct(public int $articleId) {}
}

final readonly class ArticleDeleted
{
    public function __construct(public int $articleId) {}
}
```

## Handle several events in one class

Mark each handler with `#[Listen]`. Atom reads its parameter type at registration.
Use a union to run the same method for either event.

```php
namespace App\Listeners;

use App\Events\ArticleDeleted;
use App\Events\ArticlePublished;
use Atom\Events\Attributes\Listen;
use Psr\Log\LoggerInterface;

final readonly class ArticleListener
{
    public function __construct(private LoggerInterface $logger) {}

    #[Listen]
    public function published(ArticlePublished $event): void
    {
        $this->logger->info("Article published", ["id" => $event->articleId]);
    }

    #[Listen]
    public function changed(ArticlePublished|ArticleDeleted $event): void
    {
        $this->logger->info("Article list changed", ["id" => $event->articleId]);
    }
}
```

Use a public instance method with exactly one non-nullable event parameter.
Only attributed methods participate in `register()`. Register a single-purpose
listener explicitly with `listen()` and implement `__invoke()`.

```php
namespace App\Listeners;

use App\Events\ArticlePublished;

final class NotifySubscribers
{
    public function __invoke(ArticlePublished $event): void
    {
        // Notify subscribers using $event->articleId.
    }
}
```

## Enable and register listeners

Add these hooks to your application. The logging example assumes you have
configured a PSR-3 logger. The Events provider itself requires no logger.

```php
use App\Events\ArticleDeleted;
use App\Events\ArticlePublished;
use App\Listeners\ArticleListener;
use App\Listeners\NotifySubscribers;
use Atom\Di\ServiceProviderRegistry;
use Atom\Events\EventRegistry;
use Atom\Events\EventServices;
use Atom\Logging\Log;

protected function services(ServiceProviderRegistry $providers): void
{
    $providers->add(EventServices::class);
}

protected function events(EventRegistry $events): void
{
    $events->register(ArticleListener::class);
    $events->listen(ArticlePublished::class, NotifySubscribers::class);
    $events->listen(ArticleDeleted::class, static function (ArticleDeleted $event): void {
        Log::info("Article deleted", ["id" => $event->articleId]);
    });
}
```

The second argument of `listen()` can also be a list of invokable class names
and closures. Modules can use `$context->events()->register(ArticleListener::class)`
in their `register()` method. Application registrations run before module registrations.
Run `php atom events:list` to inspect all registrations without creating listeners.

## Dispatch

Inject `Atom\Events\EventDispatcher` into a request handler or use the facade
after application initialization.

```php
use App\Events\ArticlePublished;
use Atom\Events\Event;

Event::dispatch(new ArticlePublished(42));
```

Both forms share the active HTTP request scope. Atom resolves listener classes
through DI when their event fires. Normal DI lifetimes apply. Bind a listener as
scoped to share its instance between methods and dispatches in one request.

Listeners run synchronously in registration order and receive the same event
object. Later listeners see changes to the object's properties. Reassigning a
listener's parameter only affects that listener, even when passed by reference.
Only the exact event class matches. Dispatching an event with no listeners
does nothing. If a listener throws, dispatch stops and the exception reaches the caller.
