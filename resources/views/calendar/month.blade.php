@extends('layouts.app')

@section('title', ($group ? ($group->public_name ?: $group->name) . ' — ' : '') . $month->format('F Y'))

@section('content')
    @php
        $base = $group ? route('group.show', $group) : route('calendar');
        $monthUrl = fn ($m) => $base . '?view=month&month=' . $m->format('Y-m');
    @endphp

    <h1>{{ $group ? ($group->public_name ?: $group->name) : 'All Events' }}</h1>

    <nav class="filters" aria-label="Calendar navigation">
        <a href="{{ $monthUrl($month->subMonth()) }}">&larr; {{ $month->subMonth()->format('F Y') }}</a>
        <a href="{{ $monthUrl($month->addMonth()) }}">{{ $month->addMonth()->format('F Y') }} &rarr;</a>
        <a href="{{ $base }}">List view</a>
    </nav>

    <table class="month-grid">
        <caption><h2 style="margin:.4rem 0">{{ $month->format('F Y') }}</h2></caption>
        <thead>
            <tr>
                @foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $dow)
                    <th scope="col"><span aria-hidden="true">{{ substr($dow, 0, 3) }}</span><span class="sr-only">{{ $dow }}</span></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($weeks as $week)
                <tr>
                    @foreach ($week as $day)
                        @php $instances = $byDay[$day->format('Y-m-d')] ?? collect(); @endphp
                        <td @class(['other-month' => ! $day->isSameMonth($month)])>
                            <span class="day-number">{{ $day->day }}<span class="sr-only"> {{ $day->format('F, l') }}</span></span>
                            @if ($instances->isNotEmpty())
                                <ul class="month-events">
                                    @foreach ($instances->take(4) as $instance)
                                        <li>
                                            <a href="{{ app(\App\Services\Feeds\V1EventSerializer::class)->eventUrl($instance->event, $instance) }}">{!! e($instance->event->title, false) !!}</a>
                                        </li>
                                    @endforeach
                                    @if ($instances->count() > 4)
                                        <li><a href="{{ $base }}?from={{ $day->format('Y-m-d') }}">+ {{ $instances->count() - 4 }} more on {{ $day->format('M j') }}</a></li>
                                    @endif
                                </ul>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('calendar.partials.subscribe', ['group' => $group])
@endsection
