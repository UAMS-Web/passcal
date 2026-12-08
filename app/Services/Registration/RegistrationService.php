<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Mail\RegistrationConfirmed;
use App\Mail\RegistrationPromoted;
use App\Models\Event;
use App\Models\EventInstance;
use App\Models\Registration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * RSVP with capacity, waitlist, and automatic promotion (LiveWhale parity,
 * PLAN §2 tier 2). Seats are counted in `attending` persons, not rows.
 */
class RegistrationService
{
    /**
     * @param  array{attending: int, ...<string, mixed>}  $data
     *
     * @throws RegistrationClosedException|EventFullException
     */
    public function register(Event $event, ?EventInstance $instance, array $data): Registration
    {
        $this->assertOpen($event);

        return DB::transaction(function () use ($event, $instance, $data) {
            $status = 'confirmed';

            if ($event->registration_limit) {
                $taken = $this->seatsTaken($event, 'confirmed');
                if ($taken + $data['attending'] > $event->registration_limit) {
                    if (! $event->has_wait_list) {
                        throw new EventFullException('This event is full.');
                    }

                    $waitlisted = $this->seatsTaken($event, 'waitlisted');
                    if ($event->wait_list_limit && $waitlisted + $data['attending'] > $event->wait_list_limit) {
                        throw new EventFullException('This event and its waitlist are full.');
                    }

                    $status = 'waitlisted';
                }
            }

            $registration = $event->registrations()->create([
                ...$data,
                'event_instance_id' => $instance?->id,
                'status' => $status,
                'cancel_token' => Str::random(40),
            ]);

            Mail::to($registration->email)->queue(new RegistrationConfirmed($registration));

            return $registration;
        });
    }

    public function cancel(Registration $registration): void
    {
        if ($registration->status === 'cancelled') {
            return;
        }

        DB::transaction(function () use ($registration): void {
            $registration->update(['status' => 'cancelled']);
            $this->promoteFromWaitlist($registration->event);
        });
    }

    /** Move waitlisted registrations into freed seats, oldest first. */
    public function promoteFromWaitlist(Event $event): void
    {
        if (! $event->registration_limit || ! $event->has_wait_list) {
            return;
        }

        $free = $event->registration_limit - $this->seatsTaken($event, 'confirmed');

        $waitlist = $event->registrations()
            ->where('status', 'waitlisted')->orderBy('created_at')->get();

        foreach ($waitlist as $candidate) {
            if ($candidate->attending > $free) {
                break; // strict FIFO: don't skip ahead of a larger party
            }

            $candidate->update(['status' => 'confirmed']);
            $free -= $candidate->attending;
            Mail::to($candidate->email)->queue(new RegistrationPromoted($candidate));
        }
    }

    public function seatsTaken(Event $event, string $status): int
    {
        // SQLite already sums to an int; the cast is for drivers that return a string.
        // @pest-mutate-ignore: RemoveIntegerCast
        return (int) $event->registrations()->where('status', $status)->sum('attending');
    }

    private function assertOpen(Event $event): void
    {
        if (! $event->has_registration || $event->status !== 'published') {
            throw new RegistrationClosedException('Registration is not available for this event.');
        }

        if ($event->registration_opens_at?->isFuture()) {
            throw new RegistrationClosedException('Registration has not opened yet.');
        }

        if ($event->registration_closes_at?->isPast()) {
            throw new RegistrationClosedException('Registration has closed.');
        }
    }
}
