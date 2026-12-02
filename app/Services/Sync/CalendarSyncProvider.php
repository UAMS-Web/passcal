<?php

declare(strict_types=1);

namespace App\Services\Sync;

use App\Models\LinkedCalendar;
use Carbon\CarbonImmutable;

interface CalendarSyncProvider
{
    /**
     * Fetch external events with occurrences expanded over the window.
     *
     * @return list<ExternalEvent>
     */
    public function fetch(LinkedCalendar $calendar, CarbonImmutable $from, CarbonImmutable $until): array;
}
