<?php

declare(strict_types=1);

// cspell:ignore PASSCAL

namespace App\Http\Controllers;

use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSync;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Microsoft Graph change-notification receiver (PLAN §4d): near-real-time
 * Outlook→PassCal updates. Subscriptions are created against this endpoint
 * with a clientState secret; notifications trigger a resync of the matching
 * linked calendar.
 *
 * The clientState secret is the only thing that tells a Graph notification
 * from a forged one, so the endpoint answers 503 until
 * PASSCAL_GRAPH_WEBHOOK_SECRET is set.
 */
class GraphWebhookController extends Controller
{
    public function __invoke(Request $request, CalendarSync $sync): Response
    {
        $secret = config()->string('passcal.graph.webhook_secret', '');

        abort_if($secret === '', 503, 'Graph webhook secret is not configured.');

        // Subscription handshake: echo validationToken as text/plain.
        if ($token = $request->query('validationToken')) {
            return response($token, 200, ['Content-Type' => 'text/plain']);
        }

        foreach ($request->collect('value') as $notification) {
            $clientState = data_get($notification, 'clientState');

            if (! is_string($clientState) || ! hash_equals($secret, $clientState)) {
                continue; // not ours
            }

            $calendar = LinkedCalendar::where('provider', 'microsoft_graph')
                ->where('sync_state->subscription_id', data_get($notification, 'subscriptionId'))
                ->first();

            $calendar?->is_active && dispatch(fn (): array => $sync->sync($calendar))->afterResponse();
        }

        return response()->noContent(202);
    }
}
