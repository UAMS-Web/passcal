<?php

declare(strict_types=1);

use App\Mail\EventSuggested;
use App\Models\Event;
use App\Models\EventSuggestion;
use App\Models\EventType;
use App\Models\Group;
use App\Models\Image;
use App\Models\Place;
use App\Models\Tag;
use App\Models\User;
use App\Services\Sharing\SharingService;
use Illuminate\Support\Facades\Mail;

/**
 * Suggesting, accepting and re-syncing shared events:
 * App\Services\Sharing\SharingService.
 */
const SHARED_FIELDS = [
    'title', 'summary', 'description', 'url', 'visibility', 'starts_at', 'ends_at',
    'timezone', 'is_all_day', 'is_multi_day', 'recurrence', 'rrule', 'rdates',
    'exdates', 'location_text', 'place_id', 'cost', 'contact_info', 'is_online',
    'online_type', 'online_url', 'online_button_label', 'online_instructions',
    'is_canceled',
];

function shareGroup(string $slug): Group
{
    return Group::firstOrCreate(['slug' => $slug], ['name' => $slug, 'timezone' => 'America/Chicago']);
}

/** An event with a non-default value in every shared field, and one of each relation. */
function shareOrigin(): Event
{
    $group = shareGroup('origin');
    $event = Event::create([
        'group_id' => $group->id, 'status' => 'published', 'title' => 'T', 'summary' => 'S',
        'description' => '<p>D</p>', 'url' => 'https://uams.edu/e', 'visibility' => 'link_only',
        'starts_at' => '2027-01-05 18:00:00', 'ends_at' => '2027-01-05 19:00:00', 'timezone' => 'America/Denver',
        'is_all_day' => true, 'is_multi_day' => true, 'recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=2',
        'rdates' => [['start' => '2027-01-05 11:00:00']], 'exdates' => ['2027-01-06 11:00:00'],
        'location_text' => 'L', 'place_id' => Place::create(['title' => 'P'])->id, 'cost' => 'C',
        'contact_info' => 'I', 'is_online' => true, 'online_type' => 2, 'online_url' => 'https://uams.edu/j',
        'online_button_label' => 'B', 'online_instructions' => '<p>O</p>', 'is_canceled' => true,
    ]);
    $event->instances()->create([
        'starts_at' => '2027-01-05 18:00:00', 'ends_at' => '2027-01-05 19:00:00', 'is_canceled' => true,
    ]);
    $event->types()->attach(EventType::create(['title' => 'Lecture']));
    $event->tags()->attach(Tag::create(['title' => 'global']));
    $event->tags()->attach(Tag::create(['title' => 'local', 'group_id' => $group->id]));
    $event->images()->attach(Image::create(['filename' => 'a', 'alt' => 'A']));

    return $event->fresh();
}

function shareSuggestion(): EventSuggestion
{
    return EventSuggestion::create(['event_id' => shareOrigin()->id, 'to_group_id' => shareGroup('target')->id]);
}

/**
 * What a copy carries over, in comparable form.
 *
 * @return array<string, mixed>
 */
function sharedContent(Event $event): array
{
    $event = $event->fresh();

    return [
        'fields' => $event->only(SHARED_FIELDS),
        'instances' => $event->instances->map(fn ($i): array => [
            (string) $i->starts_at, (string) $i->ends_at, (bool) $i->is_canceled,
        ])->all(),
        'types' => $event->types->pluck('title')->all(),
        'tags' => $event->tags->pluck('title')->all(),
        'images' => $event->images->pluck('filename')->all(),
    ];
}

/** @return array<string, mixed> */
function expectedContent(Event $origin): array
{
    // A copy takes the global tags only.
    return array_merge(sharedContent($origin), ['tags' => ['global']]);
}

beforeEach(function (): void {
    Mail::fake();
});

it('records who suggested and writes to the publishers and admins', function (): void {
    $target = shareGroup('target');
    foreach (['publisher', 'admin', 'editor'] as $role) {
        User::create(['name' => $role, 'email' => "{$role}@test.test", 'password' => 'x'])
            ->groups()->attach($target, ['role' => $role]);
    }
    $by = User::where('name', 'editor')->first();

    $suggestion = app(SharingService::class)->suggest(shareOrigin(), $target, $by);

    expect($suggestion->fresh()->suggested_by)->toBe($by->id);
    Mail::assertQueued(EventSuggested::class, fn (EventSuggested $mail): bool => $mail->hasTo('publisher@test.test')
        && $mail->hasTo('admin@test.test') && ! $mail->hasTo('editor@test.test'));
});

it('sends nothing when the group has nobody to tell', function (): void {
    app(SharingService::class)->suggest(shareOrigin(), shareGroup('target'));

    Mail::assertNothingQueued();
});

it('copies an accepted event and records how it was taken', function (bool $linked, string $status, string $state): void {
    $suggestion = shareSuggestion();

    $copy = app(SharingService::class)->accept($suggestion, $linked);

    expect(sharedContent($copy))->toEqual(expectedContent($suggestion->event))
        ->and($copy->fresh()->status)->toBe($state)
        ->and($copy->origin_event_id)->toBe($linked ? $suggestion->event_id : null)
        ->and($suggestion->fresh()->status)->toBe($status);
})->with([
    'linked' => [true, 'accepted_linked', 'published'],
    'independent' => [false, 'accepted_copy', 'pending'],
]);

it('records a declined suggestion', function (): void {
    $suggestion = shareSuggestion();

    app(SharingService::class)->decline($suggestion);

    expect($suggestion->fresh()->status)->toBe('declined');
});

it('brings a linked copy back in line with its origin and judges it again', function (): void {
    $origin = shareOrigin();
    $copy = Event::create([
        'group_id' => shareGroup('target')->id, 'origin_event_id' => $origin->id, 'status' => 'pending',
        'title' => 'Old', 'starts_at' => '2020-01-01 00:00:00', 'timezone' => 'America/Chicago',
    ]);
    $copy->instances()->create(['starts_at' => '2020-01-01 00:00:00']);

    app(SharingService::class)->syncLinkedCopy($copy);

    expect(sharedContent($copy))->toEqual(expectedContent($origin))
        ->and($copy->fresh()->status)->toBe('published');
});

it('leaves an event without an origin alone', function (): void {
    $origin = shareOrigin();

    app(SharingService::class)->syncLinkedCopy($origin);

    expect($origin->fresh()->instances)->toHaveCount(1);
});
