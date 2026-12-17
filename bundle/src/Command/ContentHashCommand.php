<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * One MD5 per synced table over its rows, ordered by id, every column but `tstamp`: what `bin/reset` compares between
 * the fixture load and the final sync, to prove that both leave a follower with the same content.
 */
#[AsCommand(name: 'sandbox:content-hash', description: 'Print an MD5 of every synced table without tstamp')]
final class ContentHashCommand extends Command
{
    /**
     * @param list<string> $syncedTables
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly array $syncedTables,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->syncedTables as $table) {
            $rows = $this->connection->fetchAllAssociative(
                sprintf('SELECT * FROM %s ORDER BY id', $this->connection->quoteIdentifier($table)),
            );

            foreach ($rows as &$row) {
                unset($row['tstamp']);
            }

            unset($row);

            $output->writeln(sprintf('%s %s', $table, md5(serialize($rows))));
        }

        return Command::SUCCESS;
    }
}
