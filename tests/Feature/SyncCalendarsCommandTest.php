<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSync;

/**
 * The passcal:sync-calendars command: App\Console\Commands\SyncCalendars, with
 * the sync service replaced.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - Counting failures down: it is only compared with zero.
 */
function commandCalendar(string $title, bool $active = true): LinkedCalendar
{
    $group = Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);

    return LinkedCalendar::create(['group_id' => $group->id, 'title' => $title, 'provider' => 'ics', 'is_active' => $active]);
}

function fakeSync(): void
{
    $sync = Mockery::mock(CalendarSync::class);
    $sync->shouldReceive('sync')->andReturnUsing(function (LinkedCalendar $calendar): array {
        if ($calendar->title === 'Broken') {
            throw new RuntimeException('feed gone');
        }

        return ['synced' => 4, 'published' => 3, 'queued' => 2, 'removed' => 1];
    });
    app()->instance(CalendarSync::class, $sync);
}

it('reports each active calendar and succeeds', function (): void {
    commandCalendar('One');
    commandCalendar('Off', active: false);
    commandCalendar('Two');
    fakeSync();

    expect(runCommand('passcal:sync-calendars'))->toBe([0, [
        'One [ics]: 4 synced (3 published, 2 in a11y queue), 1 removed',
        'Two [ics]: 4 synced (3 published, 2 in a11y queue), 1 removed',
    ]]);
});

it('carries on past a failing calendar and then fails', function (): void {
    commandCalendar('Broken');
    commandCalendar('Two');
    fakeSync();

    expect(runCommand('passcal:sync-calendars'))->toBe([1, [
        'Broken: feed gone',
        'Two [ics]: 4 synced (3 published, 2 in a11y queue), 1 removed',
    ]]);
});

it('limits the run to the ids given', function (): void {
    commandCalendar('One');
    $two = commandCalendar('Two');
    fakeSync();

    expect(runCommand('passcal:sync-calendars', ['--id' => [$two->id]])[1])
        ->toBe(['Two [ics]: 4 synced (3 published, 2 in a11y queue), 1 removed']);
});
