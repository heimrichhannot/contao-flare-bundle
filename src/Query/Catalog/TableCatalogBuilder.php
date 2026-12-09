<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

use HeimrichHannot\FlareBundle\Exception\TableCatalogError;
use HeimrichHannot\FlareBundle\Query\ColumnToken;
use HeimrichHannot\FlareBundle\Util\Str;

/**
 * Collects the declarations of a list driver and of the event listeners and validates them into a
 * {@see TableCatalog}. The driver's builder and the builder {@see self::forEvent()} hands out share one collection.
 *
 * A driver sees it as {@see TableCatalogBuilderInterface}, a listener as {@see TableDeclarationBuilderInterface};
 * creating it, {@see self::forEvent()} and {@see self::build()} are the framework's.
 */
final class TableCatalogBuilder implements TableCatalogBuilderInterface
{
    private const COLUMN_PATTERN = '/^[A-Za-z0-9_]+\\z/';
    private const PARAMETER_NAME_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*\\z/';
    private const PLACEHOLDER_PATTERN = '/(?<![:A-Za-z0-9_]):([A-Za-z_][A-Za-z0-9_]*)/';

    private readonly TableDeclarations $declarations;

    /**
     * @internal Created by the list's build lifecycle only.
     */
    public function __construct(string $mainTable, private Declarer $declarer = Declarer::Driver)
    {
        $this->declarations = new TableDeclarations($mainTable);
    }

    /**
     * The builder a listener of the catalog event declares through: declaration only, counted as the event's.
     *
     * @internal Called by the list's build lifecycle only.
     */
    public function forEvent(): TableDeclarationBuilderInterface
    {
        $builder = clone $this;
        $builder->declarer = Declarer::Event;

        return $builder;
    }

    public function join(string $alias, string $table): JoinDeclarationInterface
    {
        return $this->declarations->joins[] = new JoinDeclaration($alias, $table, $this->declarer);
    }

    public function define(string $alias, string $column): ColumnDeclarationInterface
    {
        return $this->declarations->columns[] = new ColumnDeclaration($alias, $column, $this->declarer);
    }

    /**
     * @throws TableCatalogError if the token cannot name a column
     */
    public function physical(string $alias, string $column): string
    {
        if (!self::isName($alias) || !\preg_match(self::COLUMN_PATTERN, $column)) {
            throw new TableCatalogError("\"{$alias}.{$column}\" cannot be a physical column token.");
        }

        return ColumnToken::physical($alias, $column);
    }

    /**
     * Validates everything declared and returns the immutable catalog.
     *
     * @internal Called by the list's build lifecycle only, after the driver's hook and the catalog event.
     *
     * @throws TableCatalogError if a declaration breaks a rule of the catalog
     */
    public function build(): TableCatalog
    {
        $main = TableCatalog::ofMain($this->declarations->mainTable)->get(TableCatalog::ALIAS_MAIN);
        $joins = $this->checkJoins();

        $aliases = [$main];

        foreach ($this->sortJoins($joins) as $alias) {
            $join = $joins[$alias];

            $aliases[] = new TableAlias(
                $alias,
                $join->table,
                new TableJoin(
                    $join->type,
                    $join->fromAlias,
                    (string) $join->condition,
                    $join->requires,
                    $join->parameters,
                ),
                $join->multiplying,
                $join->mandatory,
                $join->hidden,
                $join->declarer,
            );
        }

        // The catalog computes the cardinality; the rules that need it are checked against its structure.
        $structure = new TableCatalog($aliases);

        foreach ($joins as $join) {
            $this->checkJoinRules($join, $structure);
        }

        return new TableCatalog($aliases, $this->checkDefinitions($structure));
    }

