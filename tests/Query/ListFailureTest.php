<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query;

use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\List\Driver\AbstractListDriver;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\Query\ListFailure;
use PHPUnit\Framework\TestCase;

final class ListFailureTest extends TestCase
{
    public function testWrapsAnExceptionOfAStoredList(): void
    {
        $driver = new class extends AbstractListDriver {};
        $source = 'tl_flare_list.5';
        $list = new ListCompound(driver: $driver, type: 'test_list', dc: 'tl_test', source: $source);
        $previous = new \RuntimeException('boom', 7);

        $failure = ListFailure::wrap($previous, $list, 'Some::method');

        self::assertSame('[FLARE] The list has failed: boom', $failure->getMessage());
        self::assertSame(0, $failure->getCode());
        self::assertSame($previous, $failure->getPrevious());
        self::assertSame('Some::method', $failure->getMethod());
        self::assertSame('tl_flare_list.5', $failure->getSource());
    }

    public function testAListWithoutASourceIsInlined(): void
    {
        $driver = new class extends AbstractListDriver {};
        $list = new ListCompound(driver: $driver, type: 'test_list', dc: 'tl_test');

        $failure = ListFailure::wrap(new FilterException('inner'), $list, 'Some::method');

        self::assertSame('list inlined', $failure->getSource());
    }

    public function testAFilterExceptionIsWrappedAgain(): void
    {
        $driver = new class extends AbstractListDriver {};
        $list = new ListCompound(driver: $driver, type: 'test_list', dc: 'tl_test');
        $inner = new FilterException('inner', method: 'Other::method', source: 'filter.1');

        $failure = ListFailure::wrap($inner, $list, 'Some::method');

        self::assertNotSame($inner, $failure);
        self::assertSame($inner, $failure->getPrevious());
        self::assertSame('[FLARE] The list has failed: inner', $failure->getMessage());
    }
}
