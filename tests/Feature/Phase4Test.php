<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\EventSubmitted;
use App\Mail\RegistrationConfirmed;
use App\Mail\RegistrationPromoted;
use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;
use App\Models\User;
use App\Services\Registration\EventFullException;
use App\Services\Registration\RegistrationService;
use App\Services\Sharing\SharingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Phase4Test extends TestCase
{
    use RefreshDatabase;

    private function group(string $slug = 'g'): Group
    {
        return Group::firstOrCreate(['slug' => $slug], ['name' => strtoupper($slug), 'timezone' => 'America/Chicago']);
    }

    private function event(array $attrs = []): Event
    {
        $event = Event::create(array_merge([
            'group_id' => $this->group()->id,
            'title' => 'RSVP Event',
            'status' => 'published',
            'visibility' => 'public',
            'starts_at' => now()->addWeek(),
            'timezone' => 'America/Chicago',
            'recurrence' => 'none',
            'has_registration' => true,
        ], $attrs));
        $event->instances()->create(['starts_at' => $event->starts_at]);

        return $event;
    }

    private function reg(Event $event, int $attending = 1, string $email = 'a@test.test'): Registration
    {
        return app(RegistrationService::class)->register($event, null, [
            'firstname' => 'Pat', 'lastname' => 'Doe', 'email' => $email, 'attending' => $attending,
        ]);
    }

    // ── RSVP ────────────────────────────────────────────────────────────

    public function test_registration_confirms_and_emails_with_ics(): void
    {
        Mail::fake();
        $registration = $this->reg($this->event());

        $this->assertSame('confirmed', $registration->status);
        Mail::assertQueued(RegistrationConfirmed::class, fn ($mail): bool => count($mail->attachments()) === 1);
    }

    public function test_capacity_overflow_goes_to_waitlist(): void
    {
        Mail::fake();
        $event = $this->event(['registration_limit' => 3, 'has_wait_list' => true]);

        $this->reg($event, 2, 'one@test.test');
        $second = $this->reg($event, 2, 'two@test.test'); // 2+2 > 3

        $this->assertSame('waitlisted', $second->status);
    }

    public function test_full_event_without_waitlist_throws(): void
    {
        Mail::fake();
        $event = $this->event(['registration_limit' => 1]);
        $this->reg($event);

        $this->expectException(EventFullException::class);
        $this->reg($event, 1, 'late@test.test');
    }

    public function test_cancellation_promotes_waitlist_fifo(): void
    {
        Mail::fake();
        $event = $this->event(['registration_limit' => 2, 'has_wait_list' => true]);
        $first = $this->reg($event, 2, 'one@test.test');
        $waiting = $this->reg($event, 2, 'two@test.test');
        $this->assertSame('waitlisted', $waiting->status);

        app(RegistrationService::class)->cancel($first);

        $this->assertSame('confirmed', $waiting->fresh()->status);
        Mail::assertQueued(RegistrationPromoted::class);
    }

    public function test_public_registration_form_posts_and_cancel_link_works(): void
    {
        Mail::fake();
        $event = $this->event();

        $this->post("/g/event/{$event->id}/register", [
            'firstname' => 'Pat', 'lastname' => 'Doe', 'email' => 'pat@test.test', 'attending' => 1,
        ])->assertSessionHas('registration_status', 'confirmed');

        $registration = $event->registrations()->first();
        $this->get("/registration/{$registration->cancel_token}/cancel")->assertOk();
        $this->assertSame('cancelled', $registration->fresh()->status);
    }

    // ── Sharing / suggestions ───────────────────────────────────────────

    public function test_suggest_and_accept_as_linked_copy_stays_synced(): void
    {
        Mail::fake();
        $origin = $this->event(['title' => 'Original Title', 'has_registration' => false]);
        $target = $this->group('target');

        $suggestion = app(SharingService::class)->suggest($origin, $target);
        $copy = app(SharingService::class)->accept($suggestion, linked: true);

        $this->assertSame($target->id, $copy->group_id);
        $this->assertSame($origin->id, $copy->origin_event_id);
        $this->assertSame('published', $copy->fresh()->status); // gate passed → live

        // Origin edit flows down via the observer.
        $origin->update(['title' => 'Renamed Title']);
        $this->assertSame('Renamed Title', $copy->fresh()->title);
    }

    public function test_independent_copy_does_not_sync(): void
    {
        Mail::fake();
        $origin = $this->event(['title' => 'Original', 'has_registration' => false]);
        $suggestion = app(SharingService::class)->suggest($origin, $this->group('target2'));
        $copy = app(SharingService::class)->accept($suggestion, linked: false);

        $this->assertSame('pending', $copy->status);
        $origin->update(['title' => 'Changed']);
        $this->assertSame('Original', $copy->fresh()->title);
    }

    // ── Public submission ───────────────────────────────────────────────

    public function test_submission_creates_pending_event_and_notifies(): void
    {
        Mail::fake();
        $group = $this->group();
        $publisher = User::create(['name' => 'P', 'email' => 'p@test.test', 'password' => 'x']);
        $publisher->groups()->attach($group, ['role' => 'publisher']);

        $this->post('/submit', [
            'group_id' => $group->id,
            'title' => 'Community Bake Sale',
            'date' => now()->addWeek()->format('Y-m-d'),
            'start_time' => '10:00',
            'description' => 'Homemade goods for a good cause.',
            'submitter_name' => 'Alex Citizen',
            'submitter_email' => 'alex@example.test',
        ])->assertRedirect(route('submit.thanks'));

        $event = Event::where('title', 'Community Bake Sale')->first();
        $this->assertSame('pending', $event->status);
        $this->assertSame('alex@example.test', $event->submitter_email);
        $this->assertNotNull($event->a11y_report);
        Mail::assertQueued(EventSubmitted::class);
    }

    public function test_honeypot_swallows_bots_silently(): void
    {
        $this->post('/submit', ['website' => 'http://spam.test', 'title' => 'Spam'])
            ->assertRedirect(route('submit.thanks'));

        $this->assertSame(0, Event::count());
    }

    // ── Multi-day feed behavior (cutover-parity fix) ────────────────────

    public function test_ongoing_multiday_event_stays_in_feed_clamped_to_today(): void
    {
        $event = $this->event([
            'title' => 'Month Long', 'has_registration' => false, 'is_multi_day' => true,
            'starts_at' => now()->subDays(10), 'ends_at' => now()->addDays(10), 'is_all_day' => true,
        ]);
        $event->instances()->delete();
        $event->instances()->create(['starts_at' => $event->starts_at, 'ends_at' => $event->ends_at]);

        $item = collect($this->get('/live/json/events')->json())
            ->firstWhere('title', 'Month Long');

        $this->assertNotNull($item, 'ongoing multi-day event missing from feed');
        $this->assertSame(
            now(config('passcal.timezone'))->startOfDay()->utc()->format('Y-m-d H:i:s'),
            $item['date_utc'],
        );
    }
}
