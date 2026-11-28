<?php
namespace Aura\Sql\Integration;

/**
 * Runs against PostgreSQL with PDO's default settings (server-side
 * prepared statements).
 */
class PgsqlIntegrationTest extends AbstractIntegrationTestCase
{
    protected static function envPrefix(): string
    {
        return 'AURA_SQL_PGSQL';
    }

    protected function currentSchema(): string
    {
        return $this->pdo->fetchValue('SELECT current_schema()');
    }

    protected static function driverStatements(): array
    {
        return [
            'pgsql: cast of a placeholder' => [
                "SELECT :a::int + 1 AS n",
                ['a' => '41'],
                ['n' => '42'],
            ],
            'pgsql: cast of a literal next to a placeholder' => [
                "SELECT '1'::int + :b::int AS n, 'x'::text AS t",
                ['b' => '41'],
                ['n' => '42', 't' => 'x'],
            ],
            'pgsql: chained casts' => [
                "SELECT :a::text::varchar(10) AS v, :b::int::text AS w",
                ['a' => 'A', 'b' => 7],
                ['v' => 'A', 'w' => '7'],
            ],
            'pgsql: array slice' => [
                "SELECT (ARRAY[10,20,30])[2:3]::text AS s, :b AS b",
                ['b' => 'B'],
                ['s' => '{20,30}', 'b' => 'B'],
            ],
            'pgsql: backslash at the end of a literal' => [
                "SELECT 'a\\' AS a, :b AS b, 'c' AS c",
                ['b' => 'B'],
                ['a' => 'a\\', 'b' => 'B', 'c' => 'c'],
            ],
            'pgsql: escaped quote in an E string' => [
                "SELECT E'it\\'s :nope ?' AS a, :b AS b",
                ['b' => 'B'],
                ['a' => "it's :nope ?", 'b' => 'B'],
            ],
            'pgsql: placeholder-like text in a quoted name' => [
                "SELECT :b AS \"what? :nope\"",
                ['b' => 'B'],
                ['what? :nope' => 'B'],
            ],
            'pgsql: apostrophe in a quoted name' => [
                "SELECT :a AS \"it's\", :b AS b, 'x' AS c",
                ['a' => 'A', 'b' => 'B'],
                ["it's" => 'A', 'b' => 'B', 'c' => 'x'],
            ],
            'pgsql: dollar-quoted string' => [
                "SELECT \$\$it's :nope ?\$\$ AS a, :b AS b",
                ['b' => 'B'],
                ['a' => "it's :nope ?", 'b' => 'B'],
            ],
            'pgsql: dollar-quoted string over several lines' => [
                "SELECT \$\$it's\n:nope\n?\$\$ AS a, :b AS b",
                ['b' => 'B'],
                ['a' => "it's\n:nope\n?", 'b' => 'B'],
            ],
            'pgsql: dollar sign inside a dollar-quoted string' => [
                "SELECT \$\$costs \$5? :nope\$\$ AS a, :b AS b",
                ['b' => 'B'],
                ['a' => 'costs $5? :nope', 'b' => 'B'],
            ],
            'pgsql: tagged dollar-quoted string' => [
                "SELECT \$tag\$it's :nope ?\$tag\$ AS a, :b AS b",
                ['b' => 'B'],
                ['a' => "it's :nope ?", 'b' => 'B'],
            ],
            'pgsql: tagged dollar-quoted string over several lines' => [
                "SELECT \$tag\$it's\n:nope\n?\$tag\$ AS a, :b AS b",
                ['b' => 'B'],
                ['a' => "it's\n:nope\n?", 'b' => 'B'],
            ],
            'pgsql: placeholder between two tagged dollar-quoted strings' => [
                "SELECT \$t\$x\$t\$ AS a, :b AS b, \$u\$y\$u\$ AS c",
                ['b' => 'B'],
                ['a' => 'x', 'b' => 'B', 'c' => 'y'],
            ],
            'pgsql: $$ inside a tagged dollar-quoted string' => [
                "SELECT \$tag\$a \$\$ :nope \$\$ b\$tag\$ AS a, :b AS b",
                ['b' => 'B'],
                ['a' => 'a $$ :nope $$ b', 'b' => 'B'],
            ],
            // PDO's documented escape for the "?" operators is "??"
            'pgsql: jsonb ? operator written as ??' => [
                "SELECT ('{\"k\":1}'::jsonb ?? :k)::text AS has",
                ['k' => 'k'],
                ['has' => 'true'],
            ],
        ];
    }
}
