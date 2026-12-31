# Release notes

## 0.7.0

- Native pages now authenticate browser snapshots before restoring state. Reload open pages after upgrading. Unsigned snapshots are rejected.
- Set ATOM_STATE_KEY to a private 64-character hex key for stateless deployments or register SessionServices for a per-session key.
- Choose page or session storage and optional AES-256-GCM encryption. Custom stores implement PageStateStoreInterface. See the [configuration guide](readme.md#page-state).
