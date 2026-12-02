<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Recurrence\Expander;
use App\Services\Recurrence\LiveWhaleRecurrenceMapper;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class LiveWhaleRecurrenceMapperTest extends TestCase
{
    private function row(array $attrs): object
    {
        return (object) array_merge([
            'repeats' => null, 'repeats_on' => null, 'repeats_by' => null,
            'repeats_every' => null, 'repeats_until' => null, 'repeats_occurrences' => null,
        ], $attrs);
    }

    private function local(string $dt): CarbonImmutable
    {
        return CarbonImmutable::parse($dt, 'America/Chicago');
    }

    public function test_weekly_with_weekday_list(): void
    {
        $rrule = (new LiveWhaleRecurrenceMapper)->toRrule(
            $this->row(['repeats' => 2, 'repeats_on' => '3,5', 'repeats_until' => '2026-02-01 05:59:59']),
            $this->local('2026-01-06 13:00'),
        );

        $this->assertSame('FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20260201T055959Z', $rrule);
    }

    public function test_preset_codes(): void
    {
        $mapper = new LiveWhaleRecurrenceMapper;
        $start = $this->local('2026-01-05 09:00');

        $this->assertStringContainsString('BYDAY=MO,TU,WE,TH,FR', $mapper->toRrule($this->row(['repeats' => 4]), $start));
        $this->assertStringContainsString('BYDAY=MO,WE,FR', $mapper->toRrule($this->row(['repeats' => 5]), $start));
        $this->assertStringContainsString('BYDAY=TU,TH', $mapper->toRrule($this->row(['repeats' => 6]), $start));
        $this->assertStringContainsString('FREQ=YEARLY', $mapper->toRrule($this->row(['repeats' => 7]), $start));
    }

    public function test_monthly_by_weekday_position(): void
    {
        // Jan 19 2026 is the third Monday.
        $rrule = (new LiveWhaleRecurrenceMapper)->toRrule(
            $this->row(['repeats' => 3, 'repeats_by' => 2, 'repeats_occurrences' => 3]),
            $this->local('2026-01-19 12:00'),
        );

        $this->assertSame('FREQ=MONTHLY;BYDAY=3MO;COUNT=3', $rrule);
    }

    public function test_expansion_preserves_wall_clock_across_dst(): void
    {
        // Weekly Thursday 13:00 Central, crossing spring-forward (2026-03-08).
        $starts = (new Expander)->expandRrule(
            'FREQ=WEEKLY;BYDAY=TH;COUNT=3',
            $this->local('2026-03-05 13:00'),
        );

        // UTC offsets shift -06:00 → -05:00 but local wall clock holds at 13:00.
        $this->assertSame('2026-03-05 19:00', $starts[0]->format('Y-m-d H:i'));
        $this->assertSame('2026-03-12 18:00', $starts[1]->format('Y-m-d H:i'));
        $this->assertSame('2026-03-19 18:00', $starts[2]->format('Y-m-d H:i'));
    }
}
