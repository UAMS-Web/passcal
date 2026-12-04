<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSync;
use Illuminate\Console\Command;

class SyncCalendars extends Command
{
    protected $signature = 'passcal:sync-calendars {--id=* : Only these linked calendar ids}';

    protected $description = 'Sync linked external calendars (ICS / Microsoft Graph) into PassCal';

    public function handle(CalendarSync $sync): int
    {
        $query = LinkedCalendar::where('is_active', true);
        if ($ids = $this->option('id')) {
            $query->whereIn('id', $ids);
        }

        $failures = 0;
        foreach ($query->get() as $calendar) {
            try {
                $stats = $sync->sync($calendar);
                $this->line(sprintf(
                    '%s [%s]: %d synced (%d published, %d in a11y queue), %d removed',
                    $calendar->title,
                    $calendar->provider,
                    $stats['synced'],
                    $stats['published'],
                    $stats['queued'],
                    $stats['removed'],
                ));
            } catch (\Throwable $e) {
                // Only compared with zero, and any count of failures differs from it.
                // @pest-mutate-ignore: PostIncrementToPostDecrement
                $failures++;
                $this->error("{$calendar->title}: {$e->getMessage()}");
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
