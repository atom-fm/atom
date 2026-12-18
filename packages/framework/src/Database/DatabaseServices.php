<?php

declare(strict_types=1);

namespace Atom\Database;

use Atom\Orm\Db;
use Atom\BootstrapProviderInterface;
use Atom\Bootstrappers;
use Atom\Config\Config;
use Atom\Console\ConsoleCommandProviderInterface;
use Atom\Console\ConsoleCommandSources;
use Atom\Console\FileTemplateRenderer;
use Atom\Database\Schema\Reset\ResetterInterface;
use Atom\Orm\EntityMetadataFactory;
use Atom\Orm\PdoConnection;
use Atom\Orm\RowHydrator;
use Atom\Database\Lock\LockManagerInterface;
use Atom\Database\Migration\MigrationRepository;
use Atom\Database\Migration\MigrationCreator;
use Atom\Database\Migration\MigrationDiscovery;
use Atom\Database\Migration\MigrationOptions;
use Atom\Database\Migration\MigrationRepositoryInterface;
use Atom\Database\Migration\Migrator;
use Atom\Di\Bindings;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderInterface;
use Atom\Database\Seeder\SeederDiscovery;
use Atom\Database\Seeder\SeederCreator;
use Atom\Database\Seeder\SeederOptions;
use Atom\Database\Seeder\SeederRunner;
use Atom\Support\Paths;

final readonly class DatabaseServices implements ServiceProviderInterface, ConsoleCommandProviderInterface, BootstrapProviderInterface
{
    public function __construct(
        private DriverInterface $driver,
        private MigrationOptions $migrations = new MigrationOptions(),
        private SeederOptions $seeders = new SeederOptions()
    ) {
    }

    public static function fromConfig(Config $config, Paths $paths): self
    {
        $database = $config->options(DatabaseConfig::class);
        $driver = (new DatabaseDriverFactory($paths->resolve("@root")))->create($database);
        self::prepareStorage($database, $paths);

        return new self(
            $driver,
            new MigrationOptions($paths->resolve("@migrations")),
            new SeederOptions($paths->resolve("@seeders"))
        );
    }

    public function register(Bindings $bindings): void
    {
        $bindings->value(DriverInterface::class, $this->driver);

        $bindings->bind(Connection::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(PdoConnection::class)
            ->toFactory(fn(Injector $injector): Connection => $injector->get(Connection::class))
            ->singleton();

        $bindings->bind(EntityMetadataFactory::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(RowHydrator::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(Db::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(ResetterInterface::class)
            ->toFactory(fn(Injector $injector): ResetterInterface => $injector->get(DriverInterface::class)->resetter())
            ->singleton();

        $bindings->bind(MigrationOptions::class)
            ->toValue($this->migrations);

        $bindings->bind(MigrationRepositoryInterface::class)
            ->to(MigrationRepository::class)
            ->singleton();

        $bindings->bind(LockManagerInterface::class)
            ->toFactory(fn(Injector $injector): LockManagerInterface => $injector
                ->get(DriverInterface::class)
                ->lockManager($injector->get(Connection::class)))
            ->singleton();

        $bindings->bind(MigrationDiscovery::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(MigrationCreator::class)
            ->toFactory(fn(Injector $injector): MigrationCreator => new MigrationCreator(
                $injector->get(MigrationOptions::class),
                $injector->get(FileTemplateRenderer::class)
            ))
            ->singleton();

        $bindings->bind(Migrator::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(SeederOptions::class)
            ->toValue($this->seeders);

        $bindings->bind(SeederDiscovery::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(SeederCreator::class)
            ->toFactory(fn(Injector $injector): SeederCreator => new SeederCreator(
                $injector->get(SeederOptions::class),
                $injector->get(FileTemplateRenderer::class)
            ))
            ->singleton();

        $bindings->bind(SeederRunner::class)
            ->toFactory(fn(Injector $injector): SeederRunner => new SeederRunner(
                $injector,
                $injector->get(SeederDiscovery::class),
                $injector->get(SeederOptions::class)
            ))
            ->singleton();
    }

    public function consoleCommands(ConsoleCommandSources $commands): void
    {
        $commands->add(__DIR__ . "/Migration/Commands", __NAMESPACE__ . "\\Migration\\Commands");
        $commands->add(__DIR__ . "/Seeder/Commands", __NAMESPACE__ . "\\Seeder\\Commands");
    }

    public function bootstrappers(Bootstrappers $bootstrappers): void
    {
        $bootstrappers->add(new ModelDatabaseBootstrapper());
    }

    private static function prepareStorage(DatabaseConfig $database, Paths $paths): void
    {
        if (strtolower($database->driver) !== "sqlite" || $database->database === ":memory:") {
            return;
        }

        $directory = dirname($paths->resolveFrom("@root", $database->database));
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
    }
}
