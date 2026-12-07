<?php

declare(strict_types=1);

namespace App\Services\Sync;

use App\Models\Event;
use App\Models\LinkedCalendar;
use App\Services\Accessibility\ContentChecker;
use App\Services\Sync\Providers\GraphProvider;
use App\Services\Sync\Providers\IcsProvider;
use Carbon\CarbonImmutable;

/**
 * Syncs a LinkedCalendar into PassCal events.
 *
 * The a11y hard block (D4) applies to machine-created content too: synced
 * events that pass the content checks publish; failures land as `pending`
 * with their report attached — the per-group remediation queue from PLAN §6.
 */
class CalendarSync
{
    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
        private readonly ContentChecker $checker,
    ) {}

    /** @return array{synced: int, published: int, queued: int, removed: int} */
    public function sync(LinkedCalendar $calendar): array
    {
        $from = CarbonImmutable::now()->subMonths(1);
        $until = CarbonImmutable::now()->addMonths(13);

        $external = $this->provider($calendar)->fetch($calendar, $from, $until);

        $seenUids = [];
        $published = 0;
        $queued = 0;

        foreach ($external as $ext) {
            if ($ext->occurrences === []) {
                continue;
            }

            $seenUids[] = $ext->uid;

            $first = collect($ext->occurrences)->sortBy('start')->firstOrFail();
            $description = $this->sanitizer->sanitize($ext->descriptionHtml);

            $event = Event::updateOrCreate(
                ['linked_calendar_id' => $calendar->id, 'external_uid' => $ext->uid],
                [
                    'group_id' => $calendar->group_id,
                    'title' => $ext->title,
                    'description' => $description,
                    'url' => $ext->url,
                    'visibility' => $calendar->defaults['visibility'] ?? 'public',
                    'starts_at' => $first['start'],
                    'ends_at' => $first['end'],
                    'timezone' => $ext->timezone,
                    'is_all_day' => $ext->allDay,
                    'recurrence' => count($ext->occurrences) > 1 ? 'rdate' : 'none',
                    'rdates' => count($ext->occurrences) > 1
                        ? collect($ext->occurrences)->map(fn ($o): array => [
                            'start' => $o['start']->setTimezone($ext->timezone)->format('Y-m-d H:i:s'),
                            'end' => $o['end']?->setTimezone($ext->timezone)->format('Y-m-d H:i:s'),
                        ])->values()->all()
                        : null,
                    'location_text' => $ext->location,
                    'is_online' => filled($ext->onlineUrl),
                    'online_url' => $ext->onlineUrl,
                ],
            );

            $event->instances()->delete();
            $event->instances()->createMany(array_map(fn (array $o): array => [
                'starts_at' => $o['start'],
                'ends_at' => $o['end'],
                'is_canceled' => $o['canceled'],
            ], $ext->occurrences));

            // The gate. Synced content gets no bypass.
            $result = $this->checker->check($event->load('images'));
            $event->forceFill([
                'a11y_status' => $result->passed() ? 'passed' : 'failed',
                'a11y_report' => $result->toReport(),
                'status' => $result->passed() ? 'published' : 'pending',
            ])->save();

            $result->passed() ? $published++ : $queued++;
        }

        // Events that vanished from the source feed: hide (don't delete — history).
        $removed = Event::where('linked_calendar_id', $calendar->id)
            ->whereNotIn('external_uid', $seenUids)
            ->where('status', '!=', 'hidden')
            ->update(['status' => 'hidden']);

        $calendar->update(['last_refreshed_at' => now()]);

        return ['synced' => count($seenUids), 'published' => $published, 'queued' => $queued, 'removed' => $removed];
    }

    private function provider(LinkedCalendar $calendar): CalendarSyncProvider
    {
        return match ($calendar->provider) {
            'microsoft_graph' => app(GraphProvider::class),
            default => app(IcsProvider::class),
        };
    }
}
