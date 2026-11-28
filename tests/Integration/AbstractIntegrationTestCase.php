<?php
namespace Aura\Sql\Integration;

use Aura\Sql\ExtendedPdo;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests which run the SQL produced by this library against a
 * real database server, to check that the server interprets it as intended.
 *
 * The connection is taken from environment variables; when the DSN variable
 * for a driver is not set, the tests for that driver are skipped:
 *
 *     AURA_SQL_MYSQL_DSN / AURA_SQL_MYSQL_USER / AURA_SQL_MYSQL_PASS
 *     AURA_SQL_PGSQL_DSN / AURA_SQL_PGSQL_USER / AURA_SQL_PGSQL_PASS
 *
 * Every expectation here is what the *database* defines the statement to
 * mean, not what the library currently produces.
 */
abstract class AbstractIntegrationTestCase extends TestCase
{
    protected ?ExtendedPdo $pdo = null;

    /** @var string[] quoted table names to drop on tear-down */
    private array $tables = [];

    /**
     * Prefix of the environment variables, e.g. 'AURA_SQL_MYSQL'.
     */
    abstract protected static function envPrefix(): string;

    /**
     * The name of an existing schema (pgsql) / database (mysql) which
     * qualifies a table name as "schema.table".
     */
    abstract protected function currentSchema(): string;

    /**
     * Driver-specific statements: name => [statement, values, expected row].
     */
    abstract protected static function driverStatements(): array;

    /**
     * PDO options for the connection.
     */
    protected function options(): array
    {
        return [];
    }

    protected function setUp(): void
    {
        $prefix = static::envPrefix();
        $dsn = getenv("{$prefix}_DSN");
        if ($dsn === false || $dsn === '') {
            $this->markTestSkipped("Set {$prefix}_DSN to run these tests.");
        }

        $this->pdo = new ExtendedPdo(
            $dsn,
            getenv("{$prefix}_USER") ?: null,
            getenv("{$prefix}_PASS") ?: null,
            $this->options()
        );
    }

    protected function tearDown(): void
    {
        if ($this->pdo === null) {
            return;
        }

        foreach ($this->tables as $table) {
            $this->pdo->exec("DROP TABLE IF EXISTS {$table}");
        }
        $this->tables = [];

        // PHPUnit keeps the test objects; do not keep their connections
        $this->pdo = null;
    }

    /**
     * Returns a quoted, not-yet-existing table name which is dropped again
     * on tear-down.
     */
    protected function newTable(string $name): string
    {
        $table = $this->pdo->quoteName($name);
        $this->pdo->exec("DROP TABLE IF EXISTS {$table}");
        $this->tables[] = $table;
        return $table;
    }

    /**
     * Compares one fetched row with the expectation, as strings (drivers
     * differ in whether numbers come back as int or string).
     */
    protected function assertRow(array $expect, mixed $actual, string $message = ''): void
    {
        $this->assertIsArray($actual, $message);
        $actual = array_map(
            fn ($v) => is_scalar($v) ? (string) $v : $v,
            $actual
        );
        $this->assertSame($expect, $actual, $message);
    }

    // ---------------------------------------------------------------
    // quoteName()
    // ---------------------------------------------------------------

    /**
     * Identifier names which both MySQL and PostgreSQL accept.
     */
    public static function provideNames(): array
    {
        return [
            'plain' => ['plain'],
            'space' => ['with space'],
            'double quote' => ['double"quote'],
            'two double quotes' => ['two""quotes'],
            'backtick' => ['back`tick'],
            'two backticks' => ['two``ticks'],
            'single quote' => ["single'quote"],
            'backslash' => ['back\\slash'],
            'trailing backslash' => ['trailing\\'],
            'question mark' => ['what?'],
            'colon name' => ['a:b'],
            'semicolon' => ['semi;colon'],
            'reserved word' => ['select'],
        ];
    }

    /**
     * A table and a column created under a quoted name must end up with
     * exactly that name. No values are bound, so the statements do not go
     * through the parser: this checks quoteName() alone.
     *
     * @dataProvider provideNames
     */
    public function testQuoteNameCreatesThatName(string $name): void
    {
        $table = $this->newTable("aura {$name}");
        $col = $this->pdo->quoteName($name);

        $this->pdo->exec("CREATE TABLE {$table} ({$col} VARCHAR(20))");
        $this->pdo->exec("INSERT INTO {$table} ({$col}) VALUES ('value')");

        $row = $this->pdo->fetchOne("SELECT {$col} FROM {$table}");
        $this->assertRow([$name => 'value'], $row);

        $row = $this->pdo->fetchOne("SELECT * FROM {$table}");
        $this->assertRow([$name => 'value'], $row);
    }

