<?php

declare(strict_types=1);

namespace Atom\Database;

use Atom\ApplicationLifecycle;
use Atom\Orm\DefaultDatabase;
use Atom\Orm\Db;
use Atom\Orm\Model;
use Atom\BootstrapperInterface;
use Atom\Di\Injector;

final readonly class ModelDatabaseBootstrapper implements BootstrapperInterface
{
    public function bootstrap(Injector $injector): void
    {
        $db = $injector->get(Db::class);
        Model::useDb($db);
        $lifecycle = $injector->get(ApplicationLifecycle::class);
        $lifecycle->onRequestEnd($db->connection()->rollBackIfActive(...));
        $lifecycle->onShutdown(static fn() => DefaultDatabase::clearIfCurrent($db));
        $lifecycle->onShutdown($db->connection()->disconnect(...));
    }
}
