<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Sync;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Store\SchemaReader;
use HeimrichHannot\FlareSandbox\Store\Writer;
use HeimrichHannot\FlareSandbox\Sync\Applier;
use HeimrichHannot\FlareSandbox\Sync\Snapshot;
use HeimrichHannot\FlareSandbox\Sync\State;
use HeimrichHannot\FlareSandbox\Translation\Rule\AbsentColumn;
use HeimrichHannot\FlareSandbox\Translation\Rule\Rule;
use HeimrichHannot\FlareSandbox\Translation\Translator;
use HeimrichHannot\FlareSandbox\Translation\VersionRules;
use PHPUnit\Framework\TestCase;

final class ApplierTest extends TestCase
{
    private Connection $connection;
    private State $state;

    protected function setUp(): void
    {
        $this->connection = SyncDatabase::create();
        $this->state = new State($this->connection);
    }

    public function testAnOlderGenerationIsIgnored(): void
    {
        $applier = $this->applier();

        $this->assertTrue($applier->apply($this->snapshot(2, [$this->page(1, 'Newer')])));
        $this->assertFalse($applier->apply($this->snapshot(1, [$this->page(1, 'Older')])));
        $this->assertFalse($applier->apply($this->snapshot(2, [$this->page(1, 'Same generation')])));

        $this->assertSame('Newer', $this->connection->fetchOne('SELECT title FROM tl_page WHERE id = 1'));
        $this->assertSame('2', $this->state->get('generation'));
    }

    public function testAFailedApplyRollsBackAndRecordsTheError(): void
    {
        $applier = $this->applier();
        $applier->apply($this->snapshot(1, [$this->page(1, 'Home'), $this->news(3, 1, 'First')]));

        $broken = $this->snapshot(2, [
            $this->page(1, 'Changed'),
            new NeutralRecord('tl_news', 'news-3', 3, ['pid' => 1, 'headline' => 'x', 'teaserBogus' => 'y'], [], 'x'),
        ]);

        try {
            $applier->apply($broken);
            $this->fail('An unknown column must fail the apply.');
        } catch (\Throwable) {
        }

        $this->assertSame('Home', $this->connection->fetchOne('SELECT title FROM tl_page WHERE id = 1'));
        $this->assertSame('First', $this->connection->fetchOne('SELECT headline FROM tl_news WHERE id = 3'));
        $this->assertSame('1', $this->state->get('generation'));

        $error = (string) $this->state->get('last_error');
        $this->assertStringContainsString('tl_news', $error);
        $this->assertStringContainsString('news-3', $error);
        $this->assertStringContainsString('teaserBogus', $error);
        $this->assertStringContainsString('contao57 generation 2', $error);
    }

    public function testAFailedInsertRollsBackEveryTable(): void
    {
        $applier = $this->applier();
        $applier->apply($this->snapshot(1, [$this->page(1, 'Home'), $this->news(3, 1, 'First')]));

        // tl_page is already replaced when the duplicate id in tl_news fails: the transaction must undo it.
        $duplicate = $this->snapshot(2, [$this->page(1, 'Changed'), $this->news(4, 1, 'A'), $this->news(4, 1, 'B')]);

        try {
            $applier->apply($duplicate);
            $this->fail('A duplicate id must fail the apply.');
        } catch (\Throwable) {
        }

        $this->assertSame('Home', $this->connection->fetchOne('SELECT title FROM tl_page WHERE id = 1'));
        $this->assertSame([3], $this->ids('tl_news'));
        $this->assertSame('1', $this->state->get('generation'));
        $this->assertStringContainsString('tl_news#news-4', (string) $this->state->get('last_error'));
    }

