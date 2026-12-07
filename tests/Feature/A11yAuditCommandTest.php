<?php

declare(strict_types=1);

// cspell:ignore passcal

use App\Models\Event;

/**
 * The passcal:a11y-audit command: App\Console\Commands\A11yAudit.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The chunk size: any size reads the same events.
 */
/** @return array<mixed> */
function auditStatuses(): array
{
    return Event::orderBy('id')->pluck('a11y_status')->all();
}

it('stores a report per event and counts failures by check, most frequent first', function (): void {
    consoleEvent(['a11y_status' => 'unchecked', 'description' => '<h2>x</h2><a href="https://uams.edu"></a>']);
    consoleEvent(['a11y_status' => 'unchecked', 'description' => '<a href="https://uams.edu"></a>']);
    consoleEvent(['a11y_status' => 'unchecked', 'description' => '<p>Fine</p>']);
    consoleEvent(['a11y_status' => 'legacy', 'description' => '<p>Fine</p>']);

    expect(runCommand('passcal:a11y-audit'))->toBe([0, [
        'Audited 4 events: 2 with failures',
        '  empty_link         2',
        '  heading_level      1',
    ]]);

    expect(auditStatuses())->toBe(['failed', 'failed', 'passed', 'legacy'])
        ->and(Event::orderBy('id')->get()->map(fn (Event $e): bool => present($e->a11y_report)['passed'])->all())
        ->toBe([false, false, true, true]);
});

it('leaves a legacy event legacy when it fails', function (): void {
    $event = consoleEvent(['a11y_status' => 'legacy', 'description' => '<h2>x</h2>']);

    runCommand('passcal:a11y-audit');

    expect(stored($event)->a11y_status)->toBe('legacy')
        ->and(present(stored($event)->a11y_report)['passed'])->toBeFalse();
});

it('audits only events with an instance from now on when asked', function (): void {
    $this->travelTo('2027-03-01 12:00:00');
    $past = consoleEvent(['a11y_status' => 'unchecked']);
    $past->instances()->create(['starts_at' => '2027-03-01 11:59:59']);
    $now = consoleEvent(['a11y_status' => 'unchecked']);
    $now->instances()->create(['starts_at' => '2027-03-01 12:00:00']);

    expect(runCommand('passcal:a11y-audit', ['--upcoming-only' => true]))
        ->toBe([0, ['Audited 1 events: 0 with failures']])
        ->and(auditStatuses())->toBe(['unchecked', 'passed']);
});

it('does not move the change date the feeds publish', function (): void {
    $this->travelTo('2027-03-01 12:00:00');
    $event = consoleEvent(['a11y_status' => 'unchecked']);
    $this->travelTo('2027-03-02 12:00:00');

    runCommand('passcal:a11y-audit');

    expect(present(stored($event)->updated_at)->toDateTimeString())->toBe('2027-03-01 12:00:00');
});
