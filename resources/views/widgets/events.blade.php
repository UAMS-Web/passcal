{{-- lwcw widget payload. Class names mirror LiveWhale's standard markup so
     host-page CSS written against .lw_events_* keeps working (uams-2020 styles
     .lw_events_day h4.lw_events_header_date). --}}
<div class="lw_events">
@if ($header)
    <h3 class="lw_events_header">{{ $header }}</h3>
@endif
@forelse ($days as $day => $instances)
    @php $local = \Carbon\CarbonImmutable::parse($day); @endphp
    <div class="lw_events_day">
        <h4 class="lw_events_header_date">
            <span class="lw_start_date">{{ $local->format('l, F j') }}@if (! $local->isCurrentYear()), {{ $local->year }}@endif</span>
        </h4>
        <ul class="lw_events_list">
        @foreach ($instances as $instance)
            @php
                $event = $instance->event;
                $start = $instance->starts_at->setTimezone($event->timezone);
            @endphp
            <li class="lw_events_item @if($instance->is_canceled || $event->is_canceled) lw_canceled @endif">
                <span class="lw_events_time">
                    @if ($event->is_all_day)
                        All day
                    @else
                        {{ $start->format('g:ia') }}
                    @endif
                </span>
                <span class="lw_events_title">
                    <a href="{{ $serializer->eventUrl($event, $instance) }}">{{ html_entity_decode($event->title) }}</a>
                    @if ($instance->is_canceled || $event->is_canceled)
                        <span class="lw_item_canceled">(Canceled)</span>
                    @endif
                </span>
                @if ($event->location_text)
                    <span class="lw_events_location">{{ $event->location_text }}</span>
                @endif
            </li>
        @endforeach
        </ul>
    </div>
@empty
    <p class="lw_events_empty">No events found.</p>
@endforelse
</div>
