<?php

/**
 * The registration form post and the cancel link: App\Http\Controllers\RegistrationController.
 */

declare(strict_types=1);

// cspell:ignore signups firstname lastname waitlisted

use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
});

/** @param  array<string, mixed>  $attributes */
function signupEvent(array $attributes = [], string $slug = 'signups'): Event
{
    $group = Group::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'timezone' => 'America/Chicago']);

    return Event::create(array_merge([
        'group_id' => $group->id, 'title' => 'Open house', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => now()->addWeek(), 'timezone' => 'America/Chicago', 'recurrence' => 'none',
        'has_registration' => true,
    ], $attributes));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function signupForm(array $overrides = []): array
{
    return array_merge([
        'firstname' => 'Pat', 'lastname' => 'Doe', 'email' => 'pat@test.test', 'attending' => 2,
    ], $overrides);
}

function signupUrl(Event $event): string
{
    return route('registration.store', ['group' => $event->group, 'event' => $event]);
}

it('registers the person and tells the page the status', function (): void {
    $event = signupEvent();

    $this->from('/back')->post(signupUrl($event), signupForm(['phone' => '501-555-0100', 'comments' => 'Two seats']))
        ->assertRedirect('/back')
        ->assertSessionHas('registration_status', 'confirmed');

    $registration = $event->registrations()->sole();

    expect($registration->only(['firstname', 'lastname', 'email', 'phone', 'attending', 'comments']))->toBe([
        'firstname' => 'Pat', 'lastname' => 'Doe', 'email' => 'pat@test.test',
        'phone' => '501-555-0100', 'attending' => 2, 'comments' => 'Two seats',
    ])->and($registration->event_instance_id)->toBeNull();
});

it('reports a waitlisted registration as waitlisted', function (): void {
    $event = signupEvent(['registration_limit' => 1, 'has_wait_list' => true]);

    $this->post(signupUrl($event), signupForm(['attending' => 2]))
        ->assertSessionHas('registration_status', 'waitlisted');
});

it('records the occurrence chosen on the form, and ignores one from another event', function (): void {
    $event = signupEvent();
    $instance = $event->instances()->create(['starts_at' => $event->starts_at]);
    $other = signupEvent(['title' => 'Other'])->instances()->create(['starts_at' => now()->addWeek()]);

    $this->post(signupUrl($event), signupForm(['instance_id' => $instance->id]));
    $this->post(signupUrl($event), signupForm(['instance_id' => $other->id]));

    expect($event->registrations()->orderBy('id')->pluck('event_instance_id')->all())->toBe([$instance->id, null]);
});

it('does not take a registration for an event through another group', function (): void {
    $event = signupEvent();
    Group::create(['slug' => 'elsewhere', 'name' => 'Elsewhere', 'timezone' => 'America/Chicago']);

    $this->post('/elsewhere/event/'.$event->id.'/register', signupForm())->assertNotFound();

    expect(Registration::count())->toBe(0);
});

it('asks for each field in the form', function (string $field, mixed $value): void {
    $event = signupEvent();

    $this->post(signupUrl($event), signupForm([$field => $value]))->assertSessionHasErrors($field);

    expect(Registration::count())->toBe(0);
})->with([
    'a first name' => ['firstname', ''],
    'a first name of 255 characters or fewer' => ['firstname', str_repeat('a', 256)],
    'a last name' => ['lastname', ''],
    'a last name of 255 characters or fewer' => ['lastname', str_repeat('a', 256)],
    'an email address' => ['email', 'not-an-email'],
    'a phone number of 40 characters or fewer' => ['phone', str_repeat('5', 41)],
    'at least one person' => ['attending', 0],
    'no more than 20 people' => ['attending', 21],
    'a whole number of people' => ['attending', 'two'],
    'comments of 500 characters or fewer' => ['comments', str_repeat('c', 501)],
    'a whole number for the occurrence' => ['instance_id', 'abc'],
]);

it('asks for the fields that are required, even when they are left out altogether', function (string $field): void {
    $event = signupEvent();

    $this->post(signupUrl($event), Arr::except(signupForm(), $field))->assertSessionHasErrors($field);

    expect(Registration::count())->toBe(0);
})->with(['firstname', 'lastname', 'email', 'attending']);

it('asks for text where text belongs', function (string $field): void {
    $event = signupEvent();

    $this->post(signupUrl($event), signupForm([$field => ['one']]))->assertSessionHasErrors($field);

    expect(Registration::count())->toBe(0);
})->with(['firstname', 'lastname', 'phone', 'comments']);

it('refuses an email address of 255 characters or more', function (): void {
    $event = signupEvent();

    $this->post(signupUrl($event), signupForm(['email' => str_repeat('a', 248).'@b.test']))->assertSessionHasErrors('email');

    expect(Registration::count())->toBe(0);
});

it('takes the optional fields left blank', function (): void {
    $event = signupEvent();

    $this->post(signupUrl($event), signupForm(['phone' => '', 'comments' => '', 'instance_id' => '']))->assertSessionHasNoErrors();

    expect($event->registrations()->sole()->only(['phone', 'comments']))->toBe(['phone' => null, 'comments' => null]);
});

it('accepts the longest values the form allows', function (): void {
    $event = signupEvent();

    $this->post(signupUrl($event), signupForm([
        'firstname' => str_repeat('a', 255), 'lastname' => str_repeat('b', 255), 'phone' => str_repeat('5', 40),
        'attending' => 20, 'comments' => str_repeat('c', 500),
    ]))->assertSessionHasNoErrors();

    expect($event->registrations()->count())->toBe(1);
});

it('sends the person back with the reason when registration is closed or the event is full', function (array $attributes, string $reason): void {
    /** @var array<string, mixed> $attributes */
    $event = signupEvent($attributes);

    $this->from('/back')->post(signupUrl($event), signupForm())
        ->assertRedirect('/back')
        ->assertSessionHasErrors(['registration' => $reason])
        ->assertSessionHasInput('firstname', 'Pat');

    expect(Registration::count())->toBe(0);
})->with([
    'registration is off' => [['has_registration' => false], 'Registration is not available for this event.'],
    'the event is full' => [['registration_limit' => 1], 'This event is full.'],
]);

it('cancels the registration behind a token and says so', function (): void {
    $event = signupEvent();
    $registration = $event->registrations()->create([
        'firstname' => 'Pat', 'lastname' => 'Doe', 'email' => 'pat@test.test', 'attending' => 1,
        'status' => 'confirmed', 'cancel_token' => str_repeat('t', 40),
    ]);

    $this->get(route('registration.cancel', ['token' => str_repeat('t', 40)]))
        ->assertOk()
        ->assertSee('Registration cancelled')
        ->assertSee('Open house');

    expect(stored($registration)->status)->toBe('cancelled');
});

it('answers not found for a token that matches no registration', function (): void {
    $this->get(route('registration.cancel', ['token' => 'nope']))->assertNotFound();
});
