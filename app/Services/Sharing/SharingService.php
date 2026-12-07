<?php

declare(strict_types=1);

namespace App\Services\Sharing;

use App\Mail\EventSuggested;
use App\Models\Event;
use App\Models\EventSuggestion;
use App\Models\Group;
use App\Models\User;
use App\Services\Accessibility\PublishGate;
use Illuminate\Support\Facades\Mail;

/**
 * Cross-group sharing (LiveWhale parity, PLAN §2 tier 2): suggest an event to
 * another group; they accept it as a linked copy (stays synced to the origin)
 * or an independent copy (theirs to edit), or decline.
 */
class SharingService
{
    public function __construct(private readonly PublishGate $gate) {}

    public function suggest(Event $event, Group $toGroup, ?User $by = null): EventSuggestion
    {
        $suggestion = EventSuggestion::firstOrCreate(
            ['event_id' => $event->id, 'to_group_id' => $toGroup->id],
            ['suggested_by' => $by?->id],
        );

        // Notify the target group's publishers/admins.
        $recipients = $toGroup->users()
            ->wherePivotIn('role', ['publisher', 'admin'])
            ->pluck('email')->filter()->all();
        if ($recipients !== []) {
            Mail::to($recipients)->queue(new EventSuggested($suggestion));
        }

        return $suggestion;
    }

    public function accept(EventSuggestion $suggestion, bool $linked): Event
    {
        $copy = $this->copyEvent($suggestion->event, $suggestion->toGroup, $linked);

        $suggestion->update(['status' => $linked ? 'accepted_linked' : 'accepted_copy']);

        return $copy;
    }

    public function decline(EventSuggestion $suggestion): void
    {
        $suggestion->update(['status' => 'declined']);
    }

    /** Re-sync a linked copy's content from its origin (used by the observer). */
    public function syncLinkedCopy(Event $copy): void
    {
        $origin = $copy->origin;
        if (! $origin) {
            return;
        }

        $copy->forceFill($this->contentFields($origin))->saveQuietly();

        $copy->instances()->delete();
        $copy->instances()->createMany(
            $origin->instances->map(fn ($i): array => [
                'starts_at' => $i->starts_at,
                'ends_at' => $i->ends_at,
                'is_canceled' => $i->is_canceled,
            ])->all(),
        );

        $copy->types()->sync($origin->types->pluck('id'));
        $copy->tags()->sync($origin->tags->whereNull('group_id')->pluck('id')); // global tags only
        $copy->images()->sync($origin->images->pluck('id'));

        // Re-judge: an origin edit can change the a11y verdict.
        $this->gate->publish($copy->refresh());
    }

    private function copyEvent(Event $origin, Group $group, bool $linked): Event
    {
        $copy = Event::create([
            ...$this->contentFields($origin),
            'group_id' => $group->id,
            'origin_event_id' => $linked ? $origin->id : null,
            'status' => 'pending',
        ]);

        $copy->instances()->createMany(
            $origin->instances->map(fn ($i): array => [
                'starts_at' => $i->starts_at,
                'ends_at' => $i->ends_at,
                'is_canceled' => $i->is_canceled,
            ])->all(),
        );
        $copy->types()->sync($origin->types->pluck('id'));
        $copy->tags()->sync($origin->tags->whereNull('group_id')->pluck('id'));
        $copy->images()->sync($origin->images->pluck('id'));

        // Linked copies go live immediately if the gate passes (LiveWhale's
        // "accept as live"); independent copies stay pending for editing.
        if ($linked) {
            $this->gate->publish($copy->refresh());
        }

        return $copy;
    }

    /** @return array<string, mixed> */
    private function contentFields(Event $origin): array
    {
        return $origin->only([
            'title', 'summary', 'description', 'url', 'visibility', 'starts_at', 'ends_at',
            'timezone', 'is_all_day', 'is_multi_day', 'recurrence', 'rrule', 'rdates',
            'exdates', 'location_text', 'place_id', 'cost', 'contact_info', 'is_online',
            'online_type', 'online_url', 'online_button_label', 'online_instructions',
            'is_canceled',
        ]);
    }
}
