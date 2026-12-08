<?php

declare(strict_types=1);

use App\Mail\EventSubmitted;
use App\Mail\RegistrationConfirmed;
use App\Mail\RegistrationPromoted;
use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;
use App\Models\User;
use App\Services\Registration\EventFullException;
use App\Services\Registration\RegistrationService;
use App\Services\Sharing\SharingService;
use Illuminate\Support\Facades\Mail;

/**
 * RSVP and the waitlist, sharing and suggestions between groups, the public
 * submission form and the multi-day feed behavior.
 */
function phase4Group(string $slug = 'g'): Group
{
    return Group::firstOrCreate(['slug' => $slug], ['name' => strtoupper($slug), 'timezone' => 'America/Chicago']);
}

/** @param  array<string, mixed>  $attrs */
function phase4Event(array $attrs = []): Event
{
    $event = Event::create(array_merge([
        'group_id' => phase4Group()->id,
        'title' => 'RSVP Event',
        'status' => 'published',
        'visibility' => 'public',
        'starts_at' => now()->addWeek(),
        'timezone' => 'America/Chicago',
        'recurrence' => 'none',
        'has_registration' => true,
    ], $attrs));
    $event->instances()->create(['starts_at' => $event->starts_at]);

    return $event;
}

function phase4Register(Event $event, int $attending = 1, string $email = 'a@test.test'): Registration
{
    return app(RegistrationService::class)->register($event, null, [
        'firstname' => 'Pat', 'lastname' => 'Doe', 'email' => $email, 'attending' => $attending,
    ]);
}

// RSVP

it('confirms a registration and emails it with an ICS attachment', function (): void {
    Mail::fake();

    $registration = phase4Register(phase4Event());

    expect($registration->status)->toBe('confirmed');
    Mail::assertQueued(RegistrationConfirmed::class, fn (RegistrationConfirmed $mail): bool => count($mail->attachments()) === 1);
});

it('sends capacity overflow to the waitlist', function (): void {
    Mail::fake();
    $event = phase4Event(['registration_limit' => 3, 'has_wait_list' => true]);

    phase4Register($event, 2, 'one@test.test');
    $second = phase4Register($event, 2, 'two@test.test'); // 2+2 > 3

    expect($second->status)->toBe('waitlisted');
});

it('throws when a full event has no waitlist', function (): void {
    Mail::fake();
    $event = phase4Event(['registration_limit' => 1]);
    phase4Register($event);

    expect(fn (): Registration => phase4Register($event, 1, 'late@test.test'))
        ->toThrow(EventFullException::class);
});

it('promotes the waitlist first in, first out on cancellation', function (): void {
    Mail::fake();
    $event = phase4Event(['registration_limit' => 2, 'has_wait_list' => true]);
    $first = phase4Register($event, 2, 'one@test.test');
    $waiting = phase4Register($event, 2, 'two@test.test');

    expect($waiting->status)->toBe('waitlisted');

    app(RegistrationService::class)->cancel($first);

    expect(stored($waiting)->status)->toBe('confirmed');
    Mail::assertQueued(RegistrationPromoted::class);
});

it('posts the public registration form and honors the cancel link', function (): void {
    Mail::fake();
    $event = phase4Event();

    $this->post("/g/event/{$event->id}/register", [
        'firstname' => 'Pat', 'lastname' => 'Doe', 'email' => 'pat@test.test', 'attending' => 1,
    ])->assertSessionHas('registration_status', 'confirmed');

    $registration = $event->registrations()->firstOrFail();
    $this->get("/registration/{$registration->cancel_token}/cancel")->assertOk();

    expect(stored($registration)->status)->toBe('cancelled');
});

// Sharing and suggestions

it('keeps a linked copy synced after a suggestion is accepted', function (): void {
    Mail::fake();
    $origin = phase4Event(['title' => 'Original Title', 'has_registration' => false]);
    $target = phase4Group('target');

    $suggestion = app(SharingService::class)->suggest($origin, $target);
    $copy = app(SharingService::class)->accept($suggestion, linked: true);

    expect($copy->group_id)->toBe($target->id)
        ->and($copy->origin_event_id)->toBe($origin->id)
        ->and(stored($copy)->status)->toBe('published'); // gate passed, so live

    // An origin edit flows down via the observer.
    $origin->update(['title' => 'Renamed Title']);

    expect(stored($copy)->title)->toBe('Renamed Title');
});

it('does not sync an independent copy', function (): void {
    Mail::fake();
    $origin = phase4Event(['title' => 'Original', 'has_registration' => false]);
    $suggestion = app(SharingService::class)->suggest($origin, phase4Group('target2'));
    $copy = app(SharingService::class)->accept($suggestion, linked: false);

    expect($copy->status)->toBe('pending');

    $origin->update(['title' => 'Changed']);

    expect(stored($copy)->title)->toBe('Original');
});

// Public submission

it('creates a pending event from a submission and notifies publishers', function (): void {
    Mail::fake();
    $group = phase4Group();
    $publisher = User::create(['name' => 'P', 'email' => 'p@test.test', 'password' => 'x']);
    $publisher->groups()->attach($group, ['role' => 'publisher']);

    $this->post('/submit', [
        'group_id' => $group->id,
        'title' => 'Community Bake Sale',
        'date' => now()->addWeek()->format('Y-m-d'),
        'start_time' => '10:00',
        'description' => 'Homemade goods for a good cause.',
        'submitter_name' => 'Alex Citizen',
        'submitter_email' => 'alex@example.test',
    ])->assertRedirect(route('submit.thanks'));

    $event = Event::where('title', 'Community Bake Sale')->firstOrFail();

    expect($event->status)->toBe('pending')
        ->and($event->submitter_email)->toBe('alex@example.test')
        ->and($event->a11y_report)->not->toBeNull();
    Mail::assertQueued(EventSubmitted::class);
});

it('swallows bots silently through the honeypot', function (): void {
    $this->post('/submit', ['website' => 'http://spam.test', 'title' => 'Spam'])
        ->assertRedirect(route('submit.thanks'));

    expect(Event::count())->toBe(0);
});

// Multi-day feed behavior (cutover-parity fix)

it('keeps an ongoing multi-day event in the feed, clamped to today', function (): void {
    $event = phase4Event([
        'title' => 'Month Long', 'has_registration' => false, 'is_multi_day' => true,
        'starts_at' => now()->subDays(10), 'ends_at' => now()->addDays(10), 'is_all_day' => true,
    ]);
    $event->instances()->delete();
    $event->instances()->create(['starts_at' => $event->starts_at, 'ends_at' => $event->ends_at]);

    /** @var array{date_utc: string}|null $item */
    $item = $this->get('/live/json/events')->collect()
        ->firstWhere('title', 'Month Long');

    // The ongoing multi-day event must not be missing from the feed.
    expect($item)->not->toBeNull()
        ->and($item['date_utc'] ?? null)->toBe(
            now(config()->string('passcal.timezone'))->startOfDay()->utc()->format('Y-m-d H:i:s'),
        );
});