    /**
     * The same quoted names, in statements which bind values and therefore
     * are rewritten by the parser.
     *
     * @dataProvider provideNames
     */
    public function testQuotedNameWithBoundValues(string $name): void
    {
        $table = $this->newTable("aura {$name}");
        $col = $this->pdo->quoteName($name);
        $this->pdo->exec("CREATE TABLE {$table} ({$col} VARCHAR(20))");

        $this->pdo->perform(
            "INSERT INTO {$table} ({$col}) VALUES (:v)",
            ['v' => 'value']
        );
        $this->pdo->perform(
            "INSERT INTO {$table} ({$col}) VALUES (?)",
            ['other']
        );

        $row = $this->pdo->fetchOne(
            "SELECT {$col}, :p AS p FROM {$table} WHERE {$col} = :v",
            ['p' => 'P', 'v' => 'value']
        );
        $this->assertRow([$name => 'value', 'p' => 'P'], $row);

        $rows = $this->pdo->fetchCol(
            "SELECT {$col} FROM {$table} WHERE {$col} IN (:in) ORDER BY {$col}",
            ['in' => ['value', 'other', 'absent']]
        );
        $this->assertSame(['other', 'value'], $rows);
    }

    /**
     * quoteName() treats dots as separators: "schema.table" must address
     * the table inside that schema.
     */
    public function testQuoteNameQualified(): void
    {
        $bare = $this->newTable('aura_qualified');
        $this->pdo->exec("CREATE TABLE {$bare} (c VARCHAR(20))");
        $this->pdo->exec("INSERT INTO {$bare} (c) VALUES ('value')");

        $qualified = $this->pdo->quoteName($this->currentSchema() . '.aura_qualified');
        $col = $this->pdo->quoteName('aura_qualified.c');

        $row = $this->pdo->fetchOne(
            "SELECT {$col} FROM {$qualified} WHERE {$col} = :v",
            ['v' => 'value']
        );
        $this->assertRow(['c' => 'value'], $row);
    }

    /**
     * A name which itself contains a dot can only be quoted with
     * quoteSingleName().
     */
    public function testQuoteSingleNameWithDot(): void
    {
        $name = 'dotted.name';
        $table = $this->pdo->quoteSingleName('aura.dotted');
        $this->pdo->exec("DROP TABLE IF EXISTS {$table}");
        $col = $this->pdo->quoteSingleName($name);
        try {
            $this->pdo->exec("CREATE TABLE {$table} ({$col} VARCHAR(20))");
            $this->pdo->perform("INSERT INTO {$table} ({$col}) VALUES (:v)", ['v' => 'value']);
            $row = $this->pdo->fetchOne(
                "SELECT {$col} FROM {$table} WHERE {$col} = ?",
                ['value']
            );
            $this->assertRow([$name => 'value'], $row);
        } finally {
            $this->pdo->exec("DROP TABLE IF EXISTS {$table}");
        }
    }

    // ---------------------------------------------------------------
    // quote()
    // ---------------------------------------------------------------

    /**
     * Values inlined with quote() must read back unchanged.
     */
    public function testQuoteRoundTrip(): void
    {
        $values = [
            'plain',
            "it's",
            'say "hi"',
            'back\\slash',
            'trailing\\',
            "\\' OR 1=1 --",
            ':name ?',
            '',
        ];

        foreach ($values as $value) {
            $quoted = $this->pdo->quote($value);
            $this->assertSame(
                $value,
                $this->pdo->fetchValue("SELECT {$quoted}"),
                "quote() of: {$value}"
            );
        }

        // an array becomes a comma-separated list for IN ()
        $table = $this->newTable('aura_quote');
        $this->pdo->exec("CREATE TABLE {$table} (c VARCHAR(20))");
        foreach ($values as $value) {
            $this->pdo->perform("INSERT INTO {$table} (c) VALUES (?)", [$value]);
        }
        $in = $this->pdo->quote(["it's", 'trailing\\', 'absent']);
        $rows = $this->pdo->fetchCol(
            "SELECT c FROM {$table} WHERE c IN ({$in}) ORDER BY c"
        );
        $this->assertSame(["it's", 'trailing\\'], $rows);
    }

    // ---------------------------------------------------------------
    // parser: literals, comments and placeholders
    // ---------------------------------------------------------------

