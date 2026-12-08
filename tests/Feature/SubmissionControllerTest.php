<?php

/**
 * The public event submission form: App\Http\Controllers\SubmissionController.
 *
 * Accepted equivalent mutant, annotated in the class:
 * - The all-day flag's boolean cast: the validated flag is already true, false, 1 or 0.
 */

declare(strict_types=1);

// cspell:ignore passcal

use App\Mail\EventSubmitted;
use App\Models\Event;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo('2027-03-15 12:00:00');
});

function submitGroup(string $slug = 'sub', string $name = 'Sub'): Group
{
    return Group::firstOrCreate(['slug' => $slug], ['name' => $name, 'timezone' => 'America/Chicago']);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function submitForm(array $overrides = []): array
{
    return array_merge([
        'group_id' => submitGroup()->id, 'title' => 'Bake sale', 'date' => '2027-03-20', 'start_time' => '10:30',
        'description' => 'Homemade goods.', 'submitter_name' => 'Alex Citizen', 'submitter_email' => 'alex@example.test',
    ], $overrides);
}

it('offers the groups that are not excluded, by name', function (): void {
    submitGroup('zed', 'Zed');
    submitGroup('abe', 'Abe');
    Group::create(['slug' => 'gone', 'name' => 'Aardvark', 'timezone' => 'America/Chicago', 'is_excluded' => true]);

    $this->get('/submit')->assertOk()->assertViewIs('calendar.submit')
        ->assertViewHas('groups', fn (Collection $groups): bool => $groups->pluck('name')->all() === ['Abe', 'Zed']);
});

it('says thank you', function (): void {
    $this->get('/submit/thanks')->assertOk()->assertViewIs('calendar.submit-thanks');
});

it('keeps a pending, public event with the submitter and its first occurrence', function (): void {
    $group = submitGroup();

    $this->post('/submit', submitForm(['end_time' => '12:00', 'location' => 'Room 4']))->assertRedirect(route('submit.thanks'));

    $event = Event::sole();

    expect($event->only(['group_id', 'title', 'status', 'visibility', 'timezone', 'recurrence', 'location_text', 'submitter_name', 'submitter_email']))->toBe([
        'group_id' => $group->id, 'title' => 'Bake sale', 'status' => 'pending', 'visibility' => 'public',
        'timezone' => 'America/Chicago', 'recurrence' => 'none', 'location_text' => 'Room 4',
        'submitter_name' => 'Alex Citizen', 'submitter_email' => 'alex@example.test',
    ])->and($event->is_all_day)->toBeFalse()
        ->and($event->starts_at->toDateTimeString())->toBe('2027-03-20 15:30:00')
        ->and(present($event->ends_at)->toDateTimeString())->toBe('2027-03-20 17:00:00')
        ->and($event->instances()->count())->toBe(1)
        ->and($event->instances()->firstOrFail()->starts_at->toDateTimeString())->toBe('2027-03-20 15:30:00')
        ->and(present($event->instances()->firstOrFail()->ends_at)->toDateTimeString())->toBe('2027-03-20 17:00:00');
});

it('leaves out the end and the location when they are not given', function (): void {
    $this->post('/submit', submitForm());

    $event = Event::sole();

    expect($event->ends_at)->toBeNull()->and($event->location_text)->toBeNull()
        ->and($event->instances()->firstOrFail()->ends_at)->toBeNull();
});

it('starts an all-day event at midnight and ignores times it was sent', function (): void {
    $this->post('/submit', submitForm(['all_day' => '1', 'start_time' => '10:30', 'end_time' => '12:00']));

    $event = Event::sole();

    expect($event->is_all_day)->toBeTrue()
        ->and($event->starts_at->toDateTimeString())->toBe('2027-03-20 05:00:00')
        ->and($event->ends_at)->toBeNull();
});

it('does not need a start time for an all-day event, and does for any other', function (): void {
    $this->post('/submit', submitForm(['all_day' => '1', 'start_time' => null]))->assertSessionHasNoErrors();
    $this->post('/submit', submitForm(['all_day' => '0', 'start_time' => null]))->assertSessionHasErrors('start_time');

    expect(Event::count())->toBe(1);
});

it('shows the description as escaped paragraphs with line breaks', function (): void {
    $this->post('/submit', submitForm(['description' => "  First <b>line</b>\nSecond line  "]));

    expect(Event::sole()->description)->toBe("<p>First &lt;b&gt;line&lt;/b&gt;<br />\nSecond line</p>");
});

it('swallows a bot that fills the hidden field, whatever else it sent', function (): void {
    $this->post('/submit', submitForm(['website' => 'http://spam.test']))->assertRedirect(route('submit.thanks'));

    expect(Event::count())->toBe(0);
});

it('asks for each field in the form', function (string $field, mixed $value): void {
    $this->post('/submit', submitForm([$field => $value]))->assertSessionHasErrors($field);

    expect(Event::count())->toBe(0);
})->with([
    'a group' => ['group_id', null],
    'a group that exists' => ['group_id', 99999],
    'a title' => ['title', ''],
    'a title of 255 characters or fewer' => ['title', str_repeat('t', 256)],
    'a date' => ['date', ''],
    'a real date' => ['date', 'someday'],
    'a date that is not past' => ['date', '2027-03-14'],
    'a start time in hours and minutes' => ['start_time', '10am'],
    'an end time in hours and minutes' => ['end_time', 'noon'],
    'an all-day answer that is yes or no' => ['all_day', 'maybe'],
    'a location of 255 characters or fewer' => ['location', str_repeat('l', 256)],
    'a description' => ['description', ''],
    'a description of 10000 characters or fewer' => ['description', str_repeat('d', 10001)],
    'a name' => ['submitter_name', ''],
    'a name of 255 characters or fewer' => ['submitter_name', str_repeat('n', 256)],
    'an email address' => ['submitter_email', 'not-an-email'],
]);

it('asks for the fields that are required, even when they are left out altogether', function (string $field): void {
    $this->post('/submit', Arr::except(submitForm(), $field))->assertSessionHasErrors($field);

    expect(Event::count())->toBe(0);
})->with(['group_id', 'title', 'date', 'description', 'submitter_name', 'submitter_email']);

it('asks for text where text belongs', function (string $field): void {
    $this->post('/submit', submitForm([$field => ['one']]))->assertSessionHasErrors($field);

    expect(Event::count())->toBe(0);
})->with(['title', 'location', 'description', 'submitter_name']);

it('takes the optional fields left blank', function (): void {
    $this->post('/submit', submitForm(['end_time' => '', 'all_day' => '', 'location' => '']))->assertSessionHasNoErrors();

    expect(Event::sole()->only(['ends_at', 'location_text']))->toBe(['ends_at' => null, 'location_text' => null]);
});

it('says when the date is not a date', function (): void {
    $this->post('/submit', submitForm(['date' => 'someday']))->assertSessionHasErrors(['date' => 'The date field must be a valid date.']);
});

it('refuses an email address of 255 characters or more', function (): void {
    $this->post('/submit', submitForm(['submitter_email' => str_repeat('a', 248).'@b.test']))->assertSessionHasErrors('submitter_email');

    expect(Event::count())->toBe(0);
});

it('reads the times in the calendar time zone', function (): void {
    config(['passcal.timezone' => 'America/New_York']);

    $this->post('/submit', submitForm(['end_time' => '12:00']));

    $event = Event::sole();

    expect($event->timezone)->toBe('America/New_York')
        ->and($event->starts_at->toDateTimeString())->toBe('2027-03-20 14:30:00')
        ->and(present($event->ends_at)->toDateTimeString())->toBe('2027-03-20 16:00:00');
});

it('accepts today, and the longest values the form allows', function (): void {
    $this->post('/submit', submitForm([
        'date' => '2027-03-15', 'title' => str_repeat('t', 255), 'location' => str_repeat('l', 255),
        'description' => str_repeat('d', 10000), 'submitter_name' => str_repeat('n', 255),
    ]))->assertSessionHasNoErrors();

    expect(Event::count())->toBe(1);
});

it('emails the group publishers and admins about the submission, and nobody else', function (): void {
    $group = submitGroup();
    foreach (['publisher', 'admin', 'editor'] as $role) {
        $user = User::create(['name' => $role, 'email' => $role.'@example.test', 'password' => 'x']);
        $group->users()->attach($user, ['role' => $role]);
    }

    $this->post('/submit', submitForm());

    Mail::assertQueued(EventSubmitted::class, 1);
    Mail::assertQueued(EventSubmitted::class, fn (EventSubmitted $mail): bool => $mail->hasTo('publisher@example.test')
        && $mail->hasTo('admin@example.test') && ! $mail->hasTo('editor@example.test'));
});

it('sends no email when the group has nobody to tell', function (): void {
    $this->post('/submit', submitForm());

    Mail::assertNothingQueued();
    expect(Event::sole()->a11y_report)->not->toBeNull();
});
