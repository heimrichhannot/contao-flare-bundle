<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Sync;

use HeimrichHannot\FlareSandbox\Sync\ChangeDetector;
use HeimrichHannot\FlareSandbox\Sync\State;
use HeimrichHannot\FlareSandbox\Sync\TableChecksums;
use PHPUnit\Framework\TestCase;

final class ChangeDetectorTest extends TestCase
{
    private State $state;

    /** @var array<string, string> */
    private array $checksums = ['tl_page' => '111', 'tl_news' => '222'];

    protected function setUp(): void
    {
        $this->state = new State(SyncDatabase::create());
    }

    public function testAnUnchangedFingerprintReportsNoChange(): void
    {
        $detector = $this->detector();

        $this->assertTrue($detector->hasChanged(), 'Without a stored fingerprint, everything is a change.');
        $this->assertFalse($detector->hasChanged());
        $this->assertFalse($detector->hasChanged());
    }

    public function testAChangedFingerprintIsStored(): void
    {
        $detector = $this->detector();
        $detector->hasChanged();
        $before = $this->state->get('fingerprint');

        $this->checksums['tl_news'] = '333';

        $this->assertTrue($detector->hasChanged());
        $this->assertNotSame($before, $this->state->get('fingerprint'));
        $this->assertSame($detector->fingerprint(SyncDatabase::SYNCED_TABLES), $this->state->get('fingerprint'));
        $this->assertFalse($detector->hasChanged());
    }

    public function testTheFingerprintTellsTablesApart(): void
    {
        $detector = $this->detector();
        $fingerprint = $detector->fingerprint(SyncDatabase::SYNCED_TABLES);

        // The same checksums under swapped tables are another state.
        $this->checksums = ['tl_page' => '222', 'tl_news' => '111'];

        $this->assertNotSame($fingerprint, $detector->fingerprint(SyncDatabase::SYNCED_TABLES));
    }

    private function detector(): ChangeDetector
    {
        // Reads the test's current checksums on every call.
        $checksums = new class (fn (string $table): string => $this->checksums[$table]) implements TableChecksums {
            /**
             * @param \Closure(string): string $read
             */
            public function __construct(private readonly \Closure $read)
            {
            }

            public function checksum(string $table): string
            {
                return ($this->read)($table);
            }
        };

        return new ChangeDetector($this->state, $checksums, SyncDatabase::SYNCED_TABLES);
    }
}
