# Database 2.0 release order

Publish SQL 2.0 first, then ORM 2.0, then Database 2.0. Wait for each
version to resolve on Packagist before releasing its dependents. The
monorepo tag workflow tags Framework only among the library packages.

Framework 0.5 supports the new database classes. Database remains optional.
Applications using the integration need Framework 0.5 and Database 2.0
together. Update SQL imports from `Atom\Database\Sql` to `Atom\Sql` and
ORM imports such as `Atom\Database\Model` to `Atom\Orm\Model`.

The starter publish step runs only when `apps/starter/composer.dist.lock`
exists. The previous lock pinned Framework 0.4 and Database 1.x and has
been removed. This keeps the published starter on its last working release
while Framework 0.5 is in development. Once Framework 0.5 and Database 2.0
resolve on Packagist, generate a fresh distribution lock from the repository
root. Keep the local path lock separate.

```sh
cd apps/starter
export COMPOSER=composer.dist.json
composer update --no-install --no-scripts
composer validate --strict
composer install --dry-run --no-scripts
unset COMPOSER
```

Review and commit the distribution lock. Pushing it to master resumes
Starter publication with strict validation and installation from the lock.
