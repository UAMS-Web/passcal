@php
    $service = app(\App\Services\Registration\RegistrationService::class);
    $confirmed = $service->seatsTaken($event, 'confirmed');
    $isFull = $event->registration_limit && $confirmed >= $event->registration_limit;
    $closed = ($event->registration_opens_at?->isFuture() || $event->registration_closes_at?->isPast());
@endphp
<section class="event-register" aria-labelledby="register-heading">
    <h2 id="register-heading">Register</h2>

    @if (session('registration_status') === 'confirmed')
        <p role="status"><strong>You're registered.</strong> A confirmation email with a calendar file is on its way.</p>
    @elseif (session('registration_status') === 'waitlisted')
        <p role="status"><strong>You're on the waitlist.</strong> We'll email you if a spot opens up.</p>
    @elseif ($closed)
        <p>Registration {{ $event->registration_opens_at?->isFuture() ? 'opens ' . $event->registration_opens_at->setTimezone($event->timezone)->format('F j, Y g:i a') : 'has closed' }}.</p>
    @elseif ($isFull && ! $event->has_wait_list)
        <p>This event is full.</p>
    @else
        @if ($isFull)
            <p>This event is full — you can join the waitlist below.</p>
        @elseif ($event->registration_limit)
            <p>{{ $event->registration_limit - $confirmed }} of {{ $event->registration_limit }} spots remaining.</p>
        @endif

        @error('registration')
            <p role="alert" class="canceled-flag">{{ $message }}</p>
        @enderror

        <form method="post" action="{{ route('registration.store', [$event->group, $event]) }}" class="register-form">
            @csrf
            @if ($instance)
                <input type="hidden" name="instance_id" value="{{ $instance->id }}">
            @endif
            <div class="field">
                <label for="r-first">First name</label>
                <input id="r-first" type="text" name="firstname" required autocomplete="given-name" value="{{ old('firstname') }}"
                       @error('firstname') aria-describedby="e-first" aria-invalid="true" @enderror>
                @error('firstname')<p class="field-error" id="e-first">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="r-last">Last name</label>
                <input id="r-last" type="text" name="lastname" required autocomplete="family-name" value="{{ old('lastname') }}"
                       @error('lastname') aria-describedby="e-last" aria-invalid="true" @enderror>
                @error('lastname')<p class="field-error" id="e-last">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="r-email">Email</label>
                <input id="r-email" type="email" name="email" required autocomplete="email" value="{{ old('email') }}"
                       @error('email') aria-describedby="e-email" aria-invalid="true" @enderror>
                @error('email')<p class="field-error" id="e-email">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="r-phone">Phone <span class="muted">(optional)</span></label>
                <input id="r-phone" type="tel" name="phone" autocomplete="tel" value="{{ old('phone') }}">
            </div>
            <div class="field">
                <label for="r-attending">Number attending</label>
                <input id="r-attending" type="number" name="attending" min="1" max="20" value="{{ old('attending', 1) }}" required>
            </div>
            <div class="field">
                <label for="r-comments">Comments <span class="muted">(optional)</span></label>
                <textarea id="r-comments" name="comments" rows="3" maxlength="500">{{ old('comments') }}</textarea>
            </div>
            <button type="submit">{{ $isFull ? 'Join waitlist' : 'Register' }}</button>
        </form>
    @endif
</section>
