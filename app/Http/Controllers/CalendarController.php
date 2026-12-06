<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventInstance;
use App\Models\EventType;
use App\Models\Group;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CalendarController extends Controller
{
    public function index(Request $request): Factory|View
    {
        return $this->listing($request);
    }

    public function group(Request $request, Group $group): Factory|View
    {
        return $this->listing($request, $group);
    }

    private function listing(Request $request, ?Group $group = null): Factory|View
    {
        if ($request->query('view') === 'month') {
            return $this->month($request, $group);
        }

        $tz = config('app.display_timezone', 'America/Chicago');
        $from = $request->date('from') ?? CarbonImmutable::now($tz)->startOfDay();

        $query = EventInstance::query()
            ->with(['event.group', 'event.place', 'event.types', 'event.images'])
            ->whereHas('event', function ($q) use ($group, $request): void {
                $q->where('status', 'published')->where('visibility', 'public');
                if ($group instanceof Group) {
                    $q->where('group_id', $group->id);
                }

                if ($type = $request->query('type')) {
                    $q->whereHas('types', fn ($t) => $t->where('dimension', 'type')->where('title', $type));
                }

                if ($audience = $request->query('audience')) {
                    $q->whereHas('types', fn ($t) => $t->where('dimension', 'audience')->where('title', $audience));
                }

                if ($search = $request->query('q')) {
                    $q->where('title', 'like', "%{$search}%");
                }
            })
            ->where('starts_at', '>=', CarbonImmutable::parse($from, $tz)->utc())
            ->orderBy('starts_at')
            ->limit(100);

        $days = $query->get()->groupBy(
            fn ($i) => $i->starts_at->setTimezone($i->event->timezone)->format('Y-m-d'),
        );

        return view('calendar.index', [
            'days' => $days,
            'group' => $group,
            'groups' => Group::where('is_excluded', false)->orderBy('name')->get(),
            'types' => EventType::where('dimension', 'type')->orderBy('title')->get(),
            'audiences' => EventType::where('dimension', 'audience')->orderBy('title')->get(),
        ]);
    }

    private function month(Request $request, ?Group $group = null): Factory|View
    {
        $tz = config('app.display_timezone', 'America/Chicago');
        try {
            // A missing month fails the parse with or without the cast.
            // @pest-mutate-ignore: RemoveStringCast
            $month = CarbonImmutable::createFromFormat('Y-m', (string) $request->query('month'), $tz)->startOfMonth();
        } catch (\Throwable) {
            $month = CarbonImmutable::now($tz)->startOfMonth();
        }

        $instances = EventInstance::query()
            ->with(['event.group'])
            ->whereHas('event', function ($q) use ($group): void {
                $q->where('status', 'published')->where('visibility', 'public');
                if ($group instanceof Group) {
                    $q->where('group_id', $group->id);
                }
            })
            ->whereBetween('starts_at', [
                $month->startOfWeek(CarbonImmutable::SUNDAY)->utc(),
                $month->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY)->utc(),
            ])
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn ($i) => $i->starts_at->setTimezone($i->event->timezone)->format('Y-m-d'));

        // Sunday-first grid covering the whole month.
        $weeks = [];
        $cursor = $month->startOfWeek(CarbonImmutable::SUNDAY);
        $gridEnd = $month->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY);
        // The cursor moves a whole day at a time and never lands on the last instant of the grid.
        // @pest-mutate-ignore: SmallerOrEqualToSmaller
        while ($cursor <= $gridEnd) {
            $week = [];
            // A mutant here never moves the cursor past the grid, so its run times out instead of failing a test.
            // @pest-mutate-ignore: PostIncrementToPostDecrement, ForAlwaysFalse, SmallerToGreaterOrEqual
            for ($d = 0; $d < 7; $d++) {
                $week[] = $cursor;
                $cursor = $cursor->addDay();
            }

            $weeks[] = $week;
        }

        return view('calendar.month', [
            'month' => $month,
            'weeks' => $weeks,
            'byDay' => $instances,
            'group' => $group,
        ]);
    }

    public function event(Group $group, string $idSlug): Factory|View
    {
        // The database compares the digits the same with or without the cast.
        // @pest-mutate-ignore: RemoveIntegerCast
        $id = (int) strtok($idSlug, '-');

        $instance = EventInstance::where('lw_id', $id)->first();
        // Null coalescing reads a missing instance's event as null without the operator.
        // @pest-mutate-ignore: RemoveNullSafeOperator
        $event = $instance?->event
            ?? Event::where('lw_id', $id)->first()
            ?? Event::find($id)
            ?? abort(404);

        abort_unless($event->status === 'published' && $event->visibility === 'public', 404);

        $upcoming = $event->instances()
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')->limit(12)->get();

        return view('calendar.event', [
            'event' => $event->load(['group', 'place', 'tags', 'types', 'images']),
            'instance' => $instance ?? $upcoming->first() ?? $event->instances()->orderByDesc('starts_at')->first(),
            'upcoming' => $upcoming,
        ]);
    }
}
