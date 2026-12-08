<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\Recurrence\Expander;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Proves the import round-trips: for every event, re-expanding its stored
 * recurrence (rrule / rdates / single) must reproduce exactly the LiveWhale
 * occurrence rows it was imported from — and aggregate counts must match the
 * source database.
 */
class ValidateImport extends Command
{
    protected $signature = 'passcal:validate-import {--show-failures=5 : How many failing series to detail}';

    protected $description = 'Validate PassCal data against the LiveWhale source database';

    public function handle(Expander $expander): int
    {
        $failures = [];
        $checked = 0;

        // 1. Recurrence round-trip: stored recurrence → expansion === stored instances
        //    (instances were written verbatim from LiveWhale rows, so this proves
        //    the rule reproduces the source).
        Event::query()->with('instances')->chunkById(
            // The chunk size changes how the rows are read, not which.
            // @pest-mutate-ignore: DecrementInteger, IncrementInteger
            500,
            function ($events) use ($expander, &$failures, &$checked): void {
                foreach ($events as $event) {
                    $expanded = collect($expander->expand($event))
                        ->map(fn (CarbonImmutable $c): string => $c->format('Y-m-d H:i'))
                        ->sort()->values()->all();
                    $stored = $event->instances
                        ->map(fn ($i) => $i->starts_at->format('Y-m-d H:i'))
                        ->sort()->values()->all();

                    if ($expanded !== $stored) {
                        $failures[] = [
                            'event' => $event->id,
                            'title' => $event->title,
                            'recurrence' => $event->recurrence,
                            'expanded' => count($expanded),
                            'stored' => count($stored),
                            'diff_sample' => array_slice(array_merge(
                                array_diff($expanded, $stored),
                                array_diff($stored, $expanded),
                            ), 0, 4),
                        ];
                    }

                    $checked++;
                }
            },
        );

        $this->line("Round-trip: {$checked} events checked, ".count($failures).' mismatches');
        foreach (array_slice($failures, 0, (int) $this->option('show-failures')) as $f) {
            $this->warn("  #{$f['event']} [{$f['recurrence']}] \"{$f['title']}\" expanded={$f['expanded']} stored={$f['stored']} diff=".implode(', ', $f['diff_sample']));
        }

        // 2. Aggregate counts vs the LiveWhale source.
        $lw = fn (string $t) => DB::connection('livewhale')->table($t);
        $sourceRows = $lw('events')->whereIn('status', [1, 2])->count();
        $sourceSeries = $lw('events')->whereIn('status', [1, 2])->whereNotNull('eid')->distinct()->count('eid');
        $sourceSingles = $lw('events')->whereIn('status', [1, 2])->whereNull('eid')->count();
        $sourceCanceled = $lw('events')->whereIn('status', [1, 2])->where('is_canceled', 1)->count();

        $checks = [
            ['events (series+singles)', $sourceSeries + $sourceSingles, Event::count()],
            ['event_instances', $sourceRows, DB::table('event_instances')->count()],
            ['canceled instances', $sourceCanceled, DB::table('event_instances')->where('is_canceled', 1)->count()],
            ['groups', $lw('groups')->count(), DB::table('groups')->count()],
            ['users', $lw('users')->count(), DB::table('users')->whereNotNull('lw_id')->count()],
            ['widgets (ids preserved)', $lw('widgets')->count(), DB::table('widgets')->count()],
            ['tags', $lw('tags')->count(), DB::table('tags')->count()],
            ['event_types', $lw('events_categories')->count(), DB::table('event_types')->count()],
            ['images', $lw('images')->count(), DB::table('images')->count()],
            ['registration archive', $lw('events_registrations')->count(), DB::table('registration_archives')->count()],
        ];

        $allOk = count($failures) === 0;
        foreach ($checks as [$label, $expected, $actual]) {
            $ok = $expected === $actual;
            $allOk = $allOk && $ok;
            $this->line(sprintf('  %s %-28s source=%-6d passcal=%d', $ok ? '✓' : '✗', $label, $expected, $actual));
        }

        // 3. Widget id preservation spot check.
        $widgetIdsMatch = ! DB::table('widgets')->whereNotIn('id', $lw('widgets')->pluck('id'))->exists();
        $this->line(($widgetIdsMatch ? '  ✓' : '  ✗').' widget ids all match LiveWhale ids');
        $allOk = $allOk && $widgetIdsMatch;

        // 4. Recurrence quality stats.
        /** @var Collection<string, int> $stats */
        $stats = Event::query()
            ->selectRaw('recurrence, count(*) n')
            ->groupBy('recurrence')->pluck('n', 'recurrence');
        $this->line('  Recurrence breakdown: '.$stats->map(fn ($n, $k): string => "$k=$n")->implode(', '));

        if ($allOk) {
            $this->info('VALIDATION PASSED');

            return self::SUCCESS;
        }

        $this->error('VALIDATION FAILED');

        return self::FAILURE;
    }
}
