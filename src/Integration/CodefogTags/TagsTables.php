<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Integration\CodefogTags;

use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableDeclarationBuilderInterface;

/**
 * The table catalog declaration of the Codefog tags relation of a table, without any Codefog class.
 *
 * @internal Called by {@see EventListener\DeclareTagsTablesListener} and the test fixture of the bundled lists only.
 */
final class TagsTables
{
    private function __construct() {}

    /**
     * Declares the hidden, multiplying relation table `tl_cfg_tag_<base>` and the single-valued tags table
     * `tl_cfg_tag` behind it.
     *
     * @return array{joinTable: string, joinAlias: string, tagsAlias: string}
     */
    public static function declare(TableDeclarationBuilderInterface $builder, string $table): array
    {
        $tableBase = \preg_replace('/^tl_/', '', $table);
        $joinTable = "tl_cfg_tag_{$tableBase}";
        $joinAlias = "codefog_tags_{$tableBase}_join";
        $joinColumn = "{$tableBase}_id";
        $tagsAlias = "codefog_tags_{$tableBase}";

        $builder->join($joinAlias, $joinTable)
            ->multiplying()
            ->hidden()
            ->on(\sprintf(
                '%s = %s',
                $builder->physical($joinAlias, $joinColumn),
                $builder->physical(TableCatalog::ALIAS_MAIN, 'id'),
            ));

        $builder->join($tagsAlias, 'tl_cfg_tag')
            ->from($joinAlias)
            ->on(\sprintf(
                '%s = %s',
                $builder->physical($tagsAlias, 'id'),
                $builder->physical($joinAlias, 'cfg_tag_id'),
            ));

        return ['joinTable' => $joinTable, 'joinAlias' => $joinAlias, 'tagsAlias' => $tagsAlias];
    }
}
