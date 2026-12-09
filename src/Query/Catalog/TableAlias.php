<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

/**
 * One table of a list's {@see TableCatalog} under the alias its SQL uses: `main` (the list's data container) or a
 * declared join. The flags are what was declared for this alias alone; whether it can be joined into the outer
 * query also depends on the aliases it hangs off ({@see TableCatalog::isOuterJoinable()}).
 */
final readonly class TableAlias
{
    /**
     * @internal Created by {@see TableCatalog::ofMain()} and {@see TableCatalogBuilder::build()} only.
     *
     * @param string $alias The name the table has in the list's SQL, unique in the catalog (`main`,
     *     `news_archive`).
     * @param string $table The database table behind the alias (`tl_news_archive`).
     * @param TableJoin|null $join How the alias is joined: type, from-alias, condition, required aliases and
     *     parameters. Null for `main`, the table the query selects from.
     * @param bool $multiplying The declared cardinality relative to the from-alias: true if one row of the
     *     from-alias can have several rows of this alias (a relation table), false if at most one (an archive).
     *     Declared by whoever declares the alias and trusted. A multiplying alias is never joined into the outer
     *     query; conditions on it become a correlated `EXISTS`.
     * @param bool $mandatory True if the alias is joined into every query of the list; false if only on demand,
     *     when a condition, a column definition, a sort key or the projection references it. Only an
     *     outer-joinable alias can be mandatory.
     * @param bool $hidden True if the alias is not offered to editors (as a target alias, for sorting); code can
     *     still address it.
     * @param Declarer $declarer Who declared the alias: the list driver or an event listener. `main` counts as
     *     the driver's.
     */
    public function __construct(
        public string $alias,
        public string $table,
        public ?TableJoin $join,
        public bool $multiplying,
        public bool $mandatory,
        public bool $hidden,
        public Declarer $declarer,
    ) {
    }
}
