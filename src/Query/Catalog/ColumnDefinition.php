<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

use HeimrichHannot\FlareBundle\Query\ColumnToken;

/**
 * The definition of a column of a table alias: an SQL expression, or a fixed value. A fixed value's SQL is the
 * bare placeholder `:v`, bound as `:v_<alias>_<column>` when the query is compiled.
 */
final readonly class ColumnDefinition
{
    /**
     * @internal Created by {@see TableCatalogBuilder::build()} only.
     *
     * @param list<string> $parameters The `:name` placeholders the SQL uses.
     */
    public function __construct(
        public string $alias,
        public string $column,
        public string $sql,
        public array $parameters,
        public bool $fixed,
        public mixed $value,
        public mixed $type,
        public Declarer $declarer,
    ) {
    }

    /**
     * @return list<string> the aliases its SQL references
     */
    public function aliases(): array
    {
        return ColumnToken::aliases($this->sql);
    }
}
