<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Group;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DecodeEntitiesTest extends TestCase
{
    use RefreshDatabase;

    private function group(): Group
    {
        return Group::create([
            'name' => 'Outreach &amp; Engagement',
            'public_name' => 'Women&#39;s Health',
            'slug' => 'outreach',
            'timezone' => 'America/Chicago',
        ]);
    }

    public function test_it_decodes_plain_text_label_fields(): void
    {
        $group = $this->group();
        $event = Event::create([
            'group_id' => $group->id,
            'title' => 'Q&amp;A with the Dean',
            'location_text' => 'Rooms A &amp; B',
            'description' => '<p>Bring questions &amp; ideas</p>', // HTML — must be left intact
            'status' => 'published', 'visibility' => 'public',
            'starts_at' => now()->addDay(), 'timezone' => 'America/Chicago', 'recurrence' => 'none',
        ]);

        $this->artisan('passcal:decode-entities')->assertSuccessful();

        $group->refresh();
        $event->refresh();

        $this->assertSame('Outreach & Engagement', $group->name);
        $this->assertSame("Women's Health", $group->public_name);
        $this->assertSame('Q&A with the Dean', $event->title);
        $this->assertSame('Rooms A & B', $event->location_text);
        // Rich-text HTML is not in the target set and stays encoded.
        $this->assertSame('<p>Bring questions &amp; ideas</p>', $event->description);
    }

    public function test_it_is_idempotent(): void
    {
        $this->group();

        $this->artisan('passcal:decode-entities')->assertSuccessful();
        $afterFirst = DB::table('groups')->where('slug', 'outreach')->value('name');

        // Second run reports zero changes and leaves the value stable.
        $this->artisan('passcal:decode-entities')
            ->expectsOutputToContain('0 field(s) decoded.')
            ->assertSuccessful();

        $this->assertSame($afterFirst, DB::table('groups')->where('slug', 'outreach')->value('name'));
        $this->assertSame('Outreach & Engagement', $afterFirst);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $group = $this->group();

        $this->artisan('passcal:decode-entities --dry-run')
            ->expectsOutputToContain('would be decoded.')
            ->assertSuccessful();

        $this->assertSame('Outreach &amp; Engagement', $group->fresh()->name);
    }
}
