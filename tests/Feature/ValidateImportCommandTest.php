<?php

declare(strict_types=1);

use App\Models\Event;
use Illuminate\Support\Facades\DB;

/**
 * The passcal:validate-import command: App\Console\Commands\ValidateImport,
 * with the LiveWhale source database replaced by an in-memory one.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The chunk size: any size reads the same events.
 */
beforeEach(function (): void {
    fakeLiveWhale();
});

/**
 * An event whose stored instances are the given UTC times.
 *
 * @param  list<string>  $times
 * @param  array<string, mixed>  $attributes
 */
function importedEvent(array $times, array $attributes = []): Event
{
    $event = consoleEvent($attributes);
    foreach ($times as $time) {
        $event->instances()->create(['starts_at' => $time]);
    }

    return $event;
}

/**
 * A two-date series and three single events, with the source rows that match
 * them. Statuses 1 and 2 are imported; 0 and 3 are not.
 */
function matchingImport(): void
{
    importedEvent(['2027-03-08 18:00:00', '2027-03-01 18:00:00'], [
        'recurrence' => 'rdate',
        'rdates' => [['start' => '2027-03-01 18:00:00'], ['start' => '2027-03-08 18:00:00']],
    ]);
    foreach (range(1, 3) as $_) {
        importedEvent(['2027-03-01 18:00:00']);
    }
    // MySQL does not restart its ids after a rolled-back test, so the first and third instances are looked up.
    $instanceIds = DB::table('event_instances')->orderBy('id')->pluck('id');
    DB::table('event_instances')->whereIn('id', [$instanceIds[0], $instanceIds[2]])->update(['is_canceled' => true]);

    DB::connection('livewhale')->table('events')->insert([
        ['status' => 1, 'eid' => 'first', 'is_canceled' => 1],
        ['status' => 1, 'eid' => 'first', 'is_canceled' => 0],
        ['status' => 2, 'eid' => 'second', 'is_canceled' => 1],
        ['status' => 1, 'eid' => null, 'is_canceled' => 0],
        ['status' => 2, 'eid' => null, 'is_canceled' => 0],
    ]);

    // Enough of each skipped status that counting it for an imported one shows.
    foreach ([0, 3] as $status) {
        foreach (range(1, 3) as $n) {
            DB::connection('livewhale')->table('events')->insert([
                ['status' => $status, 'eid' => "skipped-{$status}-{$n}", 'is_canceled' => 1],
                ['status' => $status, 'eid' => null, 'is_canceled' => 1],
            ]);
        }
    }
    DB::connection('livewhale')->table('groups')->insert(['id' => 1]);
}

function countLine(string $mark, string $label, int $source, int $ours): string
{
    return sprintf('  %s %-28s source=%-6d passcal=%d', $mark, $label, $source, $ours);
}

it('passes when the recurrence expands to the stored rows and every count matches', function (): void {
    matchingImport();
    $yes = "\u{2713}";

    [$status, $lines] = runCommand('passcal:validate-import');
    // The breakdown lists the recurrences in the order the database groups them, which MySQL leaves unspecified.
    $lines = array_map(fn (string $line): string => str_starts_with($line, '  Recurrence breakdown: ') ? '  Recurrence breakdown: '.implode(', ', collect(explode(', ', substr($line, 24)))->sort()->all()) : $line, $lines);

    expect([$status, $lines])->toBe([0, [
        'Round-trip: 4 events checked, 0 mismatches',
        countLine($yes, 'events (series+singles)', 4, 4),
        countLine($yes, 'event_instances', 5, 5),
        countLine($yes, 'canceled instances', 2, 2),
        countLine($yes, 'groups', 1, 1),
        countLine($yes, 'users', 0, 0),
        countLine($yes, 'widgets (ids preserved)', 0, 0),
        countLine($yes, 'tags', 0, 0),
        countLine($yes, 'event_types', 0, 0),
        countLine($yes, 'images', 0, 0),
        countLine($yes, 'registration archive', 0, 0),
        "  {$yes} widget ids all match LiveWhale ids",
        '  Recurrence breakdown: none=3, rdate=1',
        'VALIDATION PASSED',
    ]]);
});

