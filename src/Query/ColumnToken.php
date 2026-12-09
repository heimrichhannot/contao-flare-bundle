<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

/**
 * Column tokens: placeholders in deferred SQL text that the compile step resolves. `{{alias.column}}` names a
 * column of a table alias, `{{=alias.column}}` its physical column. Anything else (single braces, an unclosed
 * `{{`, whitespace inside the braces, `:param`) is not a token and is left untouched.
 *
 * @internal The framework's notation between declaring and compiling SQL. Components get a token from the builder
 *           they are handed (e.g. {@see Catalog\TableDeclarationBuilderInterface::physical()}), never from here.
 */
final class ColumnToken
{
    private const PATTERN = '/\{\{(=?)([A-Za-z_][A-Za-z0-9_]*)\.([A-Za-z0-9_]+)\}\}/';

    private function __construct()
    {
    }

    public static function name(string $alias, string $column): string
    {
        return '{{' . $alias . '.' . $column . '}}';
    }

    public static function physical(string $alias, string $column): string
    {
        return '{{=' . $alias . '.' . $column . '}}';
    }

    /**
     * @return list<array{alias: string, column: string, physical: bool}> in order of appearance
     */
    public static function parse(string $sql): array
    {
        $tokens = [];

        self::replace($sql, static function (string $alias, string $column, bool $physical) use (&$tokens): string {
            $tokens[] = ['alias' => $alias, 'column' => $column, 'physical' => $physical];

            return '';
        });

        return $tokens;
    }

    /**
     * One pass: what the closure returns is not scanned again.
     *
     * @param \Closure(string $alias, string $column, bool $physical): string $resolve
     *
     * @throws \RuntimeException if the text cannot be scanned; SQL is never silently emptied
     */
    public static function replace(string $sql, \Closure $resolve): string
    {
        $replaced = \preg_replace_callback(
            self::PATTERN,
            static fn (array $m): string => $resolve($m[2], $m[3], $m[1] === '='),
            $sql,
        );

        if ($replaced === null) {
            throw new \RuntimeException('Cannot scan the SQL for column tokens: ' . \preg_last_error_msg());
        }

        return $replaced;
    }

    /**
     * @return list<string> the distinct aliases of all tokens, in order of first appearance
     */
    public static function aliases(string $sql): array
    {
        return \array_values(\array_unique(\array_column(self::parse($sql), 'alias')));
    }
}
