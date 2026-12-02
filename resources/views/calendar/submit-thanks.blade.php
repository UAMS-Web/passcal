@extends('layouts.app')

@section('title', 'Submission received')

@section('content')
    <h1>Thanks — submission received</h1>
    <p role="status">
        Your event has been sent to the calendar managers for review. If it's approved,
        it will appear on the calendar; the managers may contact you at the email
        address you provided.
    </p>
    <p><a href="{{ route('calendar') }}">Back to the calendar</a></p>
@endsection
