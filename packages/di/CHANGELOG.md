# Release notes

## 1.3.0

- Add Atom\Di\Disposable and deterministic disposal for injection contexts and injectors. Services are released once in reverse creation order. Value bindings remain caller-owned.
- Use withContext() for implicit lookups within a scope. Transient dependencies of singletons live until their owning injector is disposed.
