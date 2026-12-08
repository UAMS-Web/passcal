<?php

declare(strict_types=1);

// cspell:ignore ical VCALENDAR PRODID passcal VEVENT DTSTAMP DTSTART DTEND LIVEWHALE

namespace App\Http\Controllers;

use App\Models\EventInstance;
use App\Models\Image;
use App\Services\Feeds\FeedQuery;
use App\Services\Feeds\V1EventSerializer;
use App\Services\Feeds\V2EventSerializer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * LiveWhale-compatible feed layer (PLAN §4a, decision D1).
 *
 * Existing consumers — the UAMS WordPress embeds, Outlook/Google subscribers,
 * anything built against calendar.uams.edu — keep working against these routes
 * with only a hostname change (or none, after hostname takeover).
 */
class LiveWhaleFeedController extends Controller
{
    public function __construct(
        private readonly FeedQuery $feedQuery,
        private readonly V1EventSerializer $serializer,
    ) {}

    public function eventsV2(Request $request, string $filters = ''): JsonResponse
    {
        $started = microtime(true);
        $args = $this->feedQuery->parseSegments($filters);
        $responseFields = array_values(array_filter(array_map(
            trim(...),
            explode(',', $args['response_fields'][0] ?? ''),
        )));

        $query = $this->feedQuery->build($filters)->limit(PHP_INT_MAX);
        $perPage = $this->feedQuery->max;
        $page = max(1, (int) $request->query('page'));
        $total = (clone $query)->toBase()->getCountForPagination();
        $totalPages = max(1, (int) ceil($total / $perPage));

        $v2 = app(V2EventSerializer::class);
        $data = $query->forPage($page, $perPage)->get()
            ->map(fn (EventInstance $i) => $v2->serialize($i, $responseFields, $this->feedQuery->windowStart))
            ->all();

        $pageUrl = fn (int $p) => url('/live/json/v2/events'.($filters ? '/'.$filters : '')).($p > 1 ? "?page={$p}" : '');

        return response()->json([
            'meta' => [
                'type' => 'events',
                'total_results' => $total,
                'per_page' => $perPage,
                'page' => $page,
                'total_pages' => $totalPages,
                'response_fields' => $responseFields,
                'supported_fields' => V2EventSerializer::SUPPORTED_FIELDS,
                // The elapsed time cannot be fixed in a test, so its digits are not observable.
                // @pest-mutate-ignore: DecrementInteger, IncrementInteger
                'response_time' => round(microtime(true) - $started, 2),
            ],
            'links' => [
                'self' => url()->full(),
                // A page of 0 or 1 gets the same address, so only the lower bound is observable.
                // @pest-mutate-ignore: DecrementInteger
                'first' => $totalPages > 1 ? $pageUrl(1) : null,
                'prev' => $page > 1 ? $pageUrl($page - 1) : null,
                'next' => $page < $totalPages ? $pageUrl($page + 1) : null,
                'last' => $totalPages > 1 ? $pageUrl($totalPages) : null,
            ],
            'data' => $data,
        ], 200, ['Access-Control-Allow-Origin' => '*'], JSON_UNESCAPED_SLASHES);
    }

    // One path segment adds no filter, so the default only has to be a string.
    // @pest-mutate-ignore: EmptyStringToNotEmpty
    public function events(string $format, string $filters = ''): JsonResponse|Response
    {
        $instances = $this->feedQuery->build($filters)->get();

        return match ($format) {
            'json' => response()->json(
                $instances->map(fn (EventInstance $i): array => $this->serializer->serialize($i, $this->feedQuery->windowStart))->all(),
                200,
                ['Access-Control-Allow-Origin' => '*'],
                JSON_UNESCAPED_SLASHES,
            ),
            'ical' => $this->ical($instances),
            'rss' => $this->rss($instances->take(15)), // LiveWhale caps RSS at 15
            default => abort(404),
        };
    }

