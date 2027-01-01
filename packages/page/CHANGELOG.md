# Release notes

## 1.7.0

- Share view state across native Atom and the six framework integrations. Choose signed or encrypted browser snapshots, or session snapshots with optional encryption and bounded history.
- Add request-independent state management and session interfaces. Fresh GETs start new snapshots and tabs can update independently.
- Upgrade native Atom Framework 0.7 or 0.8 to 0.9 alongside Page. The state store classes moved from Framework into Page.

## 1.6.0

- Add RawJsonStateSerializerInterface and implement it in JsonStateSerializer for transports that encode their own payloads.
- Preserve the existing Base64URL format for serialize() and deserialize().

## 1.5.0

- Add opt-in PageDiscoveryCache for compiled page routes. Cached routes can load the matched page file on demand.
- Use a private ATOM_PAGE_CACHE_DIR per deployment and rotate it when page routes change.

## 1.4.0

- Provide Atom\Page\FormModel in this package for native Atom and the six framework adapters.
- Bind explicitly marked models on page actions and keep nested submissions isolated to their target. Existing unannotated form properties remain supported.

## 1.3.0

- Share page discovery, route compilation, typed path and query binding, template resolution and two-way URI synchronization across frameworks.

## 1.1.0

- Use `PageRequest` and `PageLifecycle` to share state restoration, POST dispatch, rendering and persistence across hosts. A native redirect also saves state.
- Restore typed nested objects and backed enums from JSON. Initialized objects keep their identity, including children held by readonly properties. Nested hydration uses public instance fields.
- The default dispatcher checks argument counts and types before invoking an action. Mismatched arguments raise `InvalidPageActionInputException`. A `TypeError` inside the action still propagates. Custom invokers retain control of argument binding.

The existing base64url JSON format and PHP 8.4 requirement are unchanged. Hosts can continue using the dispatcher, URI bindings and serializer independently.

## 1.0.0

Initial standalone release with URI bindings, annotated actions and state serialization.
