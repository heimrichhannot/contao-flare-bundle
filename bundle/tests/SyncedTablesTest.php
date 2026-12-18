<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests;

use HeimrichHannot\FlareSandbox\Fixture\FixtureReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class SyncedTablesTest extends TestCase
{
    /** @return list<string> */
    private function syncedTables(): array
    {
        $config = Yaml::parseFile(__DIR__ . '/../config/services.yaml');

        return $config['parameters']['flare_sandbox.synced_tables'];
    }

    public function testTheJobTablesAreSynced(): void
    {
        $this->assertContains('tl_sandbox_job_archive', $this->syncedTables());
        $this->assertContains('tl_sandbox_job', $this->syncedTables());
    }

    /** The export names a parent by its alias, so a synced table without one could not be exported. */
    public function testEverySyncedTableHasAReferenceAlias(): void
    {
        foreach ($this->syncedTables() as $table) {
            $this->assertContains($table, FixtureReader::ALIASES, $table);
        }
    }
}
