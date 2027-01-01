<?php
namespace Tests;

use ByJG\DbMigration\Database\SqliteDatabase;
use ByJG\DbMigration\Exception\InvalidMigrationFile;
use ByJG\DbMigration\Migration;
use ByJG\Util\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Override;

class MigrationTest extends TestCase
{
    /**
     * @var Migration
     */
    protected $object;

    /**
     * @var string[] The folders of createScripts()
     */
    private array $folders = [];

    #[\Override]
    public function setUp(): void
    {
        $this->object = new Migration(new Uri('mysql://localhost'), __DIR__ . '/dirstructure');
    }

    #[\Override]
    public function tearDown(): void
    {
        $this->object = null;
        foreach ($this->folders as $folder) {
            array_map(unlink(...), array_merge(glob("$folder/*.sql"), glob("$folder/migrations/*/*.sql")));
            array_map(rmdir(...), ["$folder/migrations/up", "$folder/migrations/down", "$folder/migrations", $folder]);
        }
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
                "checksum" => "55249baf6b70c1d2e9c5362de133b2371d0dc989",
                "content" => "-- @description: this is a test\n",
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
                "transaction" => true,
                "exists" => true,
                "checksum" => "f20c73a5eb4d29e2f8edae4409a2ccc2b02c6f67",
                "content" => "--   @description:  another test\n",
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

    public static function transactionDirectiveProvider(): array
    {
        return [
            'first line' => ["-- @no-transaction\nselect 1;", false],
            'no directive' => ["-- @description: test\nselect 1;", true],
            'any case' => ["-- @No-Transaction\nselect 1;", false],
            'extra spaces' => ["  --   @no-transaction  \nselect 1;", false],
            'windows line ending' => ["-- @description: test\r\n-- @no-transaction\r\nselect 1;", false],
            'after a UTF-8 BOM' => ["\u{FEFF}-- @no-transaction\nselect 1;", false],
            'after comments and blank lines' => ["\n-- @description: test\n\n-- a comment\n-- @no-transaction\nselect 1;", false],
            'no line ending' => ["-- @no-transaction", false],
            'another word' => ["-- @no-transactions\nselect 1;", true],
            'not alone on its line' => ["-- do not use @no-transaction here\nselect 1;", true],
            'followed by text' => ["-- @no-transaction is not needed\nselect 1;", true],
            'after a statement' => ["select 1; -- @no-transaction", true],
            'on a line after a statement' => ["select 1;\n-- @no-transaction", true],
            'inside a string' => ["insert into settings (value) values ('-- @no-transaction');", true],
            'inside a multiline string' => ["insert into settings (value) values ('first line\n-- @no-transaction\nlast line');", true],
            'inside a dollar-quoted string' => ["create function f() returns text as \$\$\n-- @no-transaction\nselect 'x';\n\$\$ language sql;", true],
            'inside a tagged dollar-quoted string' => ["-- @description: test\ndo \$body\$\n-- @no-transaction\nbegin end;\n\$body\$;", true],
            'inside a block comment' => ["/*\n-- @no-transaction\n*/\nselect 1;", true],
        ];
    }

    #[DataProvider('transactionDirectiveProvider')]
    public function testTransactionDirective(string $sql, bool $expected): void
    {
        $folder = $this->createScripts(['up/00001.sql' => $sql]);
        $this->assertSame($expected, $this->object->getFileContent("$folder/migrations/up/00001.sql")['transaction']);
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

    public function testTransactionIsDecidedPerScript(): void
    {
        $scripts = [
            'up/00001.sql' => "-- @no-transaction\ncreate table test1 (id int);",
            'up/00002.sql' => $this->failAfterCreating('test2'),
        ];
        $migration = $this->sqliteMigration($this->createScripts($scripts))->withTransactionEnabled();
        $this->assertFails(fn () => $migration->reset());

        // The script 1 has no transaction, the script 2 has: it was rolled back
        $this->assertEquals(["version" => '1', "status" => "complete"], $migration->getCurrentVersion());
        $this->assertTableExists(true, $migration, 'test1');
        $this->assertTableExists(false, $migration, 'test2');

        $scripts['up/00002.sql'] = "create table test2 (id int);";
        $scripts['up/00003.sql'] = "-- @no-transaction\n" . $this->failAfterCreating('test3');
        $migration = $this->sqliteMigration($this->createScripts($scripts))->withTransactionEnabled();
        $this->assertFails(fn () => $migration->reset());

        // The script 2 has a transaction, the script 3 has not: what it did stays
        $this->assertEquals(["version" => '3', "status" => "partial up"], $migration->getCurrentVersion());
        $this->assertTableExists(true, $migration, 'test3');
    }

    public function testDisabledTransactionInDownScript(): void
    {
        $migration = $this->sqliteMigration($this->createScripts([
            'up/00001.sql' => "create table test1 (id int);",
            'down/00000.sql' => "-- @no-transaction\n" . $this->failAfterCreating('test2'),
        ]))->withTransactionEnabled();
        $migration->reset();
        $this->assertFails(fn () => $migration->down(0));

        $this->assertEquals(["version" => '0', "status" => "partial down"], $migration->getCurrentVersion());
        $this->assertTableExists(true, $migration, 'test2');
    }

    public function testSubclassWithoutTheTransactionKeyKeepsTheTransaction(): void
    {
        Migration::registerDatabase(SqliteDatabase::class);
        $folder = $this->createScripts(['up/00001.sql' => $this->failAfterCreating('test1')]);
        $migration = new class (new Uri('sqlite:///tmp/test.db'), $folder) extends Migration {
            #[\Override]
            public function getFileContent(string|null $file): array
            {
                $data = parent::getFileContent($file);
                unset($data['transaction']);
                return $data;
            }
        };
        $migration->withTransactionEnabled();
        $this->assertFails(fn () => $migration->reset());

        $this->assertEquals(["version" => '0', "status" => "complete"], $migration->getCurrentVersion());
        $this->assertTableExists(false, $migration, 'test1');
    }

    /**
     * Writes a migration folder with these scripts, removed in tearDown()
     *
     * @param array<string, string> $scripts The SQL of each script, by its path inside "migrations"
     */
    private function createScripts(array $scripts): string
    {
        $folder = sys_get_temp_dir() . '/' . uniqid('migration-test-');
        $this->folders[] = $folder;
        mkdir("$folder/migrations/up", recursive: true);
        mkdir("$folder/migrations/down");
        file_put_contents("$folder/base.sql", '');
        foreach ($scripts as $file => $sql) {
            file_put_contents("$folder/migrations/$file", $sql);
        }
        return $folder;
    }

    private function sqliteMigration(string $folder): Migration
    {
        Migration::registerDatabase(SqliteDatabase::class);
        return new Migration(new Uri('sqlite:///tmp/test.db'), $folder);
    }

    /**
     * A script that creates the table, then fails
     */
    private function failAfterCreating(string $table): string
    {
        return "create table $table (id int);\ndrop table does_not_exist;";
    }

    private function assertFails(callable $migrate): void
    {
        try {
            $migrate();
        } catch (\PDOException) {
            return;
        }
        $this->fail('The script was expected to fail');
    }

    private function assertTableExists(bool $exists, Migration $migration, string $table): void
    {
        $count = $migration->getExecutor()->getScalar("SELECT count(0) FROM sqlite_master WHERE type='table' AND name='$table'");
        $this->assertEquals($exists ? 1 : 0, $count, "table $table");
    }
}
