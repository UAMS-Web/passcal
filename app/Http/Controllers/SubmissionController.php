<?php

declare(strict_types=1);

// cspell:ignore passcal

namespace App\Http\Controllers;

use App\Mail\EventSubmitted;
use App\Models\Event;
use App\Models\Group;
use App\Services\Accessibility\PublishGate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Public event submission (PLAN §2 tier 2): anyone can propose an event; it
 * lands as `pending` in the chosen group's queue and publishers get notified.
 * The a11y report is attached up front so moderators see what needs fixing.
 */
class SubmissionController extends Controller
{
    public function create(): Factory|View
    {
        return view('calendar.submit', [
            'groups' => Group::where('is_excluded', false)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, PublishGate $gate): RedirectResponse
    {
        // Honeypot: bots fill the hidden "website" field; humans never see it.
        if (filled($request->input('website'))) {
            return redirect()->route('submit.thanks');
        }

        // start_time is read only for a timed event, where validation requires it.
        /** @var array{group_id: string, title: string, date: string, start_time: string, end_time?: string|null, all_day?: bool|null, location?: string|null, description: string, submitter_name: string, submitter_email: string} $data */
        $data = $request->validate([
            'group_id' => ['required', 'exists:groups,id'],
            'title' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'start_time' => ['required_unless:all_day,1', 'nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'all_day' => ['nullable', 'boolean'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'submitter_name' => ['required', 'string', 'max:255'],
            'submitter_email' => ['required', 'email'],
        ]);

        $tz = config()->string('passcal.timezone', 'America/Chicago');
        // The validated flag is true, false, 1 or 0, which read the same with or without the cast.
        // @pest-mutate-ignore: RemoveBooleanCast
        $allDay = (bool) ($data['all_day'] ?? false);
        $day = CarbonImmutable::parse($data['date'], $tz);
        $start = $allDay ? $day : $day->setTimeFromTimeString($data['start_time']);
        $end = (! $allDay && filled($data['end_time'] ?? null))
            ? $day->setTimeFromTimeString($data['end_time'])
            : null;

        $event = Event::create([
            'group_id' => $data['group_id'],
            'title' => $data['title'],
            'description' => '<p>'.nl2br(e($data['description'])).'</p>',
            'status' => 'pending',
            // The column default is the same value; it stays explicit so a submission never depends on it.
            // @pest-mutate-ignore: RemoveArrayItem
            'visibility' => 'public',
            'starts_at' => $start->utc(),
            'ends_at' => $end?->utc(),
            'timezone' => $tz,
            'is_all_day' => $allDay,
            // The column default is the same value; it stays explicit so a submission is never a series.
            // @pest-mutate-ignore: RemoveArrayItem
            'recurrence' => 'none',
            'location_text' => $data['location'] ?? null,
            'submitter_name' => $data['submitter_name'],
            'submitter_email' => $data['submitter_email'],
        ]);
        $event->instances()->create(['starts_at' => $event->starts_at, 'ends_at' => $event->ends_at]);

        $gate->evaluate($event); // attach the a11y report for moderators; stays pending

        $recipients = $event->group->users()
            ->wherePivotIn('role', ['publisher', 'admin'])
            ->pluck('email')->filter()->all();
        if ($recipients !== []) {
            Mail::to($recipients)->queue(new EventSubmitted($event));
        }

        return redirect()->route('submit.thanks');
    }

    public function thanks(): Factory|View
    {
        return view('calendar.submit-thanks');
    }
}
