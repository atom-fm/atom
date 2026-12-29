# Atom Page and framework adapter releases

The [split workflow](../.github/workflows/publish-packages.yml) syncs the library sources to separate GitHub repositories. Composer takes each stable version from the tag on its own repository. A monorepo version tag triggers unrelated releases and does not tag these six libraries.

| Source | Split repository | Tag | Requires |
| --- | --- | --- | --- |
| [Page](page/CHANGELOG.md) | `atom-fm/page` | `v1.1.0` | PHP 8.4 |
| [Yii 2](yii2/CHANGELOG.md) | `atom-fm/yii2` | `v0.1.0` | Page ^1.1, Yii 2 |
| [Yii 3](yii3/CHANGELOG.md) | `atom-fm/yii3` | `v0.1.0` | Page ^1.1, Yii 3 HTTP and router providers |
| [Symfony](symfony/CHANGELOG.md) | `atom-fm/symfony` | `v0.1.0` | Page ^1.1, Symfony 7.4 |
| [Laravel](laravel/CHANGELOG.md) | `atom-fm/laravel` | `v0.1.0` | Page ^1.1, Laravel 12 |
| [Slim](slim/CHANGELOG.md) | `atom-fm/slim` | `v0.1.0` | Page ^1.1, Slim 4 and a PSR-7 implementation |

## Preflight

Run `composer validate --strict`, `composer install`, `composer audit --locked` and `composer test` in each package. Run the [five browser integrations](../apps/readme.md#browser-integration-tests). The adapter path repositories model Page 1.1.0 locally. The splitter removes those paths and lockfiles while retaining Asset Packagist for standalone Yii 2 development.

## Release order

1. Merge the reviewed changes to master. Check that the Page split commit references the intended monorepo revision. Tag that split commit `v1.1.0` in `atom-fm/page`. Verify that `composer show --all atom-fm/page 1.1.0` resolves from Packagist outside the monorepo.
2. Create the five public adapter repositories under `atom-fm` with `master` as their default branch. Grant the existing package publisher write access to those repositories. Set the monorepo Actions variable `PUBLISH_FRAMEWORK_ADAPTERS` to `true` and run **Publish packages** on master. Keep the variable enabled for subsequent syncs.
3. Inspect each split manifest. Confirm the stable Page constraint, PSR-4 namespace, license and absence of local paths. Run the standalone tests in fresh split checkouts. Register each repository with Packagist and enable automatic updates. The workflow input `verify_packagist_hooks` can send empty commits to verify the hooks.
4. Tag each verified adapter split commit `v0.1.0`. Confirm each version appears on Packagist and run its README install command in a fresh host project with default stable resolution. Check the installed Page version and run `composer audit`.
