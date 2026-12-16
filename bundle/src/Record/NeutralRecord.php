<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Record;

/**
 * One record in the neutral form (Contao 5.7 column names and value formats), references still unresolved.
 */
final class NeutralRecord
{
    /**
     * @param array<string, mixed> $values Column => scalar|null|list|map
     * @param array<string, array<string, mixed>> $versionOverrides Version key => partial values
     * @param string $source File path relative to the fixtures root plus "#" and the record name, or "sync"
     */
    public function __construct(
        public readonly string $table,
        public readonly string $name,
        public readonly ?int $id,
        public readonly array $values,
        public readonly array $versionOverrides,
        public readonly string $source,
    ) {
    }
}
