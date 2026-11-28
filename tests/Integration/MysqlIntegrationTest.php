<?php
namespace Aura\Sql\Integration;

/**
 * Runs against MySQL with PDO's default settings (emulated prepares).
 */
class MysqlIntegrationTest extends AbstractIntegrationTestCase
{
    protected static function envPrefix(): string
    {
        return 'AURA_SQL_MYSQL';
    }

    protected function currentSchema(): string
    {
        return $this->pdo->fetchValue('SELECT DATABASE()');
    }

    protected static function driverStatements(): array
    {
        return [
            'mysql: backslash-escaped quote in a literal' => [
                "SELECT 'it\\'s :nope ?' AS a, :b AS b",
                ['b' => 'B'],
                ['a' => "it's :nope ?", 'b' => 'B'],
            ],
            'mysql: escaped backslash at the end of a literal' => [
                "SELECT 'a\\\\' AS a, :b AS b, 'c' AS c",
                ['b' => 'B'],
                ['a' => 'a\\', 'b' => 'B', 'c' => 'c'],
            ],
            'mysql: double-quoted string' => [
                "SELECT \"it's :nope ?\" AS a, :b AS b",
                ['b' => 'B'],
                ['a' => "it's :nope ?", 'b' => 'B'],
            ],
            'mysql: doubled double quote in a string' => [
                "SELECT \"say \"\"hi\"\" :nope\" AS a, :b AS b",
                ['b' => 'B'],
                ['a' => 'say "hi" :nope', 'b' => 'B'],
            ],
            'mysql: placeholder-like text in a backtick name' => [
                "SELECT :b AS `what? :nope`",
                ['b' => 'B'],
                ['what? :nope' => 'B'],
            ],
            'mysql: quotes in a backtick name' => [
                "SELECT :a AS `it's`, :b AS `say \"hi`, 'x' AS c",
                ['a' => 'A', 'b' => 'B'],
                ["it's" => 'A', 'say "hi' => 'B', 'c' => 'x'],
            ],
            'mysql: doubled backtick in a name' => [
                "SELECT :a AS `tick``tock`, :b AS `b`",
                ['a' => 'A', 'b' => 'B'],
                ['tick`tock' => 'A', 'b' => 'B'],
            ],
            'mysql: apostrophe in a # comment' => [
                "SELECT :a AS a # it's a comment\n, :b AS b, 'x' AS c",
                ['a' => 'A', 'b' => 'B'],
                ['a' => 'A', 'b' => 'B', 'c' => 'x'],
            ],
            'mysql: placeholder-like text in a # comment' => [
                "SELECT :a AS a # why? :nope\n, :b AS b",
                ['a' => 'A', 'b' => 'B'],
                ['a' => 'A', 'b' => 'B'],
            ],
        ];
    }
}
