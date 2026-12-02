<x-mail::message>
# A spot opened up — you're in

Good news: you've been moved off the waitlist and are now **confirmed** for
**{{ $registration->event->title }}**.

@php $start = ($registration->instance?->starts_at ?? $registration->event->starts_at)->setTimezone($registration->event->timezone); @endphp
**When:** {{ $start->format('l, F j, Y g:i a') }}
@if ($registration->event->location_text)
**Where:** {{ $registration->event->location_text }}
@endif

If your plans have changed, you can cancel:

<x-mail::button :url="url('/registration/' . $registration->cancel_token . '/cancel')">
Cancel my registration
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
