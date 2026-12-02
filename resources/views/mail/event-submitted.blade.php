<x-mail::message>
# New event submission

**{{ $event->title }}** was submitted to the
{{ $event->group->public_name ?: $event->group->name }} calendar by
{{ $event->submitter_name }} ({{ $event->submitter_email }}).

@php $start = $event->starts_at->setTimezone($event->timezone); @endphp
**When:** {{ $start->format('l, F j, Y') }}@unless ($event->is_all_day), {{ $start->format('g:i a') }}@endunless
@if ($event->location_text)
**Where:** {{ $event->location_text }}
@endif

It's waiting as a pending event — review, edit if needed, and publish (the
accessibility check report is already attached to it).

<x-mail::button :url="url('/admin/events/' . $event->id . '/edit')">
Review submission
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
