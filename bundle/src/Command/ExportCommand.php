<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Command;

use HeimrichHannot\FlareSandbox\Export\DcaReferences;
use HeimrichHannot\FlareSandbox\Export\YamlExporter;
use HeimrichHannot\FlareSandbox\Fixture\FixtureReader;
use HeimrichHannot\FlareSandbox\Instance;
use HeimrichHannot\FlareSandbox\Reference\ReferenceResolver;
use HeimrichHannot\FlareSandbox\Store\Reader;
use HeimrichHannot\FlareSandbox\Store\SchemaReader;
use HeimrichHannot\FlareSandbox\Translation\Rules\RulesCatalog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Writes the lead's synced tables to `fixtures/custom/export/` as YAML, replacing that directory.
 */
#[AsCommand(
    name: 'sandbox:export',
    description: 'Export the lead\'s synced tables to fixtures/custom/export (lead only)',
)]
final class ExportCommand extends Command
{
    private const DEFAULT_DIR = '/fixtures/default';
    private const CUSTOM_DIR = '/fixtures/custom';
    private const EXPORT_DIR = '/fixtures/custom/export';

    /** Tables outside the export that records still point to; their names come from the fixtures. */
    private const EXTERNAL_TABLES = ['tl_layout', 'tl_theme', 'tl_module'];

    /**
     * @param list<string> $syncedTables
     */
    public function __construct(
        private readonly SchemaReader $schemaReader,
        private readonly Reader $reader,
        private readonly DcaReferences $dca,
        private readonly array $syncedTables,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $instance = Instance::fromEnvironment();

        if (!$instance->isLead) {
            $output->writeln(sprintf(
                '<error>sandbox:export runs on the lead only (SANDBOX_LEAD=%s), this is %s.</error>',
                OutputFormatter::escape((string) \getenv('SANDBOX_LEAD')),
                OutputFormatter::escape($instance->name),
            ));

            return Command::FAILURE;
        }

        try {
            $rules = RulesCatalog::forVersionKey($instance->versionKey());
            $fixtureNames = $this->fixtureNames();
            $dataset = $this->reader->read(
                $this->syncedTables,
                $this->schemaReader->read($this->syncedTables),
                $rules,
                $fixtureNames,
            );

            $external = array_intersect_key($fixtureNames, array_flip(self::EXTERNAL_TABLES));
            (new YamlExporter($this->dca))->write($dataset, self::EXPORT_DIR, $external);
        } catch (\Throwable $e) {
            $output->writeln(sprintf(
                '<error>sandbox:export failed: %s: %s</error>',
                $e::class,
                OutputFormatter::escape($e->getMessage()),
            ));

            return Command::FAILURE;
        }

        $count = 0;

        foreach ($dataset->tables() as $table) {
            $count += \count($dataset->records($table));
        }

        $output->writeln(sprintf(
            'sandbox:export: %d records of %d tables into fixtures/custom/export (it now replaces fixtures/default '
            . 'for these tables on the next reset)',
            $count,
            \count($dataset->tables()),
        ));

        return Command::SUCCESS;
    }

    /**
     * The names the fixtures give their records, read exactly as the last reset loaded them (an earlier export
     * included: its `_id`s are pinned), under the ids the loader assigned: the export names a record by it when its id
     * matches, so a custom file that extends a record by name still merges into it. Layouts, themes and modules are
     * named this way only.
     *
     * @return array<string, array<int, string>> Table => id => record name
     */
    private function fixtureNames(): array
    {
        $dataset = (new FixtureReader())->read(self::DEFAULT_DIR, self::CUSTOM_DIR, $this->syncedTables);
        $assigned = (new ReferenceResolver())->assignIds($dataset);
        $names = [];

        foreach ($assigned->tables() as $table) {
            foreach ($assigned->records($table) as $record) {
                $names[$table][(int) $record->id] = $record->name;
            }
        }

        return $names;
    }
}
