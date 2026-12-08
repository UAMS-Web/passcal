<?php

declare(strict_types=1);

use App\Services\Recurrence\Expander;
use App\Services\Recurrence\LiveWhaleRecurrenceMapper;
use Carbon\CarbonImmutable;

/**
 * Mapping of LiveWhale recurrence rows to RRULE strings
 * (App\Services\Recurrence\LiveWhaleRecurrenceMapper) and the expansion of an
 * RRULE across a daylight-saving change (App\Services\Recurrence\Expander).
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - A missing interval falling back to -1 or 1: neither adds INTERVAL.
 */
/**
 * @param  array<string, mixed>  $attrs
 * @return object{repeats: int|string|null, repeats_on: ?string, repeats_by: int|string|null, repeats_every: int|string|null, repeats_until: ?string, repeats_occurrences: int|string|null}
 */
function recurrenceRow(array $attrs): object
{
    /** @var object{repeats: int|string|null, repeats_on: ?string, repeats_by: int|string|null, repeats_every: int|string|null, repeats_until: ?string, repeats_occurrences: int|string|null} $row */
    $row = json_decode(json_encode(array_merge([
        'repeats' => null, 'repeats_on' => null, 'repeats_by' => null,
        'repeats_every' => null, 'repeats_until' => null, 'repeats_occurrences' => null,
    ], $attrs), JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $row;
}

function centralTime(string $dt): CarbonImmutable
{
    return CarbonImmutable::parse($dt, 'America/Chicago');
}

it('maps a weekly rule with a weekday list', function (): void {
    $rrule = (new LiveWhaleRecurrenceMapper)->toRrule(
        recurrenceRow(['repeats' => 2, 'repeats_on' => '3,5', 'repeats_until' => '2026-02-01 05:59:59']),
        centralTime('2026-01-06 13:00'),
    );

    expect($rrule)->toBe('FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20260201T055959Z');
});

it('maps the preset repeat codes', function (int $code, string $expected): void {
    $rrule = (new LiveWhaleRecurrenceMapper)->toRrule(
        recurrenceRow(['repeats' => $code]),
        centralTime('2026-01-05 09:00'),
    );

    expect($rrule)->toContain($expected);
})->with([
    'weekdays' => [4, 'BYDAY=MO,TU,WE,TH,FR'],
    'monday wednesday friday' => [5, 'BYDAY=MO,WE,FR'],
    'tuesday thursday' => [6, 'BYDAY=TU,TH'],
    'yearly' => [7, 'FREQ=YEARLY'],
]);

it('maps a monthly rule by weekday position', function (): void {
    // Jan 19 2026 is the third Monday.
    $rrule = (new LiveWhaleRecurrenceMapper)->toRrule(
        recurrenceRow(['repeats' => 3, 'repeats_by' => 2, 'repeats_occurrences' => 3]),
        centralTime('2026-01-19 12:00'),
    );

    expect($rrule)->toBe('FREQ=MONTHLY;BYDAY=3MO;COUNT=3');
});

it('preserves the wall clock when expansion crosses a daylight-saving change', function (): void {
    // Weekly Thursday 13:00 Central, crossing spring-forward (2026-03-08).
    $starts = (new Expander)->expandRrule(
        'FREQ=WEEKLY;BYDAY=TH;COUNT=3',
        centralTime('2026-03-05 13:00'),
    );

    // UTC offsets shift -06:00 to -05:00 but the local wall clock holds at 13:00.
    expect($starts[0]->format('Y-m-d H:i'))->toBe('2026-03-05 19:00')
        ->and($starts[1]->format('Y-m-d H:i'))->toBe('2026-03-12 18:00')
        ->and($starts[2]->format('Y-m-d H:i'))->toBe('2026-03-19 18:00');
});

// The dump's columns can arrive as strings, so these rows use them.
/** @param  array<string, mixed>  $attrs */
function mappedRule(array $attrs, string $start = '2026-01-19 12:00'): ?string
{
    return (new LiveWhaleRecurrenceMapper)->toRrule(recurrenceRow($attrs), centralTime($start));
}

it('writes each repeat code as a whole rule', function (string $code, string $expected): void {
    expect(mappedRule(['repeats' => $code]))->toBe($expected);
})->with([
    'daily' => ['1', 'FREQ=DAILY'],
    'monthly by date' => ['3', 'FREQ=MONTHLY;BYMONTHDAY=19'],
    'weekdays' => ['4', 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR'],
    'monday wednesday friday' => ['5', 'FREQ=WEEKLY;BYDAY=MO,WE,FR'],
    'tuesday thursday' => ['6', 'FREQ=WEEKLY;BYDAY=TU,TH'],
    'yearly' => ['7', 'FREQ=YEARLY'],
]);

it('gives no rule for an event that does not repeat', function (?string $code): void {
    expect(mappedRule(['repeats' => $code, 'repeats_every' => '2']))->toBeNull();
})->with(['none' => [null], 'an unknown code' => ['8']]);

it('names every weekday in a list, skipping blank entries', function (): void {
    expect(mappedRule(['repeats' => '2', 'repeats_on' => '01, ,2,03,4,,5,6,7 ']))
        ->toBe('FREQ=WEEKLY;BYDAY=SU,MO,TU,WE,TH,FR,SA');
});

it('leaves the weekday list empty when there is none', function (): void {
    expect(mappedRule(['repeats' => '2']))->toBe('FREQ=WEEKLY;BYDAY=');
});

it('adds an interval only above one', function (?string $every, string $expected): void {
    expect(mappedRule(['repeats' => '1', 'repeats_every' => $every]))->toBe($expected);
})->with([
    'missing' => [null, 'FREQ=DAILY'],
    'one' => ['1', 'FREQ=DAILY'],
    'two' => ['02', 'FREQ=DAILY;INTERVAL=2'],
]);

it('bounds a rule by count', function (): void {
    expect(mappedRule(['repeats' => '1', 'repeats_occurrences' => '05']))->toBe('FREQ=DAILY;COUNT=5');
});

it('places a monthly date by its weekday position', function (string $date, string $expected): void {
    expect(mappedRule(['repeats' => '3', 'repeats_by' => '2'], "{$date} 12:00"))
        ->toBe("FREQ=MONTHLY;BYDAY={$expected}");
})->with([
    'first day' => ['2026-03-01', '1SU'],
    'seventh day' => ['2026-03-07', '1SA'],
    'eighth day' => ['2026-03-08', '2SU'],
    'twenty-eighth day' => ['2026-03-28', '4SA'],
    'fifth week' => ['2026-03-30', '-1MO'],
]);
