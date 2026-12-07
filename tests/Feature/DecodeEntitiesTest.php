<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Group;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;

/**
 * The passcal:decode-entities command, which decodes HTML entities in plain
 * text label fields and leaves rich-text HTML alone.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The dry-run and column value casts: both are already that type.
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

    narrowTo($this->artisan('passcal:decode-entities'), PendingCommand::class)->assertSuccessful();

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

    narrowTo($this->artisan('passcal:decode-entities'), PendingCommand::class)->assertSuccessful();
    $afterFirst = DB::table('groups')->where('slug', 'outreach')->value('name');

    // The second run reports zero changes and leaves the value stable.
    narrowTo($this->artisan('passcal:decode-entities'), PendingCommand::class)
        ->expectsOutputToContain('0 field(s) decoded.')
        ->assertSuccessful();

    expect(DB::table('groups')->where('slug', 'outreach')->value('name'))->toBe($afterFirst)
        ->and($afterFirst)->toBe('Outreach & Engagement');
});

it('writes nothing on a dry run', function (): void {
    $group = outreachGroup();

    narrowTo($this->artisan('passcal:decode-entities --dry-run'), PendingCommand::class)
        ->expectsOutputToContain('would be decoded.')
        ->assertSuccessful();

    expect($group->fresh()->name)->toBe('Outreach &amp; Engagement');
});

it('counts every plain text column of every table, in a dry run and a real one', function (): void {
    $group = outreachGroup();
    $event = consoleEvent(['group_id' => $group->id, 'title' => 'A &amp; B', 'location_text' => 'C &amp; D']);
    consoleEvent(['title' => 'Salt & pepper', 'location_text' => null]);
    DB::table('event_types')->insert(['title' => '&quot;Quoted&quot;']);
    // The rows come back in title order, so the unchanged one sorts first.
    DB::table('tags')->insert([['title' => 'AT & T'], ['title' => 'It&apos;s']]);
    DB::table('places')->insert(['title' => 'A &lt; B']);
    DB::table('widgets')->insert(['title' => '&amp;', 'name' => '&gt;']);
    DB::table('linked_calendars')->insert(['group_id' => $group->id, 'title' => 'X &amp; Y']);
    $report = fn (string $verb): array => [
        sprintf('  %-18s %d %s', 'groups', 2, $verb),
        sprintf('  %-18s %d %s', 'event_types', 1, $verb),
        sprintf('  %-18s %d %s', 'tags', 1, $verb),
        sprintf('  %-18s %d %s', 'places', 1, $verb),
        sprintf('  %-18s %d %s', 'widgets', 2, $verb),
        sprintf('  %-18s %d %s', 'linked_calendars', 1, $verb),
        sprintf('  %-18s %d %s', 'events', 2, $verb),
    ];

    expect(runCommand('passcal:decode-entities', ['--dry-run' => true]))
        ->toBe([0, [...$report('would change'), "Dry run \u{2014} 10 field(s) would be decoded."]])
        ->and($event->fresh()->title)->toBe('A &amp; B');

    expect(runCommand('passcal:decode-entities'))
        ->toBe([0, [...$report('updated'), '10 field(s) decoded.']]);

    expect([
        DB::table('event_types')->value('title'),
        DB::table('tags')->orderByDesc('id')->value('title'),
        DB::table('places')->value('title'),
        DB::table('widgets')->value('title'),
        DB::table('widgets')->value('name'),
        DB::table('linked_calendars')->value('title'),
        $event->fresh()->location_text,
    ])->toBe(['"Quoted"', "It's", 'A < B', '&', '>', 'X & Y', 'C & D']);
});

it('prints no table line when nothing changes', function (): void {
    expect(runCommand('passcal:decode-entities'))->toBe([0, ['0 field(s) decoded.']]);
});
