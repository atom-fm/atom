<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

use Atom\Database\Connection;
use Atom\Di\Bindings;
use Atom\Di\Injector;
use Atom\Di\Provider;
use Atom\Di\ProviderLifetime;
use Atom\Orm\PdoConnection;
use Psr\Log\LoggerInterface;
use WeakMap;

/** @internal Decorators may outlive the request that first resolved their services. */
final class DevToolsCapture
{
    public ?LogBuffer $logs = null;
    public ?QueryLog $queries = null;
    /** @var array<string, Provider> */
    private array $decorated = [];
    /** @var WeakMap<PdoConnection, bool> */
    private WeakMap $singletons;

    public function __construct()
    {
        $this->singletons = new WeakMap();
    }

    /** Install after modules register, so Logging and DevTools can be added in either order. */
    public function install(Bindings $bindings, Injector $injector): void
    {
        $tokens = [LoggerInterface::class];
        if ($bindings->has(PdoConnection::class)) {
            $tokens[] = PdoConnection::class;
            if ($bindings->has(Connection::class)) {
                $tokens[] = Connection::class;
            }
        }
        foreach ($tokens as $token) {
            $provider = $bindings->providers()[$token] ?? null;
            if ($provider !== null && $provider === ($this->decorated[$token] ?? null)) {
                continue;
            }
            $decorated = match (true) {
                $provider === null => Provider::value(LoggerInterface::class, new DevToolsLogger($this, null)),
                $token === LoggerInterface::class => $injector->decoratedProvider($token,
                    fn(LoggerInterface $logger) => new DevToolsLogger($this, $logger)),
                default => $injector->decoratedProvider($token,
                    fn(PdoConnection $connection) => $this->observe($connection, $provider->lifetime)),
            };
            $bindings->setProvider($decorated);
            $this->decorated[$token] = $decorated;
        }
    }

    public function startQueries(QueryLog $queries): void
    {
        $this->queries = $queries;
        foreach ($this->singletons as $connection => $_) {
            $queries->attach($connection);
        }
    }

    private function observe(PdoConnection $connection, ProviderLifetime $lifetime): PdoConnection
    {
        if ($lifetime === ProviderLifetime::Singleton) {
            $this->singletons[$connection] = true;
        }
        $this->queries?->attach($connection);
        return $connection;
    }
}
