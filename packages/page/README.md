# Atom Page

`atom-fm/page` provides URI bindings, state serialization, and action dispatch for plain PHP models. It requires PHP 8.4.

- `#[Uri]` declares named URI values. `UriBindings::collect()` gives the host router values and defaults for URL generation. The host supplies its own request hydration and URL generation.
- `#[State]` declares values to carry between requests. `StateSerializerInterface` defines serialization for plain objects. `JsonStateSerializer` reads and writes the existing Atom base64url JSON format. The encoding provides no integrity or authorization guarantees. Keep authoritative data on the server and choose how to protect or store state in the host application.
- `#[PageAction]` declares callable methods and their HTTP methods. `PageActionParser` parses an expression into a `PageActionCall`. `PageActionDispatcher` resolves and invokes the annotated method described by that call. Hosts can implement `PageActionInvokerInterface` to bind arguments and resolve services through their own container.

The host creates the model, applies its request and security checks, restores state, dispatches the action, and renders the result. Atom Framework adapts its existing Page lifecycle to this runtime. The Yii3 catalogue uses it with session-backed state.

## Install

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
