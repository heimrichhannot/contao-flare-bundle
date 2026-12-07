<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Contao\Callback\FlareFilter;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use HeimrichHannot\FlareBundle\Contao\DataContainer\FilterContainer;
use HeimrichHannot\FlareBundle\Contao\DataContainer\FilterListTableResolver;
use HeimrichHannot\FlareBundle\Filter\Element\TimeWindowFilterElement;
use HeimrichHannot\FlareBundle\Util\DcaHelper;
use HeimrichHannot\FlareBundle\Util\Env;
use HeimrichHannot\FlareBundle\Util\SqlColumnKind;

/**
 * The column pickers of the time-window filter ({@see TimeWindowFilterElement}): their options, and their one-time
 * prefill when a row becomes a time-window filter, written together with the type change.
 *
 * @internal For internal use only. Do not call this class or its methods directly.
 */
final class TimeWindowCallbacks
{
    /** The event column each picker is prefilled with, by picker. */
    private const EVENT_COLUMNS = [
        'elm_periodStartField' => 'startTime',
        'elm_periodStopField' => 'endTime',
        'elm_recurringField' => 'recurring',
        'elm_recurrencesField' => 'recurrences',
        'elm_repeatEndField' => 'repeatEnd',
    ];

    private readonly bool $contao4;

    /**
     * @param bool|null $contao4 Whether Contao 4 runs; null asks {@see Env::isContao4()}. Every later major has
     *   `onbeforesubmit`, so only Contao 4 takes the direct write.
     */
    public function __construct(
        private readonly Connection              $connection,
        private readonly FilterListTableResolver $tables,
        ?bool                                    $contao4 = null,
    ) {
        $this->contao4 = $contao4 ?? Env::isContao4();
    }

    /**
     * The columns of the edited filter's list table a picker offers: every physical column but the SQL date columns
     * the filter rejects. The record comes from `$dc->id`, so *edit all* gets each record's own table.
     *
     * @return array<string, string> Labels (`table.field`) by physical column name, sorted by label; empty without
     *   a table.
     */
    #[AsCallback(FilterContainer::TABLE_NAME, 'fields.elm_periodStartField.options')]
    #[AsCallback(FilterContainer::TABLE_NAME, 'fields.elm_periodStopField.options')]
    #[AsCallback(FilterContainer::TABLE_NAME, 'fields.elm_recurringField.options')]
    #[AsCallback(FilterContainer::TABLE_NAME, 'fields.elm_recurrencesField.options')]
    #[AsCallback(FilterContainer::TABLE_NAME, 'fields.elm_repeatEndField.options')]
    public function getColumnOptions(DataContainer $dc): array
    {
        $table = $this->tables->resolve((int) $dc->id);
        $options = [];

        foreach (DcaHelper::getColumns($table) as $column)
        {
            if ($column->kind === SqlColumnKind::Date) {
                continue;
            }

            $options[$column->name] = "{$table}.{$column->field}";
        }

        \asort($options);

        return $options;
    }

    /**
     * Contao 5 and later: adds the prefill to the values a backend save is about to write when they make the row a
     * time-window filter. A value the request submitted wins over its prefill.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     *
     * @throws DbalException
     */
    #[AsCallback(FilterContainer::TABLE_NAME, 'config.onbeforesubmit')]
    public function onBeforeSubmit(array $values, DataContainer $dc): array
    {
        $id = (int) $dc->id;

        if (!$this->needsPrefill($values['type'] ?? null, $id)) {
            return $values;
        }

        return $values + $this->prefill($id);
    }

    /**
     * Contao 4.13, which writes each field right after its save callbacks and has no `onbeforesubmit`: writes the
     * prefill when the type becomes the time-window type — the type itself is written right after. Registered with
     * a low priority (-1000), so it runs after the DCA file's and other default-priority save callbacks.
     *
     * @throws DbalException
     */
    #[AsCallback(FilterContainer::TABLE_NAME, 'fields.type.save', priority: -1000)]
    public function onSaveType(mixed $value, DataContainer $dc): mixed
    {
        $id = (int) $dc->id;

        if (!$this->contao4 || !$this->needsPrefill($value, $id)) {
            return $value;
        }

        $this->connection->update(FilterContainer::TABLE_NAME, $this->prefill($id), ['id' => $id]);

        return $value;
    }

    /**
     * Whether the row becomes a time-window filter: the new type is the time-window type and the stored one is not.
     *
     * @throws DbalException
     */
    private function needsPrefill(mixed $type, int $id): bool
    {
        if ($type !== TimeWindowFilterElement::TYPE) {
            return false;
        }

        $stored = $this->connection->fetchOne('SELECT type FROM tl_flare_filter WHERE id = ?', [$id]);

        return $stored !== TimeWindowFilterElement::TYPE;
    }

    /**
     * Each picker gets its event column when the list's table has it as a column the filter accepts (not a date
     * column), else stays empty; *Consider recurrence* is on when all three recurrence pickers are set; *Overlap*
     * is off.
     *
     * @return array<string, string|int> The seven columns to write, by column name.
     *
     * @throws DbalException
     */
    private function prefill(int $id): array
    {
        $table = $this->tables->resolve($id);
        $prefill = [];

        foreach (self::EVENT_COLUMNS as $picker => $name)
        {
            $column = DcaHelper::getColumn($table, $name);
            $missing = $column === null;
            $rejected = !$missing && $column->kind === SqlColumnKind::Date;

            if ($missing || $rejected) {
                $prefill[$picker] = '';
                continue;
            }

            $prefill[$picker] = $column->name;
        }

        $recurrence = $prefill['elm_recurringField'] !== ''
            && $prefill['elm_recurrencesField'] !== ''
            && $prefill['elm_repeatEndField'] !== '';

        $prefill['elm_useRecurrence'] = $recurrence ? 1 : 0;
        $prefill['elm_overlap'] = 0;

        return $prefill;
    }
}
