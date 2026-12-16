<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Integration\ContaoCalendar;

use HeimrichHannot\FlareBundle\Util\DateTimeHelper;

/** Intersect the calendar bounds applied by a single event query. */
final class EventOccurrenceWindow
{
    private int $earliestStart = 0;
    private int $earliestEnd = 0;
    private int $latestStart;

    public function __construct()
    {
        $this->latestStart = DateTimeHelper::maxTimestamp();
    }

    public function restrict(int $from, int $to, bool $extended): void
    {
        $this->latestStart = \min($this->latestStart, $to);
        $this->earliestEnd = \max($this->earliestEnd, $from);

        if (!$extended) {
            $this->earliestStart = \max($this->earliestStart, $from);
        }
    }

    public function latestStart(): int
    {
        return $this->latestStart;
    }

    public function includes(int $start, int $end): bool
    {
        return $start >= $this->earliestStart && $start <= $this->latestStart && $end >= $this->earliestEnd;
    }
}
