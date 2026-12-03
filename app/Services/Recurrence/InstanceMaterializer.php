<?php

declare(strict_types=1);

namespace App\Services\Recurrence;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;

/**
 * Regenerates an event's materialized instances from its recurrence after
 * authoring changes. Existing per-occurrence state (canceled flags, imported
 * LiveWhale ids, source end times) is preserved by matching on start time.
 */
class InstanceMaterializer
{
    public function __construct(private readonly Expander $expander) {}

    public function materialize(Event $event): void
    {
        $starts = $this->expander->expand($event);

        // Wall-clock duration from the series anchor, applied per occurrence.
        $duration = null;
        if ($event->ends_at) {
            $duration = CarbonImmutable::parse($event->starts_at, 'UTC')
                ->diffAsCarbonInterval(CarbonImmutable::parse($event->ends_at, 'UTC'));
        }

        $existing = $event->instances()->get()->keyBy(fn ($i) => $i->starts_at->format('Y-m-d H:i'));
        $keep = [];

        foreach ($starts as $start) {
            $key = $start->format('Y-m-d H:i');
            if ($found = $existing->get($key)) {
                $keep[] = $found->id; // preserves lw_id, is_canceled, source ends_at
            } else {
                $rdateEnd = null;
                if ($event->recurrence === 'rdate') {
                    $rdateEnd = collect($event->rdates)->first(
                        fn ($d): bool => CarbonImmutable::parse($d['start'], $event->timezone)->utc()->format('Y-m-d H:i') === $key,
                    )['end'] ?? null;
                    $rdateEnd = $rdateEnd ? CarbonImmutable::parse($rdateEnd, $event->timezone)->utc() : null;
                }

                $keep[] = $event->instances()->create([
                    'starts_at' => $start,
                    'ends_at' => $rdateEnd ?? ($duration instanceof CarbonInterval ? $start->add($duration) : null),
                ])->id;
            }
        }

        $event->instances()->whereNotIn('id', $keep)->delete();
    }
}
