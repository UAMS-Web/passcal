@extends('layouts.app')

@section('title', 'Registration cancelled')

@section('content')
    <h1>Registration cancelled</h1>
    <p role="status">
        Your registration for <strong>{{ $registration->event->title }}</strong> has been cancelled.
        If this was a mistake, you can
        <a href="{{ app(\App\Services\Feeds\V1EventSerializer::class)->eventUrl($registration->event) }}">register again</a>.
    </p>
@endsection