    public static function provideStatements(): array
    {
        $ids = '(SELECT 1 AS id UNION ALL SELECT 2 UNION ALL SELECT 3) t';
        $nasty = "it's \"q\" `b` \\ \\' :nope ? \$\$ -- /* ";

        $common = [
            'doubled quote in a literal' => [
                "SELECT 'it''s' AS a, :b AS b",
                ['b' => 'B'],
                ['a' => "it's", 'b' => 'B'],
            ],
            'placeholder-like text in a literal' => [
                "SELECT ':b ? :nope' AS a, :b AS b",
                ['b' => 'B'],
                ['a' => ':b ? :nope', 'b' => 'B'],
            ],
            'empty literals around a placeholder' => [
                "SELECT '' AS a, :b AS b, '' AS c",
                ['b' => 'B'],
                ['a' => '', 'b' => 'B', 'c' => ''],
            ],
            'double quote in a literal' => [
                "SELECT 'say \"hi' AS a, :b AS b, '\"' AS c",
                ['b' => 'B'],
                ['a' => 'say "hi', 'b' => 'B', 'c' => '"'],
            ],
            'bound value with special characters' => [
                "SELECT :b AS b, ? AS c",
                ['b' => $nasty, 1 => $nasty],
                ['b' => $nasty, 'c' => $nasty],
            ],
            'same name twice' => [
                "SELECT :x AS a, 'lit' AS l, :x AS b",
                ['x' => 'X'],
                ['a' => 'X', 'l' => 'lit', 'b' => 'X'],
            ],
            'numbered and named mixed' => [
                "SELECT ? AS a, :b AS b, ? AS c",
                [1 => 'A', 'b' => 'B', 2 => 'C'],
                ['a' => 'A', 'b' => 'B', 'c' => 'C'],
            ],
            'numbered, zero-indexed' => [
                "SELECT ? AS a, ? AS b",
                ['A', 'B'],
                ['a' => 'A', 'b' => 'B'],
            ],
            'null' => [
                "SELECT :n AS n, :b AS b",
                ['n' => null, 'b' => 'B'],
                ['n' => null, 'b' => 'B'],
            ],
            'integer' => [
                "SELECT :i + 1 AS n",
                ['i' => 41],
                ['n' => '42'],
            ],
            'boolean' => [
                "SELECT CASE WHEN :t THEN 'yes' ELSE 'no' END AS t,
                        CASE WHEN :f THEN 'yes' ELSE 'no' END AS f",
                ['t' => true, 'f' => false],
                ['t' => 'yes', 'f' => 'no'],
            ],
            'named array in IN' => [
                "SELECT COUNT(*) AS n FROM {$ids} WHERE id IN (:ids)",
                ['ids' => [1, 3, 5]],
                ['n' => '2'],
            ],
            'numbered array in IN, then a scalar' => [
                "SELECT COUNT(*) AS n FROM {$ids} WHERE id IN (?) AND id > ?",
                [[1, 2, 3], 1],
                ['n' => '2'],
            ],
            'same array twice' => [
                "SELECT COUNT(*) AS n FROM {$ids} WHERE id IN (:ids) AND id IN (:ids) AND id <> :x",
                ['ids' => [1, 2], 'x' => 2],
                ['n' => '1'],
            ],
            'string array in IN' => [
                "SELECT COUNT(*) AS n FROM (SELECT 'a''b' AS s UNION ALL SELECT 'c') t WHERE s IN (:ss)",
                ['ss' => ["a'b", 'zzz']],
                ['n' => '1'],
            ],
            'apostrophe in a line comment' => [
                "SELECT :a AS a -- it's a comment\n, :b AS b, 'x' AS c",
                ['a' => 'A', 'b' => 'B'],
                ['a' => 'A', 'b' => 'B', 'c' => 'x'],
            ],
            'apostrophe in a block comment' => [
                "SELECT :a AS a /* don't */, :b AS b, 'x' AS c",
                ['a' => 'A', 'b' => 'B'],
                ['a' => 'A', 'b' => 'B', 'c' => 'x'],
            ],
            'placeholder-like text in a line comment' => [
                "SELECT :a AS a -- why? :nope\n, :b AS b",
                ['a' => 'A', 'b' => 'B'],
                ['a' => 'A', 'b' => 'B'],
            ],
            'placeholder-like text in a block comment' => [
                "SELECT :a AS a /* why? :nope */, :b AS b",
                ['a' => 'A', 'b' => 'B'],
                ['a' => 'A', 'b' => 'B'],
            ],
        ];

        return $common + static::driverStatements();
    }

    /**
     * @dataProvider provideStatements
     */
    public function testStatement(string $statement, array $values, array $expect): void
    {
        $row = $this->pdo->fetchOne($statement, $values);
        $this->assertRow($expect, $row);
    }
}
