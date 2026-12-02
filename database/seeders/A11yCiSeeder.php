<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Event;
use App\Models\Group;
use Illuminate\Database\Seeder;

/**
 * Minimal representative dataset so the CI accessibility audit exercises real
 * page templates (list with events, detail page) rather than empty states.
 */
class A11yCiSeeder extends Seeder
{
    public function run(): void
    {
        $group = Group::firstOrCreate(
            ['slug' => 'ci-group'],
            ['name' => 'CI Group', 'timezone' => 'America/Chicago'],
        );

        $event = Event::firstOrCreate(['title' => 'CI Sample Event'], [
            'group_id' => $group->id,
            'slug' => 'ci-sample-event',
            'status' => 'published',
            'visibility' => 'public',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'timezone' => 'America/Chicago',
            'recurrence' => 'none',
            'description' => '<p>A sample event description with a <a href="https://example.test/program">program details link</a>.</p>',
            'location_text' => 'CI Hall',
            'cost' => 'Free',
        ]);

        if ($event->instances()->doesntExist()) {
            $event->instances()->create([
                'starts_at' => $event->starts_at,
                'ends_at' => $event->ends_at,
            ]);
        }
    }
}
