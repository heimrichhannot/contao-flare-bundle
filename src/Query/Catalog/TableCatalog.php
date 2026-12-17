<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

use HeimrichHannot\FlareBundle\Exception\TableCatalogError;
use HeimrichHannot\FlareBundle\Util\Str;

/**
 * The immutable, value-free description of a list's tables: the alias `main`, the declared joins with their
 * cardinality and flags, and the column definitions. Created by {@see self::ofMain()} or by
 * {@see TableCatalogBuilder::build()}.
 */
final readonly class TableCatalog
{
    public const ALIAS_MAIN = 'main';

    /** @var array<string, TableAlias> in catalog order */
    private array $aliases;

    /** @var array<string, array<string, ColumnDefinition>> alias => declared column => definition */
    private array $definitions;

    /** @var array<string, string|null> */
    private array $roots;

    /** @var array<string, list<string>> */
    private array $closures;

    /**
     * @internal Created by {@see self::ofMain()} and {@see TableCatalogBuilder::build()} only.
     *
     * @param list<TableAlias> $aliases `main` first; every alias after the aliases it needs
     * @param array<string, array<string, ColumnDefinition>> $definitions
     *
     * @throws TableCatalogError if an alias' closure reaches two to-many roots
     */
    public function __construct(array $aliases, array $definitions = [])
    {
        $byName = [];

        foreach ($aliases as $alias) {
            $byName[$alias->alias] = $alias;
        }

        $roots = [];
        $closures = [];

        foreach ($byName as $name => $alias) {
            $dependencies = $alias->join === null ? [] : [$alias->join->from, ...$alias->join->requires];
            $reached = [];
            $dependencyRoots = [];

            foreach ($dependencies as $dependency) {
                if ($dependency === self::ALIAS_MAIN) {
                    continue;
                }

                $reached[$dependency] = true;

                foreach ($closures[$dependency] as $transitive) {
                    $reached[$transitive] = true;
                }

                if ($roots[$dependency] !== null) {
                    $dependencyRoots[$roots[$dependency]] = true;
                }
            }

            if (\count($dependencyRoots) > 1) {
                throw new TableCatalogError(\sprintf(
                    'The alias "%s" depends on several to-many aliases (%s) that do not share one path.',
                    $name,
                    \implode(', ', \array_keys($dependencyRoots)),
                ));
            }

            $closures[$name] = \array_values(\array_filter(
                \array_keys($byName),
                static fn (string $candidate): bool => isset($reached[$candidate]),
            ));
            $roots[$name] = match (true) {
                $dependencyRoots !== [] => (string) \array_key_first($dependencyRoots),
                $alias->multiplying => $name,
                default => null,
            };
        }

        $this->aliases = $byName;
        $this->definitions = $definitions;
        $this->roots = $roots;
        $this->closures = $closures;
    }

    /**
     * The catalog of a list without declarations: only `main`, counted as the driver's.
     *
     * @internal The framework's default for a list built without a catalog. A driver or a listener declares
     *           through the builder it is handed ({@see TableCatalogBuilderInterface},
     *           {@see TableDeclarationBuilderInterface}).
     *
     * @throws TableCatalogError if the table name is not a valid SQL name
     */
    public static function ofMain(string $table): self
    {
        // Str::isValidSqlName() lets a trailing newline through; a name with one would reach the SQL as is.
        if (!Str::isValidSqlName($table) || \str_ends_with($table, "\n")) {
            throw new TableCatalogError("The main table name \"{$table}\" is not a valid SQL name.");
        }

        return new self([
            new TableAlias(self::ALIAS_MAIN, $table, null, false, false, false, Declarer::Driver),
        ]);
    }

    public function has(string $alias): bool
    {
        return isset($this->aliases[$alias]);
    }

    /**
     * @throws TableCatalogError if the alias is unknown
     */
    public function get(string $alias): TableAlias
    {
        return $this->aliases[$alias] ?? throw $this->unknown($alias);
    }

    public function table(string $alias): ?string
    {
        return ($this->aliases[$alias] ?? null)?->table;
    }

    /**
     * @return list<string> main first, then declaration order; an alias after the aliases it needs
     */
    public function aliases(): array
    {
        return \array_keys($this->aliases);
    }

    /**
     * @return list<string>
     */
    public function visibleAliases(): array
    {
        return \array_keys(\array_filter($this->aliases, static fn (TableAlias $alias): bool => !$alias->hidden));
    }

    /**
     * @return list<string>
     */
    public function mandatoryAliases(): array
    {
        return \array_keys(\array_filter($this->aliases, static fn (TableAlias $alias): bool => $alias->mandatory));
    }

    /**
     * @throws TableCatalogError if the alias is unknown
     */
    public function isOuterJoinable(string $alias): bool
    {
        return $this->toManyRoot($alias) === null;
    }

    /**
     * The first to-many alias on the alias' path from main; null for an outer-joinable alias.
     *
     * @throws TableCatalogError if the alias is unknown
     */
    public function toManyRoot(string $alias): ?string
    {
        return \array_key_exists($alias, $this->roots) ? $this->roots[$alias] : throw $this->unknown($alias);
    }

    /**
     * From-alias and requires, transitively, without $alias itself and without main.
     *
     * @return list<string>
     *
     * @throws TableCatalogError if the alias is unknown
     */
    public function closure(string $alias): array
    {
        return $this->closures[$alias] ?? throw $this->unknown($alias);
    }

    /**
     * The column is compared case-insensitively; the definition keeps its declared spelling.
     */
    public function definition(string $alias, string $column): ?ColumnDefinition
    {
        $wanted = \strtolower($column);

        foreach ($this->definitions[$alias] ?? [] as $declared => $definition) {
            if (\strtolower((string) $declared) === $wanted) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * @return array<string, ColumnDefinition> keyed by the declared spelling
     */
    public function definitions(string $alias): array
    {
        return $this->definitions[$alias] ?? [];
    }

    private function unknown(string $alias): TableCatalogError
    {
        return new TableCatalogError("The table catalog has no alias \"{$alias}\".");
    }
}