    /**
     * @return array<string, JoinDeclaration> by alias, in declaration order
     */
    private function checkJoins(): array
    {
        $joins = [];
        $seen = [];

        foreach ($this->declarations->joins as $join) {
            $alias = $join->alias;

            if (!self::isName($alias)) {
                throw new TableCatalogError("The alias \"{$alias}\" is not a valid SQL name.");
            }

            // MySQL and MariaDB may compare table aliases case-insensitively, so "Main" would collide with "main".
            $key = \strtolower($alias);

            if ($key === TableCatalog::ALIAS_MAIN) {
                throw new TableCatalogError("The alias \"{$alias}\" is reserved for the main table.");
            }

            if (isset($seen[$key])) {
                throw new TableCatalogError("The alias \"{$alias}\" is declared twice (as \"{$seen[$key]}\").");
            }

            if (!self::isName($join->table)) {
                throw new TableCatalogError("The table \"{$join->table}\" of the alias \"{$alias}\" is not valid.");
            }

            $seen[$key] = $alias;

            if (\trim((string) $join->condition) === '') {
                throw new TableCatalogError("The join of the alias \"{$alias}\" has no condition.");
            }

            $joins[$alias] = $join;
        }

        foreach ($joins as $alias => $join) {
            foreach ([$join->fromAlias, ...$join->requires] as $dependency) {
                if ($dependency !== TableCatalog::ALIAS_MAIN && !isset($joins[$dependency])) {
                    throw new TableCatalogError(
                        "The alias \"{$alias}\" depends on \"{$dependency}\", which is not declared.",
                    );
                }
            }
        }

        return $joins;
    }

    /**
     * A stable topological order: declaration order, except that an alias follows the aliases it needs.
     *
     * @param array<string, JoinDeclaration> $joins
     *
     * @return list<string>
     */
    private function sortJoins(array $joins): array
    {
        $state = [];
        $ordered = [];

        foreach (\array_keys($joins) as $alias) {
            $this->visit($alias, $joins, $state, $ordered, []);
        }

        return $ordered;
    }

    /**
     * @param array<string, JoinDeclaration> $joins
     * @param array<string, int> $state 1 while visiting, 2 once placed
     * @param list<string> $ordered
     * @param list<string> $path the aliases being visited, outermost first
     */
    private function visit(string $alias, array $joins, array &$state, array &$ordered, array $path): void
    {
        if (($state[$alias] ?? 0) === 2) {
            return;
        }

        if (($state[$alias] ?? 0) === 1) {
            $cycle = [...\array_slice($path, (int) \array_search($alias, $path, true)), $alias];

            throw new TableCatalogError('The aliases depend on each other: ' . \implode(' → ', $cycle) . '.');
        }

        $state[$alias] = 1;
        $path[] = $alias;

        foreach ([$joins[$alias]->fromAlias, ...$joins[$alias]->requires] as $dependency) {
            if ($dependency !== TableCatalog::ALIAS_MAIN) {
                $this->visit($dependency, $joins, $state, $ordered, $path);
            }
        }

        $state[$alias] = 2;
        $ordered[] = $alias;
    }

    private function checkJoinRules(JoinDeclaration $join, TableCatalog $structure): void
    {
        $alias = $join->alias;

        if ($join->mandatory && !$structure->isOuterJoinable($alias)) {
            throw new TableCatalogError("The alias \"{$alias}\" is to-many and cannot be mandatory.");
        }

        $allowed = [$alias, TableCatalog::ALIAS_MAIN, ...$structure->closure($alias)];

        foreach (ColumnToken::parse((string) $join->condition) as $token) {
            $this->checkToken($token, "The join condition of \"{$alias}\"", $structure);

            if (!\in_array($token['alias'], $allowed, true)) {
                throw new TableCatalogError(
                    "The join condition of \"{$alias}\" names \"{$token['alias']}\", which it neither is, "
                    . 'nor is main, nor requires.',
                );
            }
        }

        $this->checkParameters($join->parameters, (string) $join->condition, "The join of \"{$alias}\"");
    }

