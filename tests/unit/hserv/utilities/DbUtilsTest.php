<?php declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use hserv\utilities\DbUtils;
use hserv\System;

#[CoversClass(DbUtils::class)]
final class DBUtilsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        global $system;
        $system = new System();
        $successful = $system->init(null, false);
        TestCase::assertTrue($successful);
    }

    public static function tearDownAfterClass(): void
    {
        // System creates an error handler
        restore_error_handler();
    }

    protected function tearDown(): void
    {
        DbUtils::databaseDrop(false, "hdb_test_dbutils", false);
    }

    public function testCreateDatabase(): void
    {
        $result = DbUtils::databaseCreate("hdb_test_dbutils");
        $this->assertTrue($result);
    }

    public function testDumpDatabaseWithMysqldump(): void
    {
        mkdir("tmp");
        DbUtils::databaseCreate("hdb_test_dbutils");
        $dumpPath = DbUtils::databaseDump("hdb_test_dbutils", "tmp/test_dumpfile.sql");
        $this->assertNotFalse($dumpPath);
        $this->assertEquals("tmp/test_dumpfile.sql", $dumpPath);
    }

}
