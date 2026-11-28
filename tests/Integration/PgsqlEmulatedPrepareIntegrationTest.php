<?php
namespace Aura\Sql\Integration;

use PDO;

/**
 * Runs against PostgreSQL with emulated prepares.
 */
class PgsqlEmulatedPrepareIntegrationTest extends PgsqlIntegrationTest
{
    protected function options(): array
    {
        return [PDO::ATTR_EMULATE_PREPARES => true];
    }
}
