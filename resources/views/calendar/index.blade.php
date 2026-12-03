@extends('layouts.app')

@section('title', $group ? ($group->public_name ?: $group->name) . ' Events' : 'All Events')

@section('content')
    <h1>{{ $group ? ($group->public_name ?: $group->name) : 'All Events' }}</h1>

    <nav class="filters" aria-label="Calendar views">
        <a href="{{ ($group ? route('group.show', $group) : route('calendar')) . '?view=month' }}">Month view</a>
    </nav>

    <form class="filters" method="get" action="{{ $group ? route('group.show', $group) : route('calendar') }}">
        @unless ($group)
            <div>
                <label for="f-group">Calendar</label>
                <select id="f-group" name="group" onchange="if(this.value) location.href=this.value">
                    <option value="">All calendars</option>
                    @foreach ($groups as $g)
                        <option value="{{ route('group.show', $g) }}">{{ $g->public_name ?: $g->name }}</option>
                    @endforeach
                </select>
            </div>
        @endunless
        <div>
            <label for="f-type">Event type</label>
            <select id="f-type" name="type">
                <option value="">All types</option>
                @foreach ($types as $t)
                    <option @selected(request('type') === $t->title)>{{ $t->title }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="f-audience">Audience</label>
            <select id="f-audience" name="audience">
                <option value="">Everyone</option>
                @foreach ($audiences as $a)
                    <option @selected(request('audience') === $a->title)>{{ $a->title }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="f-from">From date</label>
            <input id="f-from" type="date" name="from" value="{{ request('from') }}">
        </div>
        <div>
            <label for="f-q">Search</label>
            <input id="f-q" type="search" name="q" value="{{ request('q') }}">
        </div>
        <button type="submit">Filter events</button>
    </form>

    @forelse ($days as $day => $instances)
        @php $date = \Carbon\CarbonImmutable::parse($day); @endphp
        <section aria-labelledby="d-{{ $day }}">
            <h2 class="day-heading" id="d-{{ $day }}">{{ $date->format('l, F j, Y') }}</h2>
            <ul class="events">
                @foreach ($instances as $instance)
                    @php
                        $event = $instance->event;
                        $start = $instance->starts_at->setTimezone($event->timezone);
                    @endphp
                    <li>
                        <span class="time">
                            @if ($event->is_all_day)
                                All day
                            @else
                                <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('g:i a') }}</time>
                            @endif
                        </span>
                        <span>
                            <a href="{{ app(\App\Services\Feeds\V1EventSerializer::class)->eventUrl($event, $instance) }}">{!! e($event->title, false) !!}</a>
                            @if ($instance->is_canceled || $event->is_canceled)
                                <span class="canceled-flag">(Canceled)</span>
                            @endif
                            <span class="loc">
                                {{ $event->group->public_name ?: $event->group->name }}@if ($event->location_text) · {{ $event->location_text }}@endif
                            </span>
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <p>No events match these filters.</p>
    @endforelse

    @include('calendar.partials.subscribe', ['group' => $group])
@endsection