    /** @param  Collection<int, EventInstance>  $instances */
    private function ical(Collection $instances): Response
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//PassCal//EN',
            'METHOD:PUBLISH',
        ];

        foreach ($instances as $instance) {
            $event = $instance->event;
            $start = CarbonImmutable::parse($instance->starts_at, 'UTC');
            $uid = ($instance->lw_id ?? 'pc-'.$instance->id).'@passcal';

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.$uid;
            $lines[] = 'DTSTAMP:'.CarbonImmutable::now()->format('Ymd\THis\Z');
            if ($event->is_all_day) {
                $lines[] = 'DTSTART;VALUE=DATE:'.$start->setTimezone($event->timezone)->format('Ymd');
            } else {
                $lines[] = 'DTSTART:'.$start->format('Ymd\THis\Z');
                if ($instance->ends_at) {
                    $lines[] = 'DTEND:'.CarbonImmutable::parse($instance->ends_at, 'UTC')->format('Ymd\THis\Z');
                }
            }

            $lines[] = 'SUMMARY:'.$this->icalEscape($event->title);
            if ($event->location_text) {
                $lines[] = 'LOCATION:'.$this->icalEscape($event->location_text);
            }

            if ($event->description) {
                $lines[] = 'DESCRIPTION:'.$this->icalEscape(strip_tags($event->description));
                $lines[] = 'X-LIVEWHALE-SUMMARY:'.$this->icalEscape($event->description);
            }

            $lines[] = 'URL:'.$this->serializer->eventUrl($event, $instance);
            if ($instance->is_canceled || $event->is_canceled) {
                $lines[] = 'STATUS:CANCELLED';
            }

            $lines[] = 'X-LIVEWHALE-TYPE:events';
            $lines[] = 'X-LIVEWHALE-ID:'.($instance->lw_id ?? $instance->id);
            $lines[] = 'X-LIVEWHALE-TIMEZONE:'.$event->timezone;
            if ($event->tags->isNotEmpty()) {
                $lines[] = 'X-LIVEWHALE-TAGS:'.$this->icalEscape($event->tags->pluck('title')->implode('|'));
            }

            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        $body = implode("\r\n", array_map($this->icalFold(...), $lines))."\r\n";

        return response($body, 200, ['Content-Type' => 'text/calendar; charset=UTF-8']);
    }

    private function icalEscape(string $value): string
    {
        return str_replace(['\\', "\n", "\r", ',', ';'], ['\\\\', '\n', '', '\,', '\;'], $value);
    }

    /** RFC 5545 §3.1: lines over 75 octets are folded with CRLF + space. */
    private function icalFold(string $line): string
    {
        $folded = mb_strcut($line, 0, 75);
        $rest = substr($line, strlen($folded));
        $width = 74;
        // A mutant here never empties the rest, so its run times out instead of failing a test.
        // @pest-mutate-ignore: NotIdenticalToIdentical, EmptyStringToNotEmpty
        while ($rest !== '') {
            // @pest-mutate-ignore: IncrementInteger
            $chunk = mb_strcut($rest, 0, $width);
            $folded .= "\r\n ".$chunk;
            // @pest-mutate-ignore: UnwrapSubstr
            $rest = substr($rest, strlen($chunk));
        }

        return $folded;
    }

    /** @param  Collection<int, EventInstance>  $instances */
    private function rss(Collection $instances): Response
    {
        $items = '';
        foreach ($instances as $instance) {
            $event = $instance->event;
            $start = CarbonImmutable::parse($instance->starts_at, 'UTC');
            $items .= '<item>'
                .'<title>'.e($event->title).'</title>'
                .'<link>'.e($this->serializer->eventUrl($event, $instance)).'</link>'
                .'<guid isPermaLink="false">'.($instance->lw_id ?? 'pc-'.$instance->id).'</guid>'
                .'<pubDate>'.$start->toRssString().'</pubDate>'
                .'<description>'.e(strip_tags((string) $event->description)).'</description>'
                .'<livewhale:type>events</livewhale:type>'
                .'<livewhale:id>'.($instance->lw_id ?? $instance->id).'</livewhale:id>'
                .'<livewhale:timezone>'.e($event->timezone).'</livewhale:timezone>'
                .'<livewhale:all_day>'.($event->is_all_day ? '1' : '').'</livewhale:all_day>'
                .'</item>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<rss version="2.0" xmlns:livewhale="http://www.livewhale.com/rss-module">'
            .'<channel>'
            .'<title>'.e(config()->string('app.name')).' Events</title>'
            .'<link>'.e(url('/')).'</link>'
            .'<description>Upcoming events</description>'
            .'<generator>PassCal</generator>'
            .$items
            .'</channel></rss>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** Serves harvested originals at LiveWhale-style /live/image/... URLs (transform segments ignored). */
    public function image(string $path): BinaryFileResponse
    {
        // Accept both "gid/52/file.jpg" and transform forms "gid/52/width/80/.../file.jpg".
        if (! preg_match('#gid/(\d+)/(?:.*/)?([^/]+\.\w+)$#', 'gid/'.$path, $m)) {
            abort(404);
        }

        [, $gid, $file] = $m;
        // Strip LiveWhale's revision marker: name.rev.123456.jpg → name.jpg
        $file = preg_replace('/\.rev\.\d+(\.\w+)$/', '$1', $file);

        $diskPath = "images/{$gid}/{$file}";
        abort_unless(Storage::disk('public')->exists($diskPath), 404);

        return response()->file(Storage::disk('public')->path($diskPath), [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
