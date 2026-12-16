<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Integration\ContaoCalendar;

use Contao\StringUtil;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\FilterElement\CalendarCurrentElement;
use HeimrichHannot\FlareBundle\Query\ListQueryConfig;
use HeimrichHannot\FlareBundle\Util\DateTimeHelper;

trait GroupsEntriesTrait
{
    /** @throws FlareException */
    private function groupListEntries(array $entries, ListQueryConfig $config): array
    {
        if (!$config->list->noSpan) {
            return $this->groupEntriesByDate($entries);
        }

        // SQL matches the entire series. Check each start and end against the same calendar bounds.
        $earliestStart = 0;
        $earliestEnd = 0;
        $latestStart = DateTimeHelper::maxTimestamp();
        foreach ($config->list->getFilters()->all() as $key => $filter) {
            if ($filter->getType() !== CalendarCurrentElement::TYPE) {
                continue;
            }

            [$from, $to] = CalendarCurrentElement::resolveRange($filter, $config->filterValues[$key] ?? null);
            $latestStart = \min($latestStart, $to);
            $earliestEnd = \max($earliestEnd, $from);
            if (!$filter->hasExtendedEvents) {
                $earliestStart = \max($earliestStart, $from);
            }
        }

        $byDate = [];
        foreach ($entries as $entry) {
            $start = DateTimeHelper::timestampToDateTime($entry['startTime'] ?? null);
            $end = DateTimeHelper::timestampToDateTime($entry['endTime'] ?? $entry['startTime'] ?? null);
            if (!$start || !$end) {
                continue;
            }

            // The query already matched the only occurrence of a non-recurring event.
            if (empty($entry['recurring'])) {
                $byDate[$start->format('Y-m-d')][] = $entry;
                continue;
            }

            $interval = $this->getRepeatInterval($entry);
            $repeats = (int) ($entry['recurrences'] ?? 0);
            $repeatEnd = (int) ($entry['repeatEnd'] ?? 0);
            $last = \min($latestStart, \max($start->getTimestamp(), $repeatEnd));

            for ($i = 0; $start->getTimestamp() <= $last; ++$i) {
                if ($start->getTimestamp() >= $earliestStart && $end->getTimestamp() >= $earliestEnd) {
                    $byDate[$start->format('Y-m-d')][] = $entry;
                }

                // Contao's repeatEnd is the end of the last occurrence, not its start.
                if (!$interval || ($repeats > 0 && $i >= $repeats)) {
                    break;
                }

                $start->add($interval);
                $end->add($interval);
            }
        }

        return $this->sortEventGroups($byDate);
    }

    /**
     * @throws FlareException
     */
    public function groupEntriesByDate(array $entries): array
    {
        /** @var array<string, array> $byDate All entries mapped to each day on which they occur */
        $byDate = [];

        foreach ($entries as $entry)
        {
            $startTime = $entry['startTime'] ?? null;
            $endTime = $entry['endTime'] ?? $startTime;

            $startDate = DateTimeHelper::timestampToDateTime($startTime)?->setTime(0, 0, 0);
            $endDate = DateTimeHelper::timestampToDateTime($endTime)?->setTime(0, 0, 0);

            if (!$startDate || !$endDate) {
                continue;
            }

            // Each entry can fall onto multiple dates, either when it spans multiple dates or is a recurring event.
            // First, handle the initial occurrence of each event:
            $this->fillInitialEvents($byDate, $entry, $startDate, $endDate);
            // Second, handle recurring events:
            $this->fillRecurringEvents($byDate, $entry, $startDate, $endDate);
        }

        return $this->sortEventGroups($byDate);
    }

    private function sortEventGroups(array $byDate): array
    {
        // Sort the entries of each date by start time
        foreach ($byDate as $date => $group)
        {
            \usort($group, static function (array $a, array $b): int {
                if (0 === $comp = $a['startTime'] <=> $b['startTime']) {
                    return $a['endTime'] <=> $b['endTime'];
                }

                return $comp;
            });

            $byDate[$date] = $group;
        }

        // Sort the dates so that the earliest date is first
        \uksort($byDate, static fn (string $a, string $b): int => $a <=> $b);

        return $byDate;
    }

    /**
     * @throws FlareException
     */
    protected function fillInitialEvents(array &$out, array $entry, \DateTime $startDate, \DateTime $endDate): void
    {
        try
        {
            $interval = new \DateInterval('P1D');
            $period = new \DatePeriod($startDate, $interval, $endDate->modify('+1 day'));
            foreach ($period as $date) {
                $out[$date->format('Y-m-d')][] = $entry;
            }
        }
        catch (\Exception $e)
        {
            throw new FlareException($e->getMessage(), $e->getCode(), $e, method: __METHOD__);
        }
    }

    private function getRepeatInterval(array $entry): ?\DateInterval
    {
        $repeat = StringUtil::deserialize($entry['repeatEach'] ?? null, true);

        if (!$repeat || !isset($repeat['unit'], $repeat['value']) || (int) $repeat['value'] < 1) {
            return null;
        }

        $value = (int) $repeat['value'];
        $unit = \strtolower($repeat['unit']);

        $repeatInterval = new \DateInterval('P0Y0M0DT0H0M0S');

        $prop = match ($unit) {
            'year', 'years' => 'y',
            'month', 'months' => 'm',
            'day', 'days' => 'd',
            'hour', 'hours' => 'h',
            'minute', 'minutes' => 'i',
            'second', 'seconds' => 's',
            default => null,
        };

        if (\in_array($unit, ['week', 'weeks'], true)) {
            $repeatInterval->d = $value * 7;

            return $repeatInterval;
        }

        if (!$prop) {
            return null;
        }

        $repeatInterval->{$prop} = $value;

        return $repeatInterval;
    }

    /**
     * @throws FlareException
     */
    protected function fillRecurringEvents(array &$out, array $entry, \DateTime $startDate, \DateTime $endDate): void
    {
        if (!$repeatInterval = $this->getRepeatInterval($entry)) {
            return;
        }

        try
        {
            $repeatDate = clone $startDate;
            $repeatDate->add($repeatInterval);

            $repeatEnd = (DateTimeHelper::timestampToDateTime($entry['repeatEnd'] ?? null)
                ?->setTimezone(DateTimeHelper::getTimeZone())
                ->setTime(0, 0, 0)
            ) ?: clone $endDate;

            while ($repeatDate <= $repeatEnd)
            {
                $out[$repeatDate->format('Y-m-d')][] = $entry;

                $repeatDate->add($repeatInterval);
            }
        }
        catch (\Exception $e)
        {
            throw new FlareException($e->getMessage(), $e->getCode(), $e, method: __METHOD__);
        }
    }
}