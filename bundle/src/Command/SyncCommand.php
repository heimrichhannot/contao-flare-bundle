<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Command;

use HeimrichHannot\FlareSandbox\Instance;
use HeimrichHannot\FlareSandbox\Sync\State;
use HeimrichHannot\FlareSandbox\Sync\Syncer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * On the lead: push the synced tables to the followers now. With --status (any instance): this instance's state.
 */
#[AsCommand(name: 'sandbox:sync', description: 'Push the lead\'s synced tables to the followers, or show the state')]
final class SyncCommand extends Command
{
    public function __construct(
        private readonly Syncer $syncer,
        private readonly State $state,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', null, InputOption::VALUE_NONE, 'Push even if nothing changed')
            ->addOption('status', null, InputOption::VALUE_NONE, 'Show generation, last error and warnings, and on '
                . 'the lead the followers');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $instance = Instance::fromEnvironment();

        if ($input->getOption('status')) {
            return $this->status($instance, $output);
        }

        if (!$instance->isLead) {
            $output->writeln(sprintf(
                '<error>sandbox:sync pushes from the lead only (SANDBOX_LEAD=%s), this is %s; --status works '
                . 'everywhere.</error>',
                OutputFormatter::escape((string) \getenv('SANDBOX_LEAD')),
                OutputFormatter::escape($instance->name),
            ));

            return Command::FAILURE;
        }

        try {
            $result = $this->syncer->sync((bool) $input->getOption('force'));
        } catch (\Throwable $e) {
            $output->writeln(sprintf(
                '<error>sandbox:sync failed: %s: %s</error>',
                $e::class,
                OutputFormatter::escape($e->getMessage()),
            ));

            return Command::FAILURE;
        }

        if (null === $result) {
            $output->writeln('sandbox:sync: nothing changed (use --force to push anyway)');

            return Command::SUCCESS;
        }

        $failed = false;
        $known = $this->followers();

        foreach ($result['followers'] as $follower => $error) {
            $generation = $known[$follower]['generation'] ?? null;

            if (null === $error && $generation !== $result['generation']) {
                // 204: the follower kept a newer generation, e.g. after the lead's database alone was reset.
                $error = sprintf('ignored, the follower is at generation %s', $generation ?? 'unknown');
            }

            $failed = $failed || null !== $error;
            $output->writeln(sprintf(
                '%s %s: %s',
                null === $error ? 'ok    ' : 'FAILED',
                $follower,
                null === $error ? 'generation ' . $result['generation'] : OutputFormatter::escape($error),
            ));
        }

        $output->writeln(sprintf(
            'sandbox:sync: generation %d pushed to %d followers',
            $result['generation'],
            \count($result['followers']),
        ));

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    private function status(Instance $instance, OutputInterface $output): int
    {
        $warnings = json_decode($this->state->get('last_warnings') ?? '[]', true);
        $warnings = \is_array($warnings) ? $warnings : [];

        $output->writeln(sprintf('instance: %s%s', $instance->name, $instance->isLead ? ' (lead)' : ''));
        $output->writeln('generation: ' . ($this->state->get('generation') ?? '0'));
        $output->writeln('last_error: ' . OutputFormatter::escape($this->state->get('last_error') ?: '-'));
        $output->writeln(sprintf('last_warnings: %d', \count($warnings)));

        foreach ($warnings as $warning) {
            $output->writeln('  ' . OutputFormatter::escape((string) $warning));
        }

        if ($instance->isLead) {
            $output->writeln('followers:');

            foreach ($this->followers() as $follower => $entry) {
                $output->writeln(OutputFormatter::escape(sprintf(
                    '  %s: generation %s (last pushed %s), %d warnings%s',
                    $follower,
                    $entry['generation'] ?? 'unknown',
                    $entry['pushed'] ?? '-',
                    $entry['warnings'] ?? 0,
                    null === ($entry['error'] ?? null) ? '' : ', error: ' . $entry['error'],
                )));
            }
        }

        return Command::SUCCESS;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function followers(): array
    {
        $followers = json_decode($this->state->get('followers') ?? '', true);

        return \is_array($followers) ? $followers : [];
    }
}
