# Release notes

## 0.9.0

- Add ApplicationState, ApplicationLifecycle, RequestScope and deterministic shutdown. Request cleanup runs independently for nested requests. DI disposes owned services when their scope ends.
- Support persistent FrankenPHP workers with configurable recycling. Roll back unfinished database work and close sessions reopened during streaming.
- Use shared view state from Page 1.7. Requires DI 1.3 and ORM 2.3.1 or compatible newer releases.

## 0.8.0

- Require atom-fm/page ^1.6 and encrypt JSON directly to avoid double Base64URL encoding.
- Bound session history by both ATOM_STATE_HISTORY_COUNT (32) and ATOM_STATE_HISTORY_BYTES (1048576). The oldest snapshots expire first. A snapshot exceeding the budget raises LengthException.
- Upgrade all workers together. The new reader accepts older encrypted snapshots, but older workers cannot restore the updated format. See the [configuration guide](readme.md#page-state).

## 0.7.0

- Native pages now authenticate browser snapshots before restoring state. Reload open pages after upgrading. Unsigned snapshots are rejected.
- Set ATOM_STATE_KEY to a private 64-character hex key for stateless deployments or register SessionServices for a per-session key.
- Choose page or session storage and optional AES-256-GCM encryption. Custom stores implement PageStateStoreInterface. See the [configuration guide](readme.md#page-state).
