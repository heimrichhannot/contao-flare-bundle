<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\List\Driver;

use HeimrichHannot\FlareBundle\Config\ConfigBuilder;
use HeimrichHannot\FlareBundle\Config\TransformerMap;
use HeimrichHannot\FlareBundle\Contract\DcaContract;
use HeimrichHannot\FlareBundle\Contract\ListDriver\BuildListContract;
use HeimrichHannot\FlareBundle\Contract\ListDriver\BuildQueryContract;
use HeimrichHannot\FlareBundle\Contract\OptionsContract;
use HeimrichHannot\FlareBundle\Contract\TransformerContract;
use HeimrichHannot\FlareBundle\Contao\DataContainer\Builder\DcaBuilderInterface;
use HeimrichHannot\FlareBundle\Contao\DcaContext;
use HeimrichHannot\FlareBundle\List\ListCompoundBuilder;
use HeimrichHannot\FlareBundle\Model\ListModel;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilderInterface;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
use HeimrichHannot\FlareBundle\Query\ListQueryBuilderInterface;
use HeimrichHannot\FlareBundle\Query\ListQueryContext;
use HeimrichHannot\FlareBundle\Query\SqlQueryStruct;
use HeimrichHannot\FlareBundle\Query\TableAliasRegistry;
use Symfony\Component\OptionsResolver\OptionsResolver;

abstract class AbstractListDriver implements
    ListDriverInterface, BuildListContract, BuildQueryContract, DcaContract, OptionsContract, TransformerContract
{
    public function resolveDcTable(string $type, array $config, array $attributes): string
    {
        return ((string) ($config['dc'] ?? '') ?: (string) ($attributes['dataContainer'] ?? ''));
    }

    /**
     * Declares the type's config schema on top of {@see \HeimrichHannot\FlareBundle\List\BaseListOptions}.
     */
    public function configureOptions(OptionsResolver $resolver): void {}

    public function configureTransformers(TransformerMap $transformers): void
    {
        $transformers->set(
            sourceClass: ListModel::class,
            transformer: $this->transformListModel(...),
        );
    }

    /**
     * Translates a stored tl_flare_list model into the type's canonical config values (unresolved).
     * Base columns are already translated by {@see \HeimrichHannot\FlareBundle\List\BaseListOptions}.
     */
    protected function transformListModel(ConfigBuilder $config, ListModel $model): void {}

    public function buildDca(DcaBuilderInterface $builder, DcaContext $context): void {}

    public function buildTableRegistry(TableAliasRegistry $registry): void {}

    public function buildBaseQuery(SqlQueryStruct $struct): void {}

    public function buildTableCatalog(TableCatalogBuilderInterface $builder, TableCatalogContext $context): void {}

    public function buildQuery(ListQueryBuilderInterface $builder, ListQueryContext $context): void {}

    public function buildList(ListCompoundBuilder $builder): void {}
}
