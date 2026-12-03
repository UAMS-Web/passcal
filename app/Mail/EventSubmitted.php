<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EventSubmitted extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Event $event) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Event submission for {$this->event->group->name}: {$this->event->title}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.event-submitted');
    }
}
