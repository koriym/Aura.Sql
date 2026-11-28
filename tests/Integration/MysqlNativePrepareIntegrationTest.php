<?php
namespace Aura\Sql\Integration;

use PDO;

/**
 * Runs against MySQL with server-side prepared statements.
 */
class MysqlNativePrepareIntegrationTest extends MysqlIntegrationTest
{
    protected function options(): array
    {
        return [PDO::ATTR_EMULATE_PREPARES => false];
    }
}
