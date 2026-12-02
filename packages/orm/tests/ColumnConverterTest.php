<?php

declare(strict_types=1);

namespace Atom\Tests\Database\Converters;

use Atom\Database\{Db, Model};
use Atom\Database\Orm\Attributes\{Column, PrimaryKey, Table};
use Atom\Database\Orm\Converter\JsonArrayConverter;
use Atom\Database\Orm\{EntityMetadataFactory, PdoConnection, RowHydrator};
use Atom\Database\Sql\Compiler\SqliteCompiler;
use InvalidArgumentException;
use JsonException;
use PDO;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ColumnConverterTest extends TestCase
{
    private function database(): Db
    {
        $db = new Db(new PdoConnection(new PDO("sqlite::memory:"), new SqliteCompiler()));
        $db->execute("CREATE TABLE converted (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, preferences TEXT NULL)");
        ConvertedModel::useConnection($db);
        return $db;
    }

    protected function tearDown(): void { ConvertedModel::useConnection(null); }

    public function testListsNullAndEmptyArraysRoundTripWithoutFloatOrObjectShapeLoss(): void
    {
        $cast = new JsonArrayConverter();
        self::assertNull($cast->fromDatabase(null));
        self::assertNull($cast->toDatabase(null));
        self::assertSame([], $cast->fromDatabase("[]"));
        self::assertSame("[]", $cast->toDatabase([]));
        self::assertSame('["AL",1.0,{"nested":{}}]', $cast->toDatabase($cast->fromDatabase('["AL",1.0,{"nested":{}}]')));
    }

    public function testMalformedJsonIncludingEmptyStringIsNotSilentlyNull(): void
    {
        foreach (["", "[broken"] as $json) {
            try { (new RowHydrator())->hydrate(ConvertedModel::class, ["preferences" => $json]); self::fail("Malformed JSON accepted."); }
            catch (JsonException) {}
        }
        self::assertTrue(true);
    }

    public function testNonArrayJsonAndAssociativePhpArraysAreRejected(): void
    {
        $cast = new JsonArrayConverter();
        foreach (["{}", "null", "42", '"text"'] as $json) {
            try { $cast->fromDatabase($json); self::fail("Non-array JSON accepted."); } catch (UnexpectedValueException) {}
        }
        $this->expectException(UnexpectedValueException::class);
        $cast->toDatabase(["state" => "AL"]);
    }

    public function testSavePartialModelsAndDirtyCheckingUseConvertedStorageValues(): void
    {
        $db = $this->database();
        $model = new ConvertedModel(); $model->name = "Carrier"; $model->preferences = ["AL"]; $model->save();
        self::assertSame('["AL"]', $db->scalar("SELECT preferences FROM converted"));
        $db->execute("UPDATE converted SET preferences = '[ \"AL\" ]'");
        $loaded = ConvertedModel::query()->first();
        self::assertSame(["AL"], $loaded->preferences);
        self::assertSame([], $loaded->changedValues());
        self::assertSame(0, $loaded->save());
        $loaded->preferences[] = "FL";
        self::assertSame(["preferences" => '["AL","FL"]'], $loaded->changedValues());
        self::assertSame(1, $loaded->save());
        self::assertSame([], $loaded->changedValues());
        $partial = ConvertedModel::query()->columns("id", "name")->first();
        $partial->name = "Updated"; $partial->save();
        self::assertSame('["AL","FL"]', $db->scalar("SELECT preferences FROM converted"));
        $partial->preferences = []; $partial->save();
        self::assertSame("[]", $db->scalar("SELECT preferences FROM converted"));
        $partial->preferences = null; $partial->save();
        self::assertNull($db->scalar("SELECT preferences FROM converted"));
    }

    public function testPlainEntitiesProjectionsAndRawRowsHaveExplicitBoundaries(): void
    {
        $db = $this->database();
        $entity = new ConvertedEntity(); $entity->name = "Plain"; $entity->preferences = ["NY"];
        $db->insert($entity); $entity->preferences = ["CA"]; $db->update($entity);
        $query = ConvertedModel::query();
        self::assertSame(["CA"], $query->asProjection(ConvertedProjection::class)->first()->preferences);
        self::assertSame('["CA"]', $query->asRows()->first()->preferences);
        self::assertSame('["CA"]', $query->asArrays()->first()["preferences"]);
        ConvertedModel::updateById($entity->id, ["preferences" => '["TX"]']);
        self::assertSame(["TX"], ConvertedModel::query()->first()->preferences);
    }

    public function testInvalidConverterDeclarationsFailAtMetadataBuild(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new EntityMetadataFactory())->for(InvalidConverterEntity::class);
    }
}

#[Table("converted")]
final class ConvertedModel extends Model
{
    #[PrimaryKey] public int $id;
    #[Column] public string $name;
    #[Column(converter: JsonArrayConverter::class)] public ?array $preferences = null;
}

#[Table("converted")]
final class ConvertedEntity
{
    #[PrimaryKey] public int $id;
    #[Column] public string $name;
    #[Column(converter: JsonArrayConverter::class)] public ?array $preferences = null;
}

final class ConvertedProjection
{
    #[Column(converter: JsonArrayConverter::class)] public ?array $preferences = null;
}

final class InvalidConverterEntity
{
    #[Column(converter: \stdClass::class)] public ?array $preferences = null;
}
