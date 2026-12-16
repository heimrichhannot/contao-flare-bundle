<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

use HeimrichHannot\FlareSandbox\Instance;
use HeimrichHannot\FlareSandbox\Store\SchemaReader;
use HeimrichHannot\FlareSandbox\Store\Writer;
use HeimrichHannot\FlareSandbox\Translation\Rules\RulesCatalog;
use HeimrichHannot\FlareSandbox\Translation\VersionRules;

/**
 * Applies a lead's snapshot on a follower: all synced tables replaced in one transaction, or nothing.
 */
final class Applier
{
    /**
     * @param list<string> $syncedTables
     * @param VersionRules|null $rules This instance's rules; null: by the installed Contao version
     */
    public function __construct(
        private readonly SchemaReader $schemaReader,
        private readonly Writer $writer,
        private readonly State $state,
        private readonly array $syncedTables,
        private readonly ?VersionRules $rules = null,
    ) {
    }

    /**
     * Ignores a snapshot whose generation is not newer than the stored one (false). Otherwise replaces the synced
     * tables, stores the generation and the warnings and clears the last error (true). On any failure nothing
     * changes but `last_error` (the message, naming the snapshot), and the exception is rethrown.
     */
    public function apply(Snapshot $snapshot): bool
    {
        try {
            $rules = $this->rules ?? RulesCatalog::forVersionKey(Instance::fromEnvironment()->versionKey());
            $schemas = $this->schemaReader->read($this->syncedTables);

            // Concurrent applies queue here: an older snapshot never overwrites a newer one.
            $applied = $this->state->exclusively('generation', function () use ($snapshot, $schemas, $rules): bool {
                if ($snapshot->generation <= (int) $this->state->get('generation')) {
                    return false;
                }

                $warnings = $this->writer->replace(
                    $snapshot->records,
                    $schemas,
                    $rules,
                    $this->syncedTables,
                    $snapshot->defaults,
                );

                $this->state->set('generation', (string) $snapshot->generation);
                $this->state->set('last_error', '');
                $this->state->set('last_warnings', json_encode($warnings, \JSON_THROW_ON_ERROR));

                return true;
            });
        } catch (\Throwable $e) {
            // Record errors start with the snapshot's name already (see Snapshot::fromJson()).
            $prefix = sprintf('%s generation %d: ', $snapshot->source, $snapshot->generation);
            $message = $e->getMessage();
            $this->state->set('last_error', str_starts_with($message, $prefix) ? $message : $prefix . $message);

            throw $e;
        }

        return $applied;
    }
}
