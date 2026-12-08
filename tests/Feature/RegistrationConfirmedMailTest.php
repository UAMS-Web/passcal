<?php

/**
 * The confirmation message: App\Mail\RegistrationConfirmed.
 */

declare(strict_types=1);

// cspell:ignore passcal waitlisted VCALENDAR PRODID VEVENT DTSTAMP DTSTART DTEND Mailables firstname lastname waitlist

use App\Mail\RegistrationConfirmed;
use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;

/**
 * @param  array<string, mixed>  $event
 * @param  array<string, mixed>  $registration
 * @param  array<string, mixed>|null  $instance
 */
function confirmation(array $event = [], array $registration = [], ?array $instance = null): RegistrationConfirmed
{
    $group = Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);
    $made = Event::create(array_merge([
        'group_id' => $group->id, 'title' => 'Town hall', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-12 18:00:00', 'ends_at' => '2027-03-12 19:30:00', 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ], $event));
    $instanceId = $instance === null ? null : $made->instances()->create($instance)->id;

    return new RegistrationConfirmed(Registration::create(array_merge([
        'event_id' => $made->id, 'event_instance_id' => $instanceId, 'firstname' => 'Ann', 'lastname' => 'Lee',
        'email' => 'ann@test.test', 'cancel_token' => 'tok-'.Registration::count(),
    ], $registration)));
}

function icsOf(RegistrationConfirmed $mail): string
{
    return (fn (): string => $this->ics())->call($mail);
}

it('is subjected by the event, and says whether the place is held or waitlisted', function (string $status, string $subject): void {
    expect(confirmation(registration: ['status' => $status])->envelope()->subject)->toBe($subject);
})->with([
    ['confirmed', 'Confirmed: Town hall'],
    ['waitlisted', 'Waitlisted: Town hall'],
    ['cancelled', 'Confirmed: Town hall'],
]);

it('renders from the confirmation view', function (): void {
    expect(confirmation()->content()->markdown)->toBe('mail.registration-confirmed');
});

it('attaches a calendar file to a confirmation and none to a waitlist', function (): void {
    $attachments = confirmation()->attachments();

    expect($attachments)->toHaveCount(1)
        ->and(confirmation(registration: ['status' => 'waitlisted'])->attachments())->toBe([]);
});

it('attaches the calendar text as event.ics, typed as a calendar', function (): void {
    $this->travelTo('2027-03-10 12:00:00');
    $mail = confirmation();

    $mail->assertHasAttachedData(icsOf($mail), 'event.ics', ['mime' => 'text/calendar']);
});

it('writes the calendar file of an event', function (): void {
    $this->travelTo('2027-03-10 12:00:00');
    $mail = confirmation();
    $id = $mail->registration->id;

    expect(icsOf($mail))->toBe(implode("\r\n", [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//PassCal//EN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
        "UID:reg-{$id}@passcal", 'DTSTAMP:20270310T120000Z', 'DTSTART:20270312T180000Z', 'DTEND:20270312T193000Z',
        'SUMMARY:Town hall', 'END:VEVENT', 'END:VCALENDAR',
    ])."\r\n");
});

it('escapes commas and semicolons in the title and place, and writes the place when there is one', function (): void {
    $text = icsOf(confirmation(['title' => 'Q&A, part 1; live', 'location_text' => 'Room 4, North; Floor 2']));

    expect($text)->toContain("\r\nSUMMARY:Q&A\, part 1\; live\r\n")
        ->and($text)->toContain("\r\nLOCATION:Room 4\, North\; Floor 2\r\nEND:VEVENT");
});

it('keeps a line break in the title or place from starting a property of its own', function (string $break): void {
    $text = icsOf(confirmation(['title' => "Talk{$break}ATTENDEE:mailto:x@test.test", 'location_text' => "Room{$break}URL:https://x.test"]));

    expect($text)->toContain("\r\nSUMMARY:Talk\\nATTENDEE:mailto:x@test.test\r\n")
        ->and($text)->toContain("\r\nLOCATION:Room\\nURL:https://x.test\r\n")
        ->and(preg_match('/^(ATTENDEE|URL):/m', $text))->toBe(0);
})->with([
    'a carriage return and line feed' => ["\r\n"],
    'a line feed' => ["\n"],
    'a carriage return' => ["\r"],
]);

it('escapes a backslash in the title and place', function (): void {
    $text = icsOf(confirmation(['title' => 'C:\\temp', 'location_text' => 'A\\B']));

    expect($text)->toContain("\r\nSUMMARY:C:\\\\temp\r\n")
        ->and($text)->toContain("\r\nLOCATION:A\\\\B\r\n");
});

it('leaves out the place and the end when there are none', function (): void {
    $text = icsOf(confirmation(['ends_at' => null, 'location_text' => null]));

    expect($text)->not->toContain('LOCATION')
        ->and($text)->not->toContain('DTEND');
});

it('uses the times of the instance registered for when there is one', function (): void {
    $text = icsOf(confirmation(instance: ['starts_at' => '2027-04-02 15:00:00', 'ends_at' => '2027-04-02 16:00:00']));

    expect($text)->toContain("\r\nDTSTART:20270402T150000Z\r\n")
        ->and($text)->toContain("\r\nDTEND:20270402T160000Z\r\n");
});

it('falls back to the event end when the instance has none', function (): void {
    $text = icsOf(confirmation(instance: ['starts_at' => '2027-04-02 15:00:00', 'ends_at' => null]));

    expect($text)->toContain("\r\nDTSTART:20270402T150000Z\r\n")
        ->and($text)->toContain("\r\nDTEND:20270312T193000Z\r\n");
});
