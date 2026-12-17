<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation;

/**
 * One record in the target schema, ready for a DBAL insert.
 */
final readonly class TranslatedRow
{
    /**
     * @param array<string, mixed> $values Target column => value
     * @param array<string, string> $types Target column => DBAL type name
     * @param list<string> $warnings Lossy translations of this record, each naming its source
     */
    public function __construct(
        public array $values,
        public array $types,
        public array $warnings,
    ) {
    }
}
