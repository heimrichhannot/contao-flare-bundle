<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Integration\CodefogTags\FilterCallback;

use Codefog\TagsBundle\Manager\ManagerInterface;
use HeimrichHannot\FlareBundle\Contao\DataContainer\Builder\DcaBuilder;
use HeimrichHannot\FlareBundle\Contao\DcaContext;
use HeimrichHannot\FlareBundle\Event\FilterElementBuildDcaEvent;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\CfgTagsJoinAttribute;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\FilterCallback\TargetAliasCallback;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\FilterElement\CodefogTagsChoiceFilterElement;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsJoinsRegistry;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\TagsTables;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Tests\Fixture\FilterModelFixture;
use HeimrichHannot\FlareBundle\Tests\Fixture\ListModelFixture;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../Fixture/Codefog/stand_ins.php';

final class TargetAliasCallbackTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private ?array $dcaBefore = null;

    protected function setUp(): void
    {
        $this->dcaBefore = $GLOBALS['TL_DCA'][FilterModel::getTable()] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->dcaBefore === null) {
            unset($GLOBALS['TL_DCA'][FilterModel::getTable()]);

            return;
        }

        $GLOBALS['TL_DCA'][FilterModel::getTable()] = $this->dcaBefore;
    }

    public function testOffersTheTagsAliasesOfTheCatalog(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        TagsTables::declare($builder->forEvent(), 'tl_news');
        $catalog = $builder->build();

        $options = $this->optionsOf($this->context(static fn (): TableCatalog => $catalog));

        self::assertSame(['codefog_tags_news' => 'codefog_tags_news [tl_cfg_tag]'], $options);
    }

    public function testAListWithoutACatalogKeepsTheFieldAsIs(): void
    {
        self::assertNull($this->optionsOf($this->context(static fn (): null => null)));
    }

    /**
     * @return array<string, string>|null null if the callback left the field alone
     */
    private function optionsOf(DcaContext $context): ?array
    {
        $registry = new CfgTagsJoinsRegistry();

        foreach (['tl_news', 'tl_calendar_events'] as $table) {
            $base = \substr($table, 3);
            $manager = $this->createStub(ManagerInterface::class);

            $registry->register("codefog_tags_{$base}", new CfgTagsJoinAttribute(
                joinTable: "tl_cfg_tag_{$base}",
                joinAlias: "codefog_tags_{$base}_join",
                tagsField: 'tags',
                dcTable: $table,
                manager: $manager,
            ));
        }

        $dca = new DcaBuilder();
        (new TargetAliasCallback($registry))(new FilterElementBuildDcaEvent($dca, $context));

        $GLOBALS['TL_DCA'][FilterModel::getTable()] = ['fields' => []];
        $dca->apply(FilterModel::getTable(), CodefogTagsChoiceFilterElement::TYPE, applyPalette: false);

        $callback = $GLOBALS['TL_DCA'][FilterModel::getTable()]['fields']['targetAlias']['options_callback'] ?? null;

        return $callback === null ? null : $callback();
    }

    /**
     * @param \Closure(): ?TableCatalog $catalogFactory
     */
    private function context(\Closure $catalogFactory): DcaContext
    {
        return new DcaContext(
            table: FilterModel::getTable(),
            type: CodefogTagsChoiceFilterElement::TYPE,
            listModel: new ListModelFixture(['dc' => 'tl_news']),
            filterModel: new FilterModelFixture(['targetAlias' => '']),
            tableCatalogFactory: $catalogFactory,
        );
    }
}
