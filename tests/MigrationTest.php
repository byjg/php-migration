<?php
namespace Tests;

use ByJG\DbMigration\Database\SqliteDatabase;
use ByJG\DbMigration\Exception\InvalidMigrationFile;
use ByJG\DbMigration\Migration;
use ByJG\Util\Uri;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Override;

class MigrationTest extends TestCase
{
    /**
     * @var Migration
     */
    protected $object;

    #[\Override]
    public function setUp(): void
    {
        $this->object = new Migration(new Uri('mysql://localhost'), __DIR__ . '/dirstructure');
    }

    #[\Override]
    public function tearDown(): void
    {
        $this->object = null;
    }

    public function testGetBaseSql(): void
    {
        $base = $this->object->getBaseSql();
        $this->assertEquals(__DIR__ . '/dirstructure/base.sql', $base);
    }

    public function testGetBaseSqlNotFound(): void
    {
        $this->expectException(InvalidMigrationFile::class);
        $this->object = new Migration(new Uri('mysql://localhost'), __DIR__ . '/invalid');
        $this->object->getBaseSql();
    }

    public function testGetBaseSqlNotFoundAndNotRequired(): void
    {
        $this->object = new Migration(new Uri('mysql://localhost'), __DIR__ . '/invalid', false);
        $this->object->getBaseSql();
        $this->assertTrue(true);
    }

    public function testGetMigrationSql1(): void
    {
        $version = $this->object->getMigrationSql(1, 1);
        $this->assertEquals(__DIR__ . '/dirstructure/migrations/up/00001.sql', $version);
    }

    public function testGetMigrationSql2(): void
    {
        $version = $this->object->getMigrationSql(2, 1);
        $this->assertEquals(__DIR__ . '/dirstructure/migrations/up/00002.sql', $version);
    }

    public function testGetMigrationSql3(): void
    {
        $version = $this->object->getMigrationSql(12, 1);
        $this->assertEquals(__DIR__ . '/dirstructure/migrations/up/00012-dev.sql', $version);
    }

    public function testGetMigrationSql4(): void
    {
        $this->expectException(InvalidMigrationFile::class);
        $this->expectExceptionMessage("You have two files with the same version number '13'");
        $this->object->getMigrationSql(13, 1);
    }

    public function testGetMigrationSqlDown1(): void
    {
        $version = $this->object->getMigrationSql(1, -1);
        $this->assertEquals(__DIR__ . '/dirstructure/migrations/down/00001.sql', $version);
    }

    public function testGetMigrationSqlDown2(): void
    {
        $version = $this->object->getMigrationSql(2, -1);
        $this->assertEquals(__DIR__ . '/dirstructure/migrations/down/00002.sql', $version);
    }

    public function testGetMigrationSqlDown3(): void
    {
        $version = $this->object->getMigrationSql(12, -1);
        $this->assertEquals(__DIR__ . '/dirstructure/migrations/down/00012-dev.sql', $version);
    }

    public function testGetMigrationSqlDown4(): void
    {
        $this->expectException(InvalidMigrationFile::class);
        $this->expectExceptionMessage("version number '13'");
        $this->object->getMigrationSql(13, -1);
    }

    public function testGetFileContent_NonExists(): void
    {
        $this->assertEquals(
            [
                "file" => "non-existent",
                "description" => "no description provided. Pro tip: use `-- @description:` to define one.",
                "transaction" => true,
                "exists" => false,
                "checksum" => null,
                "content" => null,
            ],
            $this->object->getFileContent("non-existent")
        );
    }

    public function testGetFileContent_1(): void
    {
        $this->assertEquals(
            [
                "file" => __DIR__ . '/dirstructure/migrations/up/00001.sql',
                "description" => "this is a test",
                "transaction" => true,
                "exists" => true,
                "checksum" => "a071df89a08f72a934cb4773d521c460647a3464",
                "content" => "-- @description: this is a test\n-- @transaction: true\n",
            ],
            $this->object->getFileContent(__DIR__ . '/dirstructure/migrations/up/00001.sql')
        );
    }

