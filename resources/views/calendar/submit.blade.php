@extends('layouts.app')

@section('title', 'Submit an event')

@section('content')
    <h1>Submit an event</h1>
    <p>Propose an event for a UAMS calendar. A calendar manager will review it before it's published.</p>

    <form method="post" action="{{ route('submit.store') }}" class="submit-form">
        @csrf
        {{-- Honeypot: hidden from people (and from assistive tech), filled by bots. --}}
        <div style="position:absolute;left:-9999px" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="field">
            <label for="s-group">Calendar</label>
            <select id="s-group" name="group_id" required @error('group_id') aria-invalid="true" @enderror>
                <option value="">Choose a calendar…</option>
                @foreach ($groups as $g)
                    <option value="{{ $g->id }}" @selected(old('group_id') == $g->id)>{{ $g->public_name ?: $g->name }}</option>
                @endforeach
            </select>
            @error('group_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label for="s-title">Event title</label>
            <input id="s-title" name="title" required maxlength="255" value="{{ old('title') }}"
                   @error('title') aria-describedby="e-title" aria-invalid="true" @enderror>
            @error('title')<p class="field-error" id="e-title">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label for="s-date">Date</label>
            <input id="s-date" type="date" name="date" required value="{{ old('date') }}"
                   @error('date') aria-describedby="e-date" aria-invalid="true" @enderror>
            @error('date')<p class="field-error" id="e-date">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label for="s-allday">
                <input id="s-allday" type="checkbox" name="all_day" value="1" @checked(old('all_day'))>
                All-day event
            </label>
        </div>

        <div class="field">
            <label for="s-start">Start time <span class="muted">(unless all-day)</span></label>
            <input id="s-start" type="time" name="start_time" value="{{ old('start_time') }}"
                   @error('start_time') aria-describedby="e-start" aria-invalid="true" @enderror>
            @error('start_time')<p class="field-error" id="e-start">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label for="s-end">End time <span class="muted">(optional)</span></label>
            <input id="s-end" type="time" name="end_time" value="{{ old('end_time') }}">
        </div>

        <div class="field">
            <label for="s-location">Location <span class="muted">(optional)</span></label>
            <input id="s-location" name="location" maxlength="255" value="{{ old('location') }}">
        </div>

        <div class="field">
            <label for="s-desc">Description</label>
            <textarea id="s-desc" name="description" rows="6" required maxlength="10000"
                      @error('description') aria-describedby="e-desc" aria-invalid="true" @enderror>{{ old('description') }}</textarea>
            @error('description')<p class="field-error" id="e-desc">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label for="s-name">Your name</label>
            <input id="s-name" type="text" name="submitter_name" required autocomplete="name" value="{{ old('submitter_name') }}"
                   @error('submitter_name') aria-invalid="true" @enderror>
            @error('submitter_name')<p class="field-error">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label for="s-email">Your email</label>
            <input id="s-email" type="email" name="submitter_email" required autocomplete="email" value="{{ old('submitter_email') }}"
                   @error('submitter_email') aria-invalid="true" @enderror>
            @error('submitter_email')<p class="field-error">{{ $message }}</p>@enderror
        </div>

        <button type="submit">Submit event for review</button>
    </form>
@endsection
