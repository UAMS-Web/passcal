<x-mail::message>
# Event suggested for {{ $suggestion->toGroup->public_name ?: $suggestion->toGroup->name }}

**{{ $suggestion->event->title }}** ({{ $suggestion->event->group->public_name ?: $suggestion->event->group->name }})
has been suggested for your calendar{{ $suggestion->suggestedBy ? ' by ' . $suggestion->suggestedBy->name : '' }}.

@php $start = $suggestion->event->starts_at->setTimezone($suggestion->event->timezone); @endphp
**When:** {{ $start->format('l, F j, Y g:i a') }}

Review it in the admin panel — you can accept it as a linked copy (stays in sync
with the original), make an independent copy, or decline.

<x-mail::button :url="url('/admin/event-suggestions')">
Review suggestions
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
