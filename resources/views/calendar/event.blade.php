@extends('layouts.app')

@section('title', html_entity_decode($event->title))

@section('content')
    @php
        $start = $instance?->starts_at->setTimezone($event->timezone);
        $end = $instance?->ends_at?->setTimezone($event->timezone);
        $image = $event->images->first();
    @endphp

    <nav aria-label="Breadcrumb">
        <a href="{{ route('group.show', $event->group) }}">{{ $event->group->public_name ?: $event->group->name }}</a>
    </nav>

    <h1>{!! e($event->title, false) !!}
        @if ($event->is_canceled || $instance?->is_canceled)
            <span class="canceled-flag">(Canceled)</span>
        @endif
    </h1>

    @if ($image && $image->disk_path)
        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($image->disk_path) }}"
             alt="{{ $image->is_decorative ? '' : $image->alt }}" width="400">
        @if ($image->caption && ! $image->is_decorative)
            <p class="loc">{{ $image->caption }}</p>
        @endif
    @endif

    <dl class="event-meta">
        @if ($start)
            <dt>When</dt>
            <dd>
                <time datetime="{{ $start->toIso8601String() }}">
                    {{ $start->format('l, F j, Y') }}@unless ($event->is_all_day), {{ $start->format('g:i a') }}@if ($end && $end->format('g:i a') !== $start->format('g:i a')) – {{ $end->format('g:i a') }}@endif @endunless
                </time>
                @if ($event->recurrence !== 'none' && $upcoming->count() > 1)
                    (repeats — see all dates below)
                @endif
            </dd>
        @endif
        @if ($event->location_text || $event->place)
            <dt>Where</dt>
            <dd>
                {{ $event->place?->title ?? $event->location_text }}
                @if ($event->place?->latitude)
                    — <a href="https://www.google.com/maps/search/?api=1&query={{ $event->place->latitude }},{{ $event->place->longitude }}">map</a>
                @endif
            </dd>
        @endif
        @if ($event->is_online && $event->online_url)
            <dt>Online</dt>
            <dd><a href="{{ $event->online_url }}">{{ $event->online_button_label ?: 'Join online' }}</a></dd>
        @endif
        @if ($event->cost)
            <dt>Cost</dt>
            <dd>{{ $event->cost }}</dd>
        @endif
        @if (filled($event->contact_name) || filled($event->contact_email) || filled($event->contact_phone))
            <dt>Contact</dt>
            <dd>
                @if ($event->contact_name){{ $event->contact_name }}@if ($event->contact_email || $event->contact_phone)<br>@endif @endif
                @if ($event->contact_email)<a href="mailto:{{ $event->contact_email }}">{{ $event->contact_email }}</a>@if ($event->contact_phone)<br>@endif @endif
                @if ($event->contact_phone)<a href="tel:{{ preg_replace('/[^+\d]/', '', $event->contact_phone) }}">{{ $event->contact_phone }}</a>@endif
            </dd>
        @elseif ($event->contact_info)
            <dt>Contact</dt>
            <dd>{!! $event->contact_info !!}</dd>
        @endif
        @if ($event->types->isNotEmpty())
            <dt>Type</dt>
            <dd>{{ $event->types->pluck('title')->implode(', ') }}</dd>
        @endif
        @if ($event->tags->isNotEmpty())
            <dt>Tags</dt>
            <dd>{{ $event->tags->pluck('title')->implode(', ') }}</dd>
        @endif
    </dl>

    @if ($event->description)
        <section aria-label="Event description">
            {!! $event->description !!}
        </section>
    @endif

    @if ($event->recurrence !== 'none' && $upcoming->isNotEmpty())
        <section aria-labelledby="upcoming-dates">
            <h2 id="upcoming-dates">Upcoming dates</h2>
            <ul class="events">
                @foreach ($upcoming as $occ)
                    @php $s = $occ->starts_at->setTimezone($event->timezone); @endphp
                    <li>
                        <span class="time">{{ $event->is_all_day ? 'All day' : $s->format('g:i a') }}</span>
                        <span>
                            <time datetime="{{ $s->toIso8601String() }}">{{ $s->format('l, F j, Y') }}</time>
                            @if ($occ->is_canceled)<span class="canceled-flag">(Canceled)</span>@endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($event->has_registration)
        @include('calendar.partials.register', ['event' => $event, 'instance' => $instance])
    @endif

    <p>
        <a href="{{ url('/live/ical/events/id/' . ($instance?->lw_id ?? $event->lw_id ?? $event->id)) }}">Add to calendar (iCal)</a>
    </p>
@endsection