    /**
     * @return array<string, array<string, ColumnDefinition>>
     */
    private function checkDefinitions(TableCatalog $structure): array
    {
        $definitions = [];

        foreach ($this->declarations->columns as $declaration) {
            $alias = $declaration->alias;
            $column = $declaration->column;
            $subject = "The definition of \"{$alias}.{$column}\"";

            if (!$structure->has($alias)) {
                throw new TableCatalogError("{$subject} is for an alias the catalog does not have.");
            }

            if (!\preg_match(self::COLUMN_PATTERN, $column)) {
                throw new TableCatalogError("{$subject} has an invalid column name.");
            }

            if ($declaration->hasValue === ($declaration->expression !== null)) {
                throw new TableCatalogError("{$subject} needs exactly one of expression() and value().");
            }

            foreach (\array_keys($definitions[$alias] ?? []) as $declared) {
                if (\strtolower((string) $declared) === \strtolower($column)) {
                    throw new TableCatalogError("{$subject} repeats the definition of \"{$alias}.{$declared}\".");
                }
            }

            if ($declaration->hasValue) {
                if ($declaration->parameters) {
                    throw new TableCatalogError("{$subject} is a fixed value and takes no parameters.");
                }

                $definitions[$alias][$column] = new ColumnDefinition(
                    $alias,
                    $column,
                    ':v',
                    [],
                    true,
                    $declaration->value,
                    $declaration->type,
                    $declaration->declarer,
                );

                continue;
            }

            $sql = (string) $declaration->expression;

            foreach (ColumnToken::parse($sql) as $token) {
                $this->checkToken($token, $subject, $structure);
                $this->checkReference($alias, $token['alias'], $subject, $structure);
            }

            $this->checkParameters($declaration->parameters, $sql, $subject);

            $definitions[$alias][$column] = new ColumnDefinition(
                $alias,
                $column,
                $sql,
                $declaration->parameters,
                false,
                null,
                null,
                $declaration->declarer,
            );
        }

        return $definitions;
    }

    /**
     * @param array{alias: string, column: string, physical: bool} $ref
     */
    private function checkToken(array $ref, string $subject, TableCatalog $structure): void
    {
        if (!$ref['physical']) {
            throw new TableCatalogError(\sprintf(
                '%s uses the token %s; only physical() tokens are allowed.',
                $subject,
                ColumnToken::name($ref['alias'], $ref['column']),
            ));
        }

        if (!$structure->has($ref['alias'])) {
            throw new TableCatalogError(
                "{$subject} names the alias \"{$ref['alias']}\", which the catalog does not have.",
            );
        }
    }

    private function checkReference(string $owner, string $referenced, string $subject, TableCatalog $structure): void
    {
        $ownerRoot = $structure->toManyRoot($owner);
        $referencedRoot = $structure->toManyRoot($referenced);

        if ($referencedRoot === null || $referencedRoot === $ownerRoot) {
            return;
        }

        throw new TableCatalogError(
            $ownerRoot === null
                ? "{$subject} references the to-many alias \"{$referenced}\", but \"{$owner}\" is outer-joinable."
                : "{$subject} references \"{$referenced}\" of another to-many path than \"{$owner}\".",
        );
    }

    /**
     * @param list<string> $declared
     */
    private function checkParameters(array $declared, string $sql, string $subject): void
    {
        foreach ($declared as $name) {
            if (!\preg_match(self::PARAMETER_NAME_PATTERN, $name)) {
                throw new TableCatalogError("{$subject} declares the invalid parameter name \"{$name}\".");
            }
        }

        \preg_match_all(self::PLACEHOLDER_PATTERN, $sql, $matches);
        $used = \array_values(\array_unique($matches[1]));

        foreach (\array_diff($used, $declared) as $name) {
            throw new TableCatalogError("{$subject} uses the parameter \":{$name}\", which it does not declare.");
        }

        foreach (\array_diff($declared, $used) as $name) {
            throw new TableCatalogError("{$subject} declares the parameter \"{$name}\", but does not use it.");
        }
    }

    private static function isName(string $name): bool
    {
        // Str::isValidSqlName() lets a trailing newline through; a name with one would reach the SQL as is.
        return Str::isValidSqlName($name) && !\str_ends_with($name, "\n");
    }
}
