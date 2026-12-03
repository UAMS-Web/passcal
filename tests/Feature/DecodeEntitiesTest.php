<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Group;
use Illuminate\Support\Facades\DB;

/**
 * The passcal:decode-entities command, which decodes HTML entities in plain
 * text label fields and leaves rich-text HTML alone.
 */
function outreachGroup(): Group
{
    return Group::create([
        'name' => 'Outreach &amp; Engagement',
        'public_name' => 'Women&#39;s Health',
        'slug' => 'outreach',
        'timezone' => 'America/Chicago',
    ]);
}

it('decodes plain text label fields', function (): void {
    $group = outreachGroup();
    $event = Event::create([
        'group_id' => $group->id,
        'title' => 'Q&amp;A with the Dean',
        'location_text' => 'Rooms A &amp; B',
        'description' => '<p>Bring questions &amp; ideas</p>', // HTML must be left intact
        'status' => 'published', 'visibility' => 'public',
        'starts_at' => now()->addDay(), 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ]);

    $this->artisan('passcal:decode-entities')->assertSuccessful();

    $group->refresh();
    $event->refresh();

    expect($group->name)->toBe('Outreach & Engagement')
        ->and($group->public_name)->toBe("Women's Health")
        ->and($event->title)->toBe('Q&A with the Dean')
        ->and($event->location_text)->toBe('Rooms A & B')
        // Rich-text HTML is not in the target set and stays encoded.
        ->and($event->description)->toBe('<p>Bring questions &amp; ideas</p>');
});

it('is idempotent', function (): void {
    outreachGroup();

    $this->artisan('passcal:decode-entities')->assertSuccessful();
    $afterFirst = DB::table('groups')->where('slug', 'outreach')->value('name');

    // The second run reports zero changes and leaves the value stable.
    $this->artisan('passcal:decode-entities')
        ->expectsOutputToContain('0 field(s) decoded.')
        ->assertSuccessful();

    expect(DB::table('groups')->where('slug', 'outreach')->value('name'))->toBe($afterFirst)
        ->and($afterFirst)->toBe('Outreach & Engagement');
});

it('writes nothing on a dry run', function (): void {
    $group = outreachGroup();

    $this->artisan('passcal:decode-entities --dry-run')
        ->expectsOutputToContain('would be decoded.')
        ->assertSuccessful();

    expect($group->fresh()->name)->toBe('Outreach &amp; Engagement');
});
