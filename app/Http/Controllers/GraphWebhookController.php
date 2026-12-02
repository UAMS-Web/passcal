<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSync;
use Illuminate\Http\Request;

/**
 * Microsoft Graph change-notification receiver (PLAN §4d): near-real-time
 * Outlook→PassCal updates. Subscriptions are created against this endpoint
 * with a clientState secret; notifications trigger a resync of the matching
 * linked calendar.
 */
class GraphWebhookController extends Controller
{
    public function __invoke(Request $request, CalendarSync $sync)
    {
        // Subscription handshake: echo validationToken as text/plain.
        if ($token = $request->query('validationToken')) {
            return response($token, 200, ['Content-Type' => 'text/plain']);
        }

        $secret = config('passcal.graph.webhook_secret');

        foreach ($request->json('value', []) as $notification) {
            if ($secret && ($notification['clientState'] ?? null) !== $secret) {
                continue; // not ours
            }

            $calendar = LinkedCalendar::where('provider', 'microsoft_graph')
                ->where('sync_state->subscription_id', $notification['subscriptionId'] ?? '')
                ->first();

            $calendar?->is_active && dispatch(fn (): array => $sync->sync($calendar))->afterResponse();
        }

        return response()->noContent(202);
    }
}
