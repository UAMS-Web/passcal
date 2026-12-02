<x-mail::message>
@if ($registration->status === 'waitlisted')
# You're on the waitlist

We've added you to the waitlist for **{{ $registration->event->title }}**. If a spot
opens up, we'll email you right away.
@else
# Registration confirmed

You're registered for **{{ $registration->event->title }}**
({{ $registration->attending }} {{ \Illuminate\Support\Str::plural('attendee', $registration->attending) }}).
A calendar file is attached.
@endif

@php $start = ($registration->instance?->starts_at ?? $registration->event->starts_at)->setTimezone($registration->event->timezone); @endphp
**When:** {{ $start->format('l, F j, Y g:i a') }}
@if ($registration->event->location_text)
**Where:** {{ $registration->event->location_text }}
@endif

If your plans change, you can cancel here:

<x-mail::button :url="url('/registration/' . $registration->cancel_token . '/cancel')">
Cancel my registration
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