    public function testAFollowerGetsTheLeadsDefaultsNotItsOwnAndKeepsTstamp(): void
    {
        $dataset = new Dataset();
        $dataset->add(new NeutralRecord('tl_page', 'draft', 1, ['title' => 'Draft', 'tstamp' => 0], [], 'x'));
        $snapshot = Snapshot::fromJson((new Snapshot(
            1,
            'contao57',
            $dataset,
            ['tl_page' => ['alias' => 'lead-default', 'title' => '']],
        ))->toJson());

        $this->applier()->apply($snapshot);

        $row = $this->connection->fetchAssociative('SELECT tstamp, title, alias FROM tl_page WHERE id = 1');
        $this->assertSame(['tstamp' => '0', 'title' => 'Draft', 'alias' => 'lead-default'], array_map('strval', $row));
    }

    public function testIdsOfTheLeadAreKept(): void
    {
        $this->applier()->apply($this->snapshot(1, [
            $this->page(7, 'Seven'),
            $this->page(42, 'Forty-two'),
            $this->news(1000, 42, 'Far away'),
        ]));

        $this->assertSame([7, 42], $this->ids('tl_page'));
        $this->assertSame([1000], $this->ids('tl_news'));
        $this->assertSame('42', (string) $this->connection->fetchOne('SELECT pid FROM tl_news WHERE id = 1000'));
    }

    public function testAnEmptySyncedTableIsEmptiedOnTheFollower(): void
    {
        $applier = $this->applier();
        $applier->apply($this->snapshot(1, [$this->page(1, 'Home'), $this->news(3, 1, 'First')]));

        $applier->apply($this->snapshot(2, [$this->page(1, 'Home')]));

        $this->assertSame([], $this->ids('tl_news'));
        $this->assertSame([1], $this->ids('tl_page'));
    }

    public function testASuccessfulApplyClearsTheErrorAndStoresTheWarnings(): void
    {
        $applier = $this->applier(new AbsentColumn('tl_page', 'searchIndexer'));
        $this->state->set('last_error', 'an earlier failure');

        $applier->apply($this->snapshot(1, [
            new NeutralRecord('tl_page', 'home', 1, ['title' => 'Home', 'searchIndexer' => 'never_index'], [], 'x'),
        ]));

        $this->assertSame('', $this->state->get('last_error'));
        $warnings = json_decode((string) $this->state->get('last_warnings'), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('searchIndexer', $warnings[0]);
    }

    private function applier(Rule ...$rules): Applier
    {
        $translator = new Translator();

        return new Applier(
            new SchemaReader($this->connection),
            new Writer($this->connection, $translator),
            $this->state,
            SyncDatabase::SYNCED_TABLES,
            $this->rules($rules),
        );
    }

    /**
     * @param list<NeutralRecord> $records
     */
    private function snapshot(int $generation, array $records): Snapshot
    {
        $dataset = new Dataset();

        foreach ($records as $record) {
            $dataset->add($record);
        }

        // Through JSON, as the lead sends it: the records get their sync sources.
        return Snapshot::fromJson((new Snapshot($generation, 'contao57', $dataset))->toJson());
    }

    private function page(int $id, string $title): NeutralRecord
    {
        return new NeutralRecord('tl_page', 'page-' . $id, $id, ['title' => $title], [], 'x');
    }

    private function news(int $id, int $pid, string $headline): NeutralRecord
    {
        return new NeutralRecord('tl_news', 'news-' . $id, $id, ['pid' => $pid, 'headline' => $headline], [], 'x');
    }

    /**
     * @return list<int>
     */
    private function ids(string $table): array
    {
        $ids = $this->connection->fetchFirstColumn(sprintf('SELECT id FROM %s ORDER BY id', $table));

        return array_map('intval', $ids);
    }

    /**
     * @param list<Rule> $rules
     */
    private function rules(array $rules): VersionRules
    {
        return new class ($rules) implements VersionRules {
            /**
             * @param list<Rule> $rules
             */
            public function __construct(private readonly array $rules)
            {
            }

            public function versionKey(): string
            {
                return '4.13';
            }

            public function rules(): array
            {
                return $this->rules;
            }
        };
    }
}
