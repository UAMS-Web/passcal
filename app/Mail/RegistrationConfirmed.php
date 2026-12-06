<?php

declare(strict_types=1);

// cspell:ignore Queueable Mailables waitlisted VCALENDAR PRODID VEVENT passcal DTSTAMP DTSTART DTEND

namespace App\Mail;

use App\Models\Registration;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RegistrationConfirmed extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Registration $registration) {}

    public function envelope(): Envelope
    {
        $verb = $this->registration->status === 'waitlisted' ? 'Waitlisted' : 'Confirmed';

        return new Envelope(subject: "{$verb}: {$this->registration->event->title}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.registration-confirmed');
    }

    public function attachments(): array
    {
        if ($this->registration->status === 'waitlisted') {
            return [];
        }

        return [
            Attachment::fromData(fn (): string => $this->ics(), 'event.ics')
                ->withMime('text/calendar'),
        ];
    }

    private function ics(): string
    {
        $event = $this->registration->event;
        $start = CarbonImmutable::parse(
            // The null coalescing reads a missing instance as null with or without the operator.
            // @pest-mutate-ignore: RemoveNullSafeOperator
            $this->registration->instance?->starts_at ?? $event->starts_at,
            'UTC',
        );
        // The null coalescing reads a missing instance as null with or without the operator.
        // @pest-mutate-ignore: RemoveNullSafeOperator
        $end = $this->registration->instance?->ends_at ?? $event->ends_at;

        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//PassCal//EN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:reg-'.$this->registration->id.'@passcal',
            'DTSTAMP:'.CarbonImmutable::now()->format('Ymd\THis\Z'),
            'DTSTART:'.$start->format('Ymd\THis\Z'),
        ];
        if ($end) {
            $lines[] = 'DTEND:'.CarbonImmutable::parse($end, 'UTC')->format('Ymd\THis\Z');
        }

        $lines[] = 'SUMMARY:'.str_replace([',', ';'], ['\,', '\;'], $event->title);
        if ($event->location_text) {
            $lines[] = 'LOCATION:'.str_replace([',', ';'], ['\,', '\;'], $event->location_text);
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines)."\r\n";
    }
}
