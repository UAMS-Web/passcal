<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\EventSuggestion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EventSuggested extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public EventSuggestion $suggestion) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Event suggested for {$this->suggestion->toGroup->name}: {$this->suggestion->event->title}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.event-suggested');
    }
}
