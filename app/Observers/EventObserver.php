<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Event;
use App\Services\Sharing\SharingService;

class EventObserver
{
    /** Origin edits flow down to linked copies (LiveWhale "accept as live" semantics). */
    public function updated(Event $event): void
    {
        if ($event->linkedCopies()->doesntExist()) {
            return;
        }

        foreach ($event->linkedCopies()->with('origin.instances', 'origin.types', 'origin.tags', 'origin.images')->get() as $copy) {
            app(SharingService::class)->syncLinkedCopy($copy);
        }
    }
}
