<?php

declare(strict_types=1);

use Atom\Database\Migration\Migration;
use Atom\Database\Schema\Schema;
use Atom\Database\Schema\Table;

return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->batch(static function (Schema $batch): void {
            $batch->create("articles", static function (Table $table): void {
                $table->id();
                $table->string("title")->unique();
                $table->string("status")->default("draft")->index();
            });
            $batch->create("citations", static function (Table $table): void {
                $table->string("article_title");
                $table->foreignKey("article_title", "articles", "title");
            });
        });
    }

    public function down(Schema $schema): void
    {
        $schema->drop("citations");
        $schema->drop("articles");
    }
};
