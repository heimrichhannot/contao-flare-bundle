<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

final readonly class TableAlias
{
    /**
     * @param TableJoin|null $join Null for the alias `main`.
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
