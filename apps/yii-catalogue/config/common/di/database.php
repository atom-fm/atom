<?php

declare(strict_types=1);

use Yiisoft\Aliases\Aliases;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Sqlite\Connection;
use Yiisoft\Db\Sqlite\Driver;

return [
    ConnectionInterface::class => static fn (Aliases $aliases): Connection =>
        new Connection(new Driver('sqlite:' . (getenv("YII_CATALOGUE_DATABASE") ?: $aliases->get('@runtime/catalogue.sqlite')))),
];
