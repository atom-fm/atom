<?php

declare(strict_types=1);

use Atom\Database\Migration\Migration;
use Atom\Database\Schema\Schema;
use Atom\Database\Schema\Table;

return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->batch(static function (Schema $batch): void {
            $batch->create("dbo.articles", static function (Table $table): void {
                $table->id();
                $table->string("title", 100)->unique();
                $table->string("status")->default("draft")->index();
            });
            $batch->create("dbo.citations", static function (Table $table): void {
                $table->string("title", 100);
                $table->foreignKey("title", "dbo.articles", "title");
            });
        });
        $schema->table("dbo.articles", static fn(Table $table) => $table->integer("obsolete")->default(0));
        $schema->table("dbo.articles", static fn(Table $table) => $table->dropColumn("obsolete"));
    }

    public function down(Schema $schema): void
    {
        $schema->drop("dbo.citations");
        $schema->drop("dbo.articles");
    }
};
