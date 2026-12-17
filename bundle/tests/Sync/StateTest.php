<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Sync;

use HeimrichHannot\FlareSandbox\Sync\State;
use PHPUnit\Framework\TestCase;

final class StateTest extends TestCase
{
    public function testAMissingNameIsNull(): void
    {
        $this->assertNull((new State(SyncDatabase::create()))->get('generation'));
    }

    public function testSetOverwritesAndKeepsOneRowPerName(): void
    {
        $connection = SyncDatabase::create();
        $state = new State($connection);

        $state->set('last_error', 'broken');
        $state->set('last_error', 'broken');
        $state->set('last_error', '');

        $this->assertSame('', $state->get('last_error'));
        $this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM tl_sandbox_state'));
    }

    public function testIncrementStartsAtOneAndCounts(): void
    {
        $state = new State(SyncDatabase::create());

        $this->assertSame(1, $state->increment('generation'));
        $this->assertSame(2, $state->increment('generation'));
        $this->assertSame('2', $state->get('generation'));

        $state->set('generation', '41');
        $this->assertSame(42, $state->increment('generation'));
    }

    public function testIncrementCountsAValuelessRowAsZero(): void
    {
        $state = new State(SyncDatabase::create());
        $state->exclusively('generation', static fn (): null => null);

        $this->assertNull($state->get('generation'));
        $this->assertSame(1, $state->increment('generation'));
    }

    public function testExclusiveWorkIsRolledBackOnFailure(): void
    {
        $state = new State(SyncDatabase::create());
        $state->set('generation', '1');

        try {
            $state->exclusively('generation', function () use ($state): never {
                $state->set('generation', '2');

                throw new \RuntimeException('failed');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame('1', $state->get('generation'));
        $this->assertSame('3', $state->exclusively('generation', static fn (): string => '3'));
    }
}
