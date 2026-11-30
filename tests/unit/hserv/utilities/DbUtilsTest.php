<?php declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use hserv\utilities\DbUtils;
use hserv\System;

#[CoversClass(DbUtils::class)]
final class DBUtilsTest extends TestCase
{
    protected function setUp(): void {
        global $system;
        $system = new System();
        $successful = $system->init(null, false);
        // DbUtils::databaseDrop(false, "hdb_test", false);
    } 

    protected function tearDown(): void {
        DbUtils::databaseDrop(false, "hdb_test_dbutils", false);
        // System creates an error handler
        restore_error_handler();
    }

    public function testCreateDatabase(): void
    {
        $result = DbUtils::databaseCreate("hdb_test_dbutils");
        $this->assertTrue($result);
    }

}
?>