it('fails on a count that differs from the source', function (): void {
    matchingImport();
    DB::connection('livewhale')->table('tags')->insert(['id' => 1]);

    [$status, $lines] = runCommand('passcal:validate-import');

    expect($status)->toBe(1)
        ->and($lines)->toContain(countLine("\u{2717}", 'tags', 1, 0), 'VALIDATION FAILED')
        ->not->toContain('VALIDATION PASSED');
});

it('counts only imported users', function (): void {
    matchingImport();
    DB::table('users')->insert([
        ['name' => 'A', 'email' => 'a@uams.edu', 'password' => 'x', 'lw_id' => 1],
        ['name' => 'B', 'email' => 'b@uams.edu', 'password' => 'x', 'lw_id' => null],
    ]);
    DB::connection('livewhale')->table('users')->insert(['id' => 1]);

    expect(runCommand('passcal:validate-import')[1])->toContain(countLine("\u{2713}", 'users', 1, 1), 'VALIDATION PASSED');
});

it('fails on a widget id the source does not have, though the counts match', function (): void {
    matchingImport();
    DB::connection('livewhale')->table('widgets')->insert(['id' => 5]);
    DB::table('widgets')->insert(['id' => 6, 'title' => 'W']);

    [$status, $lines] = runCommand('passcal:validate-import');

    expect($status)->toBe(1)
        ->and($lines)->toContain(
            countLine("\u{2713}", 'widgets (ids preserved)', 1, 1),
            "  \u{2717} widget ids all match LiveWhale ids",
            'VALIDATION FAILED',
        );
});

it('details a series that does not round-trip, with four differing times at most', function (): void {
    $event = importedEvent([
        '2027-04-05 10:00:00', '2027-04-01 10:00:00', '2027-04-04 10:00:00',
        '2027-04-02 10:00:00', '2027-04-03 10:00:00',
    ], ['title' => 'Drifted']);
    DB::connection('livewhale')->table('events')->insert(array_fill(0, 5, ['status' => 1, 'eid' => 'x', 'is_canceled' => 0]));
    DB::connection('livewhale')->table('groups')->insert(['id' => 1]);

    [$status, $lines] = runCommand('passcal:validate-import');

    expect($status)->toBe(1)
        ->and(array_slice($lines, 0, 2))->toBe([
            'Round-trip: 1 events checked, 1 mismatches',
            "  #{$event->id} [none] \"Drifted\" expanded=1 stored=5 diff=2027-03-01 18:00, 2027-04-01 10:00, 2027-04-02 10:00, 2027-04-03 10:00",
        ])
        ->and($lines)->toContain(countLine("\u{2713}", 'event_instances', 5, 5), 'VALIDATION FAILED');
});

it('samples only the times that one side lacks', function (): void {
    $event = importedEvent(['2027-03-01 18:00:00', '2027-04-01 10:00:00']);

    expect(runCommand('passcal:validate-import')[1][1])
        ->toBe("  #{$event->id} [none] \"Talk\" expanded=1 stored=2 diff=2027-04-01 10:00");
});

it('samples nothing stored that the rule also gives', function (): void {
    $event = importedEvent(['2027-03-01 18:00:00'], [
        'recurrence' => 'rdate',
        'rdates' => [['start' => '2027-03-01 18:00:00'], ['start' => '2027-03-08 18:00:00']],
    ]);

    expect(runCommand('passcal:validate-import')[1][1])
        ->toBe("  #{$event->id} [rdate] \"Talk\" expanded=2 stored=1 diff=2027-03-08 18:00");
});

it('details five mismatches unless told otherwise', function (array $options, int $detailed): void {
    foreach (range(1, 6) as $n) {
        importedEvent(["2027-04-0{$n} 10:00:00"]);
    }

    $lines = runCommand('passcal:validate-import', $options)[1];

    expect($lines[0])->toBe('Round-trip: 6 events checked, 6 mismatches')
        ->and(preg_grep('/^  #\d/', $lines))->toHaveCount($detailed);
})->with([
    'by default' => [[], 5],
    'one' => [['--show-failures' => '1'], 1],
]);
