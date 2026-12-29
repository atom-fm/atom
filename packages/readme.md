# Packages

This directory contains independently installable Composer package sources.

- `sql/` is the standalone `atom-fm/sql` query builder and dialect compilers.
- `orm/` is the standalone `atom-fm/orm` mapping and persistence library built on SQL and PDO.
- `validation/` is the standalone `atom-fm/validation` library for schemas, rules, and attribute validation.
- `framework/` is the core `atom-fm/framework` library.
- `components/` is the optional `atom-fm/components` widget library and its CSS and JavaScript.
- `lucide/` is the optional `atom-fm/lucide` icon resolver and SVG catalogue.
- [`page/`](page/README.md) provides the shared page lifecycle, action dispatch, URI bindings and state serialization.
- [`yii1/`](yii1/README.md) integrates Atom Pages, templates, components and client scripts with Yii 1.1.
- [`yii2/`](yii2/README.md) integrates Atom Pages, templates, components and assets with Yii 2.
- [`slim/`](slim/README.md) integrates Atom Pages, views, components and client assets with Slim 4.
- [`laravel/`](laravel/README.md) supports Atom Pages, Blade blocks, views and client assets in Laravel 12.
- [`symfony/`](symfony/README.md) provides Atom views, components, client scripts and pages for Symfony 7.4.
- [`yii3/`](yii3/README.md) integrates Atom views, components, client scripts and pages with Yii 3.
- `starter/` is the `atom-fm/starter` project template.

New directories belong here only when they need an independent Composer identity and release lifecycle. Framework feature modules remain under `framework/src/Modules` until that need is concrete.

Published repositories can be generated from these directories without changing the monorepo development layout. See the [Page and adapter release checklist](RELEASING.md).
