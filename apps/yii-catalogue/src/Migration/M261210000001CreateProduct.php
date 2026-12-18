<?php

declare(strict_types=1);

namespace App\Migration;

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;
use Yiisoft\Db\Migration\TransactionalMigrationInterface;

final class M261210000001CreateProduct implements RevertibleMigrationInterface, TransactionalMigrationInterface
{
    public function up(MigrationBuilder $b): void
    {
        $column = $b->columnBuilder();
        $b->createTable('product', [
            'id' => $column::primaryKey(autoIncrement: false),
            'name' => $column::text()->notNull(),
            'description' => $column::text()->notNull(),
            'price_cents' => $column::integer()->notNull()->check('price_cents >= 0'),
        ]);
    }

    public function down(MigrationBuilder $b): void
    {
        $b->dropTable('product');
    }
}
