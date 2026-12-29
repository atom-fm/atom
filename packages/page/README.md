# Atom Page

`atom-fm/page` provides URI bindings, state serialization, and action dispatch for plain PHP models. It requires PHP 8.4.

- `#[Uri]` declares named URI values. `UriBindings::collect()` gives the host router values and defaults for URL generation. The host supplies its own request hydration and URL generation.
- `#[State]` declares values to carry between requests. `StateSerializerInterface` defines serialization for plain objects. `JsonStateSerializer` reads and writes the existing Atom base64url JSON format. The encoding provides no integrity or authorization guarantees. Keep authoritative data on the server and choose how to protect or store state in the host application.
- `#[PageAction]` declares callable methods and their HTTP methods. `PageActionParser` parses an expression into a `PageActionCall`. `PageActionDispatcher` resolves and invokes the annotated method described by that call. Hosts can implement `PageActionInvokerInterface` to bind arguments and resolve services through their own container.

## Shared page lifecycle

Yii 2, Yii 3, Symfony, Laravel and Slim use `PageLifecycle`. The host binds route values, checks the HTTP method and CSRF token, and passes only the method and raw form action in `PageRequest`. It supplies the previous session value, a native response class or interface, a render callback and a callback to save or remove state. No HTTP package is required.

`$lifecycle->key` is an instance property derived from the model class, optional route scope and URI bindings. Use the same key for reading and writing. The lifecycle restores state before dispatch. GET and HEAD render without invoking actions. POST accepts an `_action` expression such as `save`, `add(2)` or `cart.add(2)`.

```php
use Atom\Page\PageAction;

final class Cart
{
    public int $quantity = 0;

    #[PageAction]
    public function add(int $amount): void
    {
        $this->quantity += $amount;
    }
}
```

Initialize a public `Cart $cart` property on the page and submit `cart.add(2)`. Mark the property with `#[State]` to persist its public data. The serializer restores nested public fields with concrete class types recursively, including backed enums. It reuses initialized objects, including those held by readonly properties. Arrays remain arrays. Keep services and request objects out of serialized state. Each target segment must be an initialized public instance property containing an object. Only public methods annotated for the request method can run. Validate business rules and permissions in the application.

The default dispatcher checks positional arguments, including optional and variadic parameters. Quoted strings, integers, floats, booleans and null retain their types. Invalid input raises `InvalidPageActionInputException`, which the adapters map to HTTP 400. Exceptions inside an action propagate.

Returning null or void renders the page. Returning a native response skips rendering. Both paths serialize state after successful completion, including redirects. A null value passed to the storage callback clears previous state.

## Install

The shared lifecycle is in the local 1.1 development version. The examples use Composer path repositories. The published 1.0 release provides the lower-level runtime.

```bash
composer require atom-fm/page:^1.0
```

## Test in isolation

The runtime requires only PHP. PHPUnit is a development dependency. From this directory run:

~~~bash
composer install
composer test
~~~

The tests exercise plain PHP models and check that the manifest declares only PHP as a runtime requirement. Host-specific argument binding and service resolution belong in the host's invoker. Request handling, session storage, and rendering belong to the host.
