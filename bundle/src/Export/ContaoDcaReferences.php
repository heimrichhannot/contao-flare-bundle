<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Export;

use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;

/**
 * {@see DcaReferences} from the loaded Contao data container arrays.
 */
final class ContaoDcaReferences implements DcaReferences
{
    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    public function parentTable(string $table): ?string
    {
        $ptable = $this->dca($table)['config']['ptable'] ?? null;

        return is_string($ptable) && '' !== $ptable ? $ptable : null;
    }

    public function columnTargets(string $table): array
    {
        $targets = [];

        foreach ($this->dca($table)['fields'] ?? [] as $column => $field) {
            $target = $field['relation']['table'] ?? null;

            if (!is_string($target) && is_string($field['foreignKey'] ?? null)) {
                $target = explode('.', $field['foreignKey'])[0];
            }

            if (is_string($target) && '' !== $target) {
                $targets[(string) $column] = $target;
            }
        }

        return $targets;
    }

    /**
     * @return array<string, mixed>
     */
    private function dca(string $table): array
    {
        $this->framework->initialize();
        Controller::loadDataContainer($table);

        return $GLOBALS['TL_DCA'][$table] ?? [];
    }
}
