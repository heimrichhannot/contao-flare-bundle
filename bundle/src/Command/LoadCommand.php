<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Command;

use HeimrichHannot\FlareSandbox\Fixture\FixtureException;
use HeimrichHannot\FlareSandbox\Fixture\FixtureReader;
use HeimrichHannot\FlareSandbox\Instance;
use HeimrichHannot\FlareSandbox\Reference\ReferenceResolver;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Store\SchemaReader;
use HeimrichHannot\FlareSandbox\Store\Writer;
use HeimrichHannot\FlareSandbox\Translation\Rules\Contao413;
use HeimrichHannot\FlareSandbox\Translation\Rules\Contao53;
use HeimrichHannot\FlareSandbox\Translation\Rules\Contao57;
use HeimrichHannot\FlareSandbox\Translation\TranslationException;
use HeimrichHannot\FlareSandbox\Translation\VersionRules;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Replaces this instance's fixture tables with the YAML fixtures: read, assign ids, resolve references, translate to
 * this Contao version, write in one transaction.
 */
#[AsCommand(name: 'sandbox:load', description: 'Load the YAML fixtures into this instance, replacing their tables')]
final class LoadCommand extends Command
{
    private const DEFAULT_DIR = '/fixtures/default';
    private const CUSTOM_DIR = '/fixtures/custom';

    /**
     * @param list<string> $syncedTables
     */
    public function __construct(
        private readonly SchemaReader $schemaReader,
        private readonly Writer $writer,
        private readonly array $syncedTables,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $rules = $this->rulesFor(Instance::fromEnvironment()->versionKey());

            $reader = new FixtureReader();
            $dataset = $reader->read(self::DEFAULT_DIR, self::CUSTOM_DIR, $this->syncedTables);

            foreach ($reader->notices() as $notice) {
                $output->writeln('notice: ' . OutputFormatter::escape($notice));
            }

            $resolver = new ReferenceResolver();
            $assigned = $resolver->assignIds($dataset);
            $resolved = new Dataset();

            foreach ($assigned->tables() as $table) {
                foreach ($assigned->records($table) as $record) {
                    $resolved->add($resolver->resolve($record));
                }
            }

            $warnings = $this->writer->replace($resolved, $this->schemaReader->read($resolved->tables()), $rules);
        } catch (\Throwable $e) {
            // Fixture and translation errors name source, record and column themselves; others get their class.
            $known = $e instanceof FixtureException || $e instanceof TranslationException;
            $output->writeln(sprintf(
                '<error>sandbox:load failed: %s%s</error>',
                $known ? '' : $e::class . ': ',
                OutputFormatter::escape($e->getMessage()),
            ));

            return Command::FAILURE;
        }

        foreach ($warnings as $warning) {
            $output->writeln('warning: ' . OutputFormatter::escape($warning));
        }

        $count = 0;

        foreach ($resolved->tables() as $table) {
            $count += \count($resolved->records($table));
        }

        $output->writeln(sprintf(
            'sandbox:load: %d records into %d tables (Contao %s, %d warnings)',
            $count,
            \count($resolved->tables()),
            $rules->versionKey(),
            \count($warnings),
        ));

        return Command::SUCCESS;
    }

    private function rulesFor(string $versionKey): VersionRules
    {
        foreach ([new Contao413(), new Contao53(), new Contao57()] as $rules) {
            if ($rules->versionKey() === $versionKey) {
                return $rules;
            }
        }

        throw new \RuntimeException(sprintf('No translation rules for Contao %s.', $versionKey));
    }
}
