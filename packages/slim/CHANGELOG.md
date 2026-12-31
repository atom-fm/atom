# Release notes

## 0.3.0

- Discover pages with `#[PageRoute]`, bind typed inputs, and synchronize `#[Uri]` properties with browser history. Existing integration entry points remain available.

## 0.1.0

Register asset routes in Slim 4 and render pages with the PSR-7 responder. The adapter uses PHP sessions and checks CSRF tokens before dispatching actions.

This initial release requires PHP 8.4 or later in the PHP 8 series and Atom Page 1.1. It supports typed action arguments, nested actions and session-backed state. See the [installation and setup guide](README.md).
