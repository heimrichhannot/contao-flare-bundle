<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\EventListener\QueryStructModifier;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use HeimrichHannot\FlareBundle\Engine\Intent\AggregationIntent;
use HeimrichHannot\FlareBundle\Event\ModifyListQueryStructEvent;
use HeimrichHannot\FlareBundle\EventListener\QueryStructModifier\ConditionsModifierListener;
use HeimrichHannot\FlareBundle\List\Driver\ListDriverInterface;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\Query\FilterConditions;
use HeimrichHannot\FlareBundle\Query\ListQueryConfig;
use HeimrichHannot\FlareBundle\Query\SqlQueryStruct;
use HeimrichHannot\FlareBundle\Query\TableAliasRegistry;
use PHPUnit\Framework\TestCase;

final class ConditionsModifierListenerTest extends TestCase
{
    public function testTokensBecomeTheQuotedIdentifiersTheColumnCallsReturnedBefore(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn (string $id): string => "`{$id}`");
        $connection->method('createExpressionBuilder')->willReturn(new ExpressionBuilder($connection));

        $conditions = new FilterConditions(
            'main',
            '{{main.title}} = :_1_1_v AND {{rel.name}} IS NOT NULL',
            ['_1_1_v' => '{{main.password}}'],
            ['_1_1_v' => ParameterType::STRING],
            ['main.title', 'rel.name'],
        );
        $event = $this->event([$conditions]);

        (new ConditionsModifierListener($connection))($event);

        self::assertSame('`main.title` = :_1_1_v AND `rel.name` IS NOT NULL', $event->queryStruct->getConditions());
        self::assertSame(['_1_1_v' => '{{main.password}}'], $event->queryStruct->getParams());
    }

    /**
     * @param list<FilterConditions> $conditions
     */
    private function event(array $conditions): ModifyListQueryStructEvent
    {
        $driver = new class implements ListDriverInterface {
            public function resolveDcTable(string $type, array $config, array $attributes): string
            {
                return 'tl_test';
            }
        };

        $list = new ListCompound(driver: $driver, type: 'test_list', dc: 'tl_test');
        $intent = new AggregationIntent();
        $config = new ListQueryConfig(list: $list, intent: $intent, filterValues: []);
        $registry = new TableAliasRegistry();
        $struct = new SqlQueryStruct();

        return new ModifyListQueryStructEvent(
            filterQueries: $conditions,
            config: $config,
            tableAliasRegistry: $registry,
            queryStruct: $struct,
        );
    }
}
