<?php

declare(strict_types=1);

return [
    'yiisoft/yii-console' => ['commands' => require __DIR__ . '/commands.php'],
    'yiisoft/db-migration' => [
        'sourceNamespaces' => ['App\\Migration'],
        'newMigrationNamespace' => 'App\\Migration',
    ],
];
