<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

/**
 * Tells whether the synced tables changed since the last check, by a fingerprint of their checksums.
 */
final class ChangeDetector
{
    /**
     * @param list<string> $syncedTables
     */
    public function __construct(
        private readonly State $state,
        private readonly TableChecksums $checksums,
        private readonly array $syncedTables,
    ) {
    }

    /**
     * @param list<string> $tables
     */
    public function fingerprint(array $tables): string
    {
        $parts = array_map(fn (string $table): string => $table . ':' . $this->checksums->checksum($table), $tables);

        return hash('sha256', implode("\n", $parts));
    }

    /**
     * Compares the synced tables' fingerprint with the stored one and stores the new one. True without a stored one.
     */
    public function hasChanged(): bool
    {
        $fingerprint = $this->fingerprint($this->syncedTables);

        if ($fingerprint === $this->state->get('fingerprint')) {
            return false;
        }

        $this->state->set('fingerprint', $fingerprint);

        return true;
    }
}
