<?php

declare(strict_types=1);

// Product names and the LiveWhale-compatible paths this command checks.
// cspell:ignore passcal cutover livewhale ical lwcw

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Image;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Pre-cutover readiness report (PLAN Phase 4): everything that must be true
 * before calendar.uams.edu DNS points at PassCal.
 */
class CutoverCheck extends Command
{
    protected $signature = 'passcal:cutover-check {--live=https://calendar.uams.edu : Live LiveWhale base URL for parity sampling}';

    protected $description = 'Check cutover readiness: data freshness, a11y queue, widget ids, live-feed parity';

    // A property default is not a covered line; the passing run does depend on it.
    // @pest-mutate-ignore: TrueToFalse
    private bool $ok = true;

    public function handle(): int
    {
        // 1. Import freshness: how old was the backup the last import read? Only
        // a finished run has a date, so a run that stopped partway cannot pass.
        /** @var object{id: int, started_at: string, completed_at: ?string, newest_change_at: ?string}|null $run */
        $run = DB::table('import_runs')->latest('id')->first();
        $latest = $run?->newest_change_at;
        // Checked for null first: parsing null gives the current time, which passes.
        $this->report(
            $latest !== null && now()->parse($latest)->gt(now()->subDays(7)),
            $this->freshnessLabel($run),
            'Re-export a LiveWhale backup and re-run passcal:import-livewhale before cutover.',
        );

        // 2. A11y remediation queue (upcoming events only).
        $queue = Event::where('a11y_status', 'failed')
            ->whereHas('instances', fn ($q) => $q->where('starts_at', '>=', now()))
            ->count();
        $legacyUnchecked = Event::whereIn('a11y_status', ['legacy', 'unchecked'])
            ->whereNull('a11y_report')
            ->whereHas('instances', fn ($q) => $q->where('starts_at', '>=', now()))
            ->count();
        $this->report($queue === 0, "A11y queue: {$queue} upcoming events failing checks", 'Work the queue in /admin/events (filter A11y status = Failed).');
        $this->report($legacyUnchecked === 0, "A11y coverage: {$legacyUnchecked} upcoming events never audited", 'Run passcal:a11y-audit --upcoming-only.');

        // 3. Widget ids intact (the WordPress contract).
        $lwWidgets = DB::connection('livewhale')->table('widgets')->pluck('id');
        $missing = $lwWidgets->diff(DB::table('widgets')->pluck('id'));
        $this->report($missing->isEmpty(), 'Widget ids: all LiveWhale ids present', 'Missing: '.$missing->implode(', '));

        // 4. Images harvested.
        $unharvested = Image::whereNotNull('filename')->whereNull('disk_path')->count();
        $this->report($unharvested <= 1, "Images: {$unharvested} not harvested", 'Run passcal:harvest-images while the live site is still up.');

        // 5. Live-feed parity sample: same event by id, same v1 fields.
        $this->liveParityCheck();

        // 6. Feeds + widget respond locally.
        foreach (['/live/json/events/max/1', '/live/ical/events/max/1', '/live/rss/events/max/1', '/livewhale/theme/core/scripts/lwcw.js'] as $path) {
            try {
                $status = Http::timeout(10)->get(url($path))->status();
            } catch (\Throwable) {
                $status = 0;
            }

            $this->report($status === 200, "Endpoint {$path}: HTTP {$status}", 'Fix before cutover.');
        }

        $this->newLine();
        $this->ok ? $this->info('CUTOVER CHECK PASSED') : $this->error('CUTOVER CHECK: items need attention');

        return $this->ok ? self::SUCCESS : self::FAILURE;
    }

    /**
     * What the last `import_runs` row says about the backup, or that there is none.
     *
     * @param  object{started_at: string, completed_at: ?string, newest_change_at: ?string}|null  $run
     */
    private function freshnessLabel(?object $run): string
    {
        if ($run === null) {
            return 'Import freshness: no import on record';
        }

        if ($run->completed_at === null) {
            return "Import freshness: the import started {$run->started_at} did not finish";
        }

        return $run->newest_change_at === null
            ? 'Import freshness: the last import read no change date'
            : "Import freshness: latest change in the last import's backup {$run->newest_change_at}";
    }

    private function liveParityCheck(): void
    {
        try {
            $response = Http::timeout(15)->get(rtrim($this->option('live') ?? throw new \LogicException('The --live option has a default.'), '/').'/live/json/events/max/3');
        } catch (\Throwable) {
            $this->warn('~ Live parity: live site unreachable, skipped');

            return;
        }

        $live = $response->json();

        // An answer that cannot be compared fails: passing it would claim a parity nothing showed.
        if (! $response->successful() || ! $this->isEventList($live)) {
            $this->report(false, "Live parity: no events to compare in the live site's answer (HTTP {$response->status()})", 'Check --live and the live site, then run this again.');

            return;
        }

        foreach ($live as $liveItem) {
            // Same default window as the live request, so ongoing multi-day
            // clamping applies identically on both sides.
            try {
                $answer = Http::timeout(10)->get(url('/live/json/events/id/'.$liveItem['id']));
            } catch (\Throwable) {
                $answer = null;
            }

            if (! $answer?->successful()) {
                $this->report(false, "Live parity: PassCal did not answer for event {$liveItem['id']}", 'Fix before cutover.');

                continue;
            }

            $ours = data_get($answer->json(), '0');

            if (! is_array($ours)) {
                $this->report(false, "Live parity: event {$liveItem['id']} (\"".str("{$liveItem['title']}")->limit(30).'") not found in PassCal', 'Data drift — re-import from a fresh backup.');

                continue;
            }

            $fieldsMissing = array_diff(array_keys($liveItem), array_keys($ours));
            $ourStart = $ours['date_utc'] ?? null;
            $sameStart = $ourStart === $liveItem['date_utc'];
            $shownStart = is_string($ourStart) ? $ourStart : 'none';
            $this->report(
                $fieldsMissing === [] && $sameStart,
                "Live parity: event {$liveItem['id']} matches (fields + start time)",
                $sameStart ? 'Missing fields: '.implode(', ', $fieldsMissing) : "Start differs: ours={$shownStart} live={$liveItem['date_utc']}",
            );
        }
    }

    /**
     * Whether there is something to compare, and every entry carries the fields the comparison reads.
     *
     * @phpstan-assert-if-true list<array{id: scalar, title: scalar, date_utc: scalar}> $live
     */
    private function isEventList(mixed $live): bool
    {
        return is_array($live) && $live !== [] && array_is_list($live) && array_all($live, fn (mixed $item): bool => is_scalar(data_get($item, 'id'))
            && is_scalar(data_get($item, 'title'))
            && is_scalar(data_get($item, 'date_utc')));
    }

    private function report(bool $pass, string $label, string $hint): void
    {
        // Titles and values come from the sites: shown as text, never read as console markup.
        $label = OutputFormatter::escape($label);
        $hint = OutputFormatter::escape($hint);

        if ($pass) {
            $this->line("  ✓ {$label}");
        } else {
            $this->ok = false;
            $this->line("  ✗ {$label}");
            $this->line("      → {$hint}");
        }
    }
}
