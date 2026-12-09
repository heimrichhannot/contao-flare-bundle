<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;

final readonly class TableJoin
{
    /**
     * @internal Created by {@see TableCatalogBuilder::build()} only.
     *
     * @param list<string> $requires Aliases that must be joined before this one, besides its from-alias.
     * @param list<string> $parameters The `:name` placeholders the condition uses.
     */
    public function __construct(
        public JoinTypeEnum $type,
        public string $from,
        public string $condition,
        public array $requires = [],
        public array $parameters = [],
    ) {
    }
}