    public function testGetFileContent_2(): void
    {
        $this->assertEquals(
            [
                "file" => __DIR__ . '/dirstructure/migrations/up/00002.sql',
                "description" => "another test",
                "transaction" => false,
                "exists" => true,
                "checksum" => "13c3b238409931c93a709180ed18cff08b91ce66",
                "content" => "--   @description:  another test\n--   @transaction:  false\n",
            ],
            $this->object->getFileContent(__DIR__ . '/dirstructure/migrations/up/00002.sql')
        );
    }

    public function testGetFileContent_3(): void
    {
        $this->assertEquals(
            [
                "file" => __DIR__ . '/dirstructure/migrations/up/00003.sql',
                "description" => "no description provided. Pro tip: use `-- @description:` to define one.",
                "transaction" => true,
                "exists" => true,
                "checksum" => "da39a3ee5e6b4b0d3255bfef95601890afd80709",
                "content" => "",
            ],
            $this->object->getFileContent(__DIR__ . '/dirstructure/migrations/up/00003.sql')
        );
    }

    public function testGetFileContent_4(): void
    {
        $this->assertEquals(
            [
                "file" => __DIR__ . '/dirstructure/migrations/up/00004.sql',
                "description" => "no description provided. Pro tip: use `-- @description:` to define one.",
                "transaction" => true,
                "exists" => true,
                "checksum" => "5ecdb3908de032e8c42e35350b6e161833bb3e9d",
                "content" => "-- @transaction: no\n",
            ],
            $this->object->getFileContent(__DIR__ . '/dirstructure/migrations/up/00004.sql')
        );
    }

    public function testReset(): void
    {
        $this->expectException(\PDOException::class);
        Migration::registerDatabase(SqliteDatabase::class);
        $this->object = new Migration(new Uri('sqlite:///tmp/test.db'), __DIR__ . '/dirstructure2');
        $this->object->reset();
    }

    public function testResetWithoutTransactionCheck(): void
    {
        try {
            Migration::registerDatabase(SqliteDatabase::class);
            $this->object = new Migration(new Uri('sqlite:///tmp/test.db'), __DIR__ . '/dirstructure2');
            $this->object->reset();
        } catch (\PDOException $ex) {
            $this->assertEquals(["version" => '2', "status" => "partial up"], $this->object->getCurrentVersion());
        }
    }

    public function testResetWithTransactionCheck(): void
    {
        try {
            Migration::registerDatabase(SqliteDatabase::class);
            $this->object = new Migration(new Uri('sqlite:///tmp/test.db'), __DIR__ . '/dirstructure2');
            $this->object->withTransactionEnabled();
            $this->object->reset();
        } catch (\PDOException $ex) {
            $this->assertEquals(["version" => '1', "status" => "complete"], $this->object->getCurrentVersion());
        }
    }

    public function testPartialUpdateWithDisabledTransactionInScript(): void
    {
        try {
            Migration::registerDatabase(SqliteDatabase::class);
            $this->object = new Migration(new Uri('sqlite:///tmp/test.db'), __DIR__ . '/dirstructure3');
            $this->object->withTransactionEnabled();
            $this->object->reset();
        } catch (\PDOException) {
        }
        $this->assertEquals(["version" => '1', "status" => "partial up"], $this->object->getCurrentVersion());
        $this->assertEquals(
            1,
            $this->object->getExecutor()->getScalar("SELECT count(0) FROM sqlite_master WHERE type='table' AND name='test2'")
        );
    }

    public function testRollbackWithoutDisabledTransactionInScript(): void
    {
        try {
            Migration::registerDatabase(SqliteDatabase::class);
            $this->object = new Migration(new Uri('sqlite:///tmp/test.db'), __DIR__ . '/dirstructure4');
            $this->object->withTransactionEnabled();
            $this->object->reset();
        } catch (\PDOException) {
        }
        $this->assertEquals(["version" => '0', "status" => "complete"], $this->object->getCurrentVersion());
        $this->assertEquals(
            0,
            $this->object->getExecutor()->getScalar("SELECT count(0) FROM sqlite_master WHERE type='table' AND name='test2'")
        );
    }
}
