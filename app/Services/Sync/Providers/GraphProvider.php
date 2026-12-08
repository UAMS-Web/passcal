<?php

declare(strict_types=1);

// cspell:ignore PASSCAL

namespace App\Services\Sync\Providers;

use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSyncProvider;
use App\Services\Sync\ExternalEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Microsoft Graph provider (PLAN §4d): syncs an Outlook/Exchange calendar via
 * /calendarView (server-side recurrence expansion over the window).
 *
 * Requires an Entra ID app registration with application-permission
 * Calendars.Read, scoped to opted-in mailboxes via an application access
 * policy. Configure via env: PASSCAL_GRAPH_TENANT_ID / _CLIENT_ID /
 * _CLIENT_SECRET. The linked calendar's `url` holds the mailbox address
 * (e.g. "dept-events@uams.edu"), `sync_state.calendar_id` optionally a
 * non-default calendar.
 *
 * @phpstan-type GraphEvent array{
 *     id: string,
 *     seriesMasterId?: string|null,
 *     subject?: string|null,
 *     body?: array{contentType?: string, content: string}|null,
 *     location?: array{displayName?: string|null}|null,
 *     webLink?: string|null,
 *     isAllDay?: bool,
 *     isCancelled?: bool,
 *     start: array{dateTime: string, timeZone?: string},
 *     end?: array{dateTime?: string, timeZone?: string}|null,
 *     onlineMeeting?: array{joinUrl?: string|null}|null,
 * }
 * @phpstan-type GraphPage array{value?: list<GraphEvent>, '@odata.nextLink'?: string|null}
 */
class GraphProvider implements CalendarSyncProvider
{
    private const string GRAPH = 'https://graph.microsoft.com/v1.0';

    public static function configured(): bool
    {
        return filled(config('passcal.graph.tenant_id'))
            && filled(config('passcal.graph.client_id'))
            && filled(config('passcal.graph.client_secret'));
    }

    public function fetch(LinkedCalendar $calendar, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $mailbox = $calendar->url;
        $base = self::GRAPH."/users/{$mailbox}";
        if ($calendarId = $calendar->sync_state['calendar_id'] ?? null) {
            $base .= "/calendars/{$calendarId}";
        }

        $events = [];
        $url = $base.'/calendarView';
        $query = [
            'startDateTime' => $from->toIso8601String(),
            'endDateTime' => $until->toIso8601String(),
            '$top' => 100,
            '$select' => 'id,seriesMasterId,subject,body,start,end,isAllDay,isCancelled,location,onlineMeeting,webLink,type',
        ];

        // Page through calendarView; occurrences arrive pre-expanded.
        $bySeries = [];
        do {
            $client = Http::withToken($this->token());
            // The fake client ignores the timeout, so no test can see its value.
            // @pest-mutate-ignore: RemoveMethodCall, DecrementInteger, IncrementInteger
            $client = $client->timeout(30);
            // The document is the Graph calendarView page the shape above describes.
            /** @var GraphPage $response */
            $response = $client
                // An empty query would replace the one the next link already carries.
                ->get($url, $query === [] ? null : $query)
                ->throw()
                ->json();
            foreach ($response['value'] ?? [] as $item) {
                $key = $item['seriesMasterId'] ?? $item['id'];
                $bySeries[$key][] = $item;
            }

            $url = $response['@odata.nextLink'] ?? null;
            $query = []; // nextLink already carries the query string
        } while ($url);

        foreach ($bySeries as $uid => $items) {
            $first = $items[0];
            $events[] = new ExternalEvent(
                uid: (string) $uid,
                title: trim($first['subject'] ?? '') ?: 'Untitled event',
                // Any default that is not html reads the same.
                // @pest-mutate-ignore: EmptyStringToNotEmpty
                descriptionHtml: ($first['body']['contentType'] ?? '') === 'html'
                    ? $first['body']['content']
                    : e($first['body']['content'] ?? ''),
                location: $first['location']['displayName'] ?? null,
                url: $first['webLink'] ?? null,
                allDay: (bool) ($first['isAllDay'] ?? false),
                timezone: config()->string('passcal.timezone', 'America/Chicago'),
                occurrences: array_map(fn (array $item): array => [
                    'start' => CarbonImmutable::parse($item['start']['dateTime'], $item['start']['timeZone'] ?? 'UTC')->utc(),
                    'end' => isset($item['end']['dateTime'])
                        ? CarbonImmutable::parse($item['end']['dateTime'], $item['end']['timeZone'] ?? 'UTC')->utc()
                        : null,
                    'canceled' => (bool) ($item['isCancelled'] ?? false),
                ], $items),
                onlineUrl: $first['onlineMeeting']['joinUrl'] ?? null,
            );
        }

        return $events;
    }

    /** Client-credentials token, cached until shortly before expiry. */
    private function token(): string
    {
        return Cache::remember('passcal.graph.token', 3000, function () {
            $tenant = config()->string('passcal.graph.tenant_id');

            // The document is the token response the shape below describes.
            /** @var array{access_token: string} $token */
            $token = Http::asForm()->post(
                "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token",
                [
                    'client_id' => config('passcal.graph.client_id'),
                    'client_secret' => config('passcal.graph.client_secret'),
                    'scope' => 'https://graph.microsoft.com/.default',
                    'grant_type' => 'client_credentials',
                ],
            )->throw()->json();

            return $token['access_token'];
        });
    }
}
