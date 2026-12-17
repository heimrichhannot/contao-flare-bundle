<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

use HeimrichHannot\FlareSandbox\Instance;
use HeimrichHannot\FlareSandbox\Store\Reader;
use HeimrichHannot\FlareSandbox\Store\SchemaReader;
use HeimrichHannot\FlareSandbox\Translation\Rules\RulesCatalog;

/**
 * The lead's side of a sync: on a change (or forced) the next generation, a snapshot of the synced tables, the push.
 */
final class Syncer
{
    /**
     * @param list<string> $syncedTables
     */
    public function __construct(
        private readonly ChangeDetector $detector,
        private readonly State $state,
        private readonly SchemaReader $schemaReader,
        private readonly Reader $reader,
        private readonly Pusher $pusher,
        private readonly array $syncedTables,
    ) {
    }

    /**
     * @return array{generation: int, followers: array<string, string|null>}|null Null when nothing changed (and not
     *         forced); else the generation pushed and each follower's error (null: applied or already newer)
     */
    public function sync(bool $force = false): ?array
    {
        if (!$this->detector->hasChanged() && !$force) {
            return null;
        }

        try {
            $instance = Instance::fromEnvironment();
            $rules = RulesCatalog::forVersionKey($instance->versionKey());
            $schemas = $this->schemaReader->read($this->syncedTables);

            // Increment and read under one lock: a higher generation always carries a later (or the same) state.
            $snapshot = $this->state->exclusively('generation', fn (): Snapshot => new Snapshot(
                $this->state->increment('generation'),
                $instance->name,
                $this->reader->read($this->syncedTables, $schemas, $rules),
                $this->reader->defaults($this->syncedTables, $schemas, $rules),
            ));
        } catch (\Throwable $e) {
            // Forget the fingerprint, so the next request tries again.
            $this->state->set('fingerprint', '');
            $this->state->set('last_error', 'snapshot failed: ' . $e->getMessage());

            throw $e;
        }

        $this->state->set('last_error', '');

        return ['generation' => $snapshot->generation, 'followers' => $this->pusher->push($snapshot)];
    }
}
