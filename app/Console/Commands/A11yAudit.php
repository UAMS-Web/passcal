<?php

declare(strict_types=1);

// cspell:ignore passcal cutover

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\Accessibility\ContentChecker;
use Illuminate\Console\Command;

/**
 * Audits imported (legacy) events against the Layer-2 content checks without
 * blocking them — produces the remediation work-queue from PLAN §5.4.
 */
class A11yAudit extends Command
{
    protected $signature = 'passcal:a11y-audit {--upcoming-only : Only audit events with future instances}';

    protected $description = 'Audit event content against WCAG 2.2 AA checks and store reports';

    public function handle(ContentChecker $checker): int
    {
        $query = Event::query()->with('images');
        if ($this->option('upcoming-only')) {
            $query->whereHas('instances', fn ($q) => $q->where('starts_at', '>=', now()));
        }

        $byCheck = [];
        $failing = 0;
        $total = 0;

        $query->chunkById(
            // The chunk size changes how the rows are read, not which.
            // @pest-mutate-ignore: DecrementInteger, IncrementInteger
            500,
            function ($events) use ($checker, &$byCheck, &$failing, &$total): void {
                foreach ($events as $event) {
                    $result = $checker->check($event);
                    // An audit is not a content change: `updated_at` feeds the
                    // cutover freshness check and the feeds' `last_modified`.
                    $event->timestamps = false;
                    $event->forceFill([
                        'a11y_report' => $result->toReport(),
                        // legacy events keep their bypass status; only the report updates
                        'a11y_status' => $event->a11y_status === 'legacy'
                            ? 'legacy'
                            : ($result->passed() ? 'passed' : 'failed'),
                    ])->saveQuietly();

                    if (! $result->passed()) {
                        $failing++;
                        foreach ($result->failures as $f) {
                            $byCheck[$f['check']] = ($byCheck[$f['check']] ?? 0) + 1;
                        }
                    }

                    $total++;
                }
            },
        );

        $this->info("Audited {$total} events: {$failing} with failures");
        arsort($byCheck);
        foreach ($byCheck as $check => $count) {
            $this->line(sprintf('  %-18s %d', $check, $count));
        }

        return self::SUCCESS;
    }
}
