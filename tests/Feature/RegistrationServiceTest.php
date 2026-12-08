<?php

declare(strict_types=1);

// cspell:ignore firstname lastname

use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;
use App\Services\Registration\EventFullException;
use App\Services\Registration\RegistrationClosedException;
use App\Services\Registration\RegistrationService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Capacity, waitlist and promotion boundaries:
 * App\Services\Registration\RegistrationService.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The seat total's integer cast: SQLite already returns an integer.
 */
/** @param  array<string, mixed>  $attrs */
function rsvpEvent(array $attrs = []): Event
{
    $group = Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);

    return Event::create(array_merge([
        'group_id' => $group->id, 'title' => 'E', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => now()->addWeek(), 'timezone' => 'America/Chicago', 'recurrence' => 'none',
        'has_registration' => true,
    ], $attrs));
}

function rsvp(Event $event, int $attending, string $status = 'confirmed'): Registration
{
    return $event->registrations()->create([
        'firstname' => 'Pat', 'lastname' => 'Doe', 'email' => 'p@test.test', 'attending' => $attending,
        'status' => $status, 'cancel_token' => Str::random(40),
    ]);
}

/** @return array{firstname: string, lastname: string, email: string, attending: int} */
function rsvpData(int $attending = 1): array
{
    return ['firstname' => 'Pat', 'lastname' => 'Doe', 'email' => 'p@test.test', 'attending' => $attending];
}

beforeEach(function (): void {
    Mail::fake();
});

it('refuses registration unless it is on and the event is published', function (array $attrs): void {
    /** @var array<string, mixed> $attrs */
    expect(fn (): Registration => (new RegistrationService)->register(rsvpEvent($attrs), null, rsvpData()))
        ->toThrow(RegistrationClosedException::class, 'not available');
})->with([
    'registration off' => [['has_registration' => false]],
    'not published' => [['status' => 'pending']],
]);

it('records the occurrence and a 40 character cancel token', function (): void {
    $event = rsvpEvent();
    $instance = $event->instances()->create(['starts_at' => $event->starts_at]);

    $registration = (new RegistrationService)->register($event, $instance, rsvpData());

    expect($registration->event_instance_id)->toBe($instance->id)
        ->and(strlen($registration->cancel_token))->toBe(40);
});

it('fills the waitlist up to its limit and no further', function (): void {
    $event = rsvpEvent(['registration_limit' => 1, 'has_wait_list' => true, 'wait_list_limit' => 3]);
    rsvp($event, 1);
    rsvp($event, 1, 'waitlisted');
    $service = new RegistrationService;

    expect($service->register($event, null, rsvpData(2))->status)->toBe('waitlisted')
        ->and(fn (): Registration => $service->register($event, null, rsvpData()))
        ->toThrow(EventFullException::class, 'waitlist are full');
});

it('promotes nobody when the event has no waitlist', function (): void {
    $event = rsvpEvent(['registration_limit' => 5]);
    $waiting = rsvp($event, 1, 'waitlisted');

    (new RegistrationService)->promoteFromWaitlist($event);

    expect(stored($waiting)->status)->toBe('waitlisted');
});

it('promotes only into seats that are free, oldest first', function (int $taken, array $parties, array $expected): void {
    /** @var list<int> $parties */
    $event = rsvpEvent(['registration_limit' => 3, 'has_wait_list' => true]);
    rsvp($event, $taken);
    $waiting = [];
    foreach ($parties as $attending) {
        $this->travel(1)->minutes();
        $waiting[] = rsvp($event, $attending, 'waitlisted');
    }

    (new RegistrationService)->promoteFromWaitlist($event);

    expect(array_map(fn (Registration $r): string => stored($r)->status, $waiting))->toBe($expected);
})->with([
    'no free seat' => [3, [1], ['waitlisted']],
    'seats run out' => [1, [2, 2], ['confirmed', 'waitlisted']],
    'a large party is not skipped' => [1, [3, 1], ['waitlisted', 'waitlisted']],
]);
