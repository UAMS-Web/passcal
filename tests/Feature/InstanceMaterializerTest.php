<?php

/**
 * Regenerating the instances of an event: App\Services\Recurrence\InstanceMaterializer.
 */

declare(strict_types=1);

// cspell:ignore rdate rdates Materializer rrule

use App\Models\Event;
use App\Models\Group;
use App\Services\Recurrence\InstanceMaterializer;

/** @param array<string, mixed> $attributes */
function seriesEvent(array $attributes = []): Event
{
    $group = Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);

    return Event::create(array_merge([
        'group_id' => $group->id, 'title' => 'Series', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-12 18:00:00', 'ends_at' => '2027-03-12 20:30:00', 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ], $attributes));
}

/** @return array<int, array{string, ?string}> */
function instanceTimes(Event $event): array
{
    return $event->instances()->orderBy('starts_at')->get()
        ->map(fn ($i): array => [$i->starts_at->format('Y-m-d H:i'), $i->ends_at?->format('Y-m-d H:i')])->all();
}

function materialize(Event $event): void
{
    app(InstanceMaterializer::class)->materialize(stored($event));
}

it('makes the one instance of a single event, ending when the event does', function (): void {
    $event = seriesEvent();
    materialize($event);

    expect(instanceTimes($event))->toBe([['2027-03-12 18:00', '2027-03-12 20:30']]);
});

it('leaves the end of an instance open when the event has none', function (): void {
    $event = seriesEvent(['ends_at' => null]);
    materialize($event);

    expect(instanceTimes($event))->toBe([['2027-03-12 18:00', null]]);
});

it('gives each occurrence of a rule the length of the event', function (): void {
    $event = seriesEvent(['recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=3']);
    materialize($event);

    expect(instanceTimes($event))->toBe([
        ['2027-03-12 18:00', '2027-03-12 20:30'],
        ['2027-03-13 18:00', '2027-03-13 20:30'],
        ['2027-03-14 17:00', '2027-03-14 19:30'],
    ]);
});

it('keeps an instance and what it carries when its start is still in the series', function (): void {
    $event = seriesEvent(['recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=2']);
    $kept = $event->instances()->create(['starts_at' => '2027-03-12 18:00:00', 'ends_at' => '2027-03-12 18:45:00', 'lw_id' => 321, 'is_canceled' => true]);
    materialize($event);

    $rows = $event->instances()->orderBy('starts_at')->get()->all();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->id)->toBe($kept->id)
        ->and($rows[0]->lw_id)->toBe(321)
        ->and($rows[0]->is_canceled)->toBeTrue()
        ->and(present($rows[0]->ends_at)->format('H:i'))->toBe('18:45')
        ->and($rows[1]->id)->not->toBe($kept->id)
        ->and($rows[1]->is_canceled)->toBeFalse();
});

it('drops the instances that are no longer in the series and touches no other event', function (): void {
    $event = seriesEvent(['recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=2']);
    $event->instances()->create(['starts_at' => '2027-03-20 18:00:00']);
    $other = seriesEvent(['title' => 'Other']);
    $other->instances()->create(['starts_at' => '2027-04-01 18:00:00']);
    materialize($event);

    expect(instanceTimes($event))->toHaveCount(2)
        ->and(array_column(instanceTimes($event), 0))->not->toContain('2027-03-20 18:00')
        ->and(instanceTimes($other))->toBe([['2027-04-01 18:00', null]]);
});

it('does not add the same occurrence twice when run again', function (): void {
    $event = seriesEvent(['recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=3']);
    materialize($event);
    $first = $event->instances()->orderBy('starts_at')->pluck('id')->all();
    materialize($event);

    expect($event->instances()->orderBy('starts_at')->pluck('id')->all())->toBe($first);
});

it('reads an explicit date list in the event zone and takes the end it names', function (): void {
    $event = seriesEvent([
        'recurrence' => 'rdate',
        'rdates' => [
            ['start' => '2027-03-15 12:00:00', 'end' => '2027-03-15 13:30:00'],
            ['start' => '2027-03-16 12:00:00', 'end' => null],
            ['start' => '2027-03-17 12:00:00'],
        ],
    ]);
    materialize($event);

    expect(instanceTimes($event))->toBe([
        ['2027-03-15 17:00', '2027-03-15 18:30'],
        ['2027-03-16 17:00', '2027-03-16 19:30'],
        ['2027-03-17 17:00', '2027-03-17 19:30'],
    ]);
});

it('leaves an explicit date without an end open when the event has no length', function (): void {
    $event = seriesEvent(['recurrence' => 'rdate', 'ends_at' => null, 'rdates' => [['start' => '2027-03-15 12:00:00']]]);
    materialize($event);

    expect(instanceTimes($event))->toBe([['2027-03-15 17:00', null]]);
});

it('ignores a date list on an event that repeats by rule', function (): void {
    $event = seriesEvent([
        'recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=1',
        'rdates' => [['start' => '2027-03-12 13:00:00', 'end' => '2027-03-12 13:15:00']],
    ]);
    materialize($event);

    expect(instanceTimes($event))->toBe([['2027-03-12 18:00', '2027-03-12 20:30']]);
});
