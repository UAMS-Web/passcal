<?php

declare(strict_types=1);

// cspell:ignore firstname lastname

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;
use App\Services\Registration\EventFullException;
use App\Services\Registration\RegistrationClosedException;
use App\Services\Registration\RegistrationService;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RegistrationController extends Controller
{
    public function store(Request $request, Group $group, Event $event, RegistrationService $service): RedirectResponse
    {
        abort_unless($event->group_id === $group->id, 404);

        /** @var array{firstname: string, lastname: string, email: string, phone?: string|null, attending: int, comments?: string|null, instance_id?: int|null} $data */
        $data = $request->validate([
            'firstname' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'attending' => ['required', 'integer', 'min:1', 'max:20'],
            'comments' => ['nullable', 'string', 'max:500'],
            'instance_id' => ['nullable', 'integer'],
        ]);

        $instance = $event->instances()->whereKey($data['instance_id'] ?? null)->first();
        unset($data['instance_id']);

        $data['attending'] = $request->integer('attending');

        try {
            $registration = $service->register($event, $instance, $data);
        } catch (RegistrationClosedException|EventFullException $e) {
            return back()->withInput()->withErrors(['registration' => $e->getMessage()]);
        }

        return back()->with('registration_status', $registration->status);
    }

    public function cancel(string $token, RegistrationService $service): Factory|View
    {
        $registration = Registration::where('cancel_token', $token)->firstOrFail();
        $service->cancel($registration);

        return view('calendar.registration-cancelled', ['registration' => $registration]);
    }
}
