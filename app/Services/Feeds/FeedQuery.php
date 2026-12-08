<?php

declare(strict_types=1);

// cspell:ignore passcal whereDoesntHave

namespace App\Services\Feeds;

use App\Models\EventInstance;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Parses LiveWhale's chainable feed-URL grammar into an EventInstance query.
 *
 *   /live/json/events/group/Get Healthy UAMS/tag/wellness/start_date/2026-06-01/max/50
 *
 * Supported segments (mirroring LiveWhale): group, exclude_group, tag, exclude_tag,
 * tag_mode (any|all), category (event type title), audience, campus, start_date,
 * end_date (absolute or relative like "-24 hours"), only_today, only_starred,
 * only_canceled, require_image, has_location, search, max, id.
 */
class FeedQuery
{
    // A test reads this initial value, but the mutation run reports no verdict for a property initializer.
    // @pest-mutate-ignore: DecrementInteger, IncrementInteger
    public int $max = 100;

    /** Start of the queried window — feeds clamp ongoing multi-day events to it. */
    public ?CarbonImmutable $windowStart = null;

    public const MAX_CAP = 1000;

    /** @return array<string, list<string>> */
    public function parseSegments(string $path): array
    {
        $parts = array_values(array_filter(explode('/', $path), fn ($p): bool => $p !== ''));
        $args = [];
        $counter = count($parts);
        for ($i = 0; $i + 1 < $counter; $i += 2) {
            $args[strtolower(urldecode($parts[$i]))][] = urldecode($parts[$i + 1]);
        }

        return $args;
    }

    /** @return Builder<EventInstance> */
    public function build(string $path): Builder
    {
        $args = $this->parseSegments($path);
        $one = fn (string $key) => isset($args[$key]) ? $args[$key][0] : null;
        $flag = fn (string $key): bool => filter_var($one($key) ?? 'false', FILTER_VALIDATE_BOOLEAN);

        $query = EventInstance::query()
            ->with(['event.group', 'event.place', 'event.tags', 'event.types', 'event.images'])
            ->whereHas('event', fn ($q) => $q->where('status', 'published')->where('visibility', 'public'))
            ->orderBy('starts_at');

        // Date window: defaults to "upcoming" like LiveWhale. Ongoing multi-day
        // events (started before the window, still running) stay included —
        // LiveWhale lists a June 1-30 event on June 12.
        $start = $this->parseDate($one('start_date'))
            ?? CarbonImmutable::now(config()->string('passcal.timezone', 'America/Chicago'))->startOfDay();
        $this->windowStart = $start;
        $query->where(fn (Builder $w): Builder => $w
            ->where('starts_at', '>=', $start->utc())
            ->orWhere(fn (Builder $ongoing): Builder => $ongoing
                ->where('starts_at', '<', $start->utc())
                ->where('ends_at', '>=', $start->utc())
                ->whereHas('event', fn ($e) => $e->where('is_multi_day', true))));
        if (($end = $this->parseDate($one('end_date'))) instanceof CarbonImmutable) {
            $query->where('starts_at', '<=', $end->endOfDay()->utc());
        }

        if ($flag('only_today')) {
            $query->where('starts_at', '<=', CarbonImmutable::now()->endOfDay()->utc());
        }

        foreach ($args['group'] ?? [] as $group) {
            $query->whereHas('event.group', fn ($q) => $q->where('name', $group)->orWhere('public_name', $group)->orWhere('slug', $group));
        }

        foreach ($args['exclude_group'] ?? [] as $group) {
            $query->whereDoesntHave('event.group', fn ($q) => $q->where('name', $group)->orWhere('public_name', $group));
        }

        $tags = $args['tag'] ?? [];
        if ($tags !== []) {
            if (($one('tag_mode') ?? 'all') === 'any') {
                $query->whereHas('event.tags', fn ($q) => $q->whereIn('title', $tags));
            } else {
                foreach ($tags as $tag) {
                    $query->whereHas('event.tags', fn ($q) => $q->where('title', $tag));
                }
            }
        }

        foreach ($args['exclude_tag'] ?? [] as $tag) {
            $query->whereDoesntHave('event.tags', fn ($q) => $q->where('title', $tag));
        }

        foreach (['category' => 'type', 'audience' => 'audience', 'campus' => 'campus'] as $segment => $dimension) {
            foreach ($args[$segment] ?? [] as $title) {
                $query->whereHas('event.types', fn ($q) => $q->where('dimension', $dimension)->where('title', $title));
            }
        }

        if ($flag('only_starred')) {
            $query->whereHas('event', fn ($q) => $q->where('is_starred', true));
        }

        if ($flag('only_canceled')) {
            $query->where('is_canceled', true);
        }

        if ($flag('require_image')) {
            $query->whereHas('event.images');
        }

        if ($flag('has_location')) {
            $query->whereHas('event', fn ($q) => $q->whereNotNull('place_id')->orWhereNotNull('location_text'));
        }

        if ($search = $one('search')) {
            $query->whereHas('event', fn ($q) => $q->where(
                fn ($w) => $w->where('title', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%"),
            ));
        }

        if ($id = $one('id')) {
            $query->where(fn ($w) => $w->where('lw_id', $id)->orWhere('id', $id));
        }

        $this->max = min((int) ($one('max') ?? 100) ?: 100, self::MAX_CAP);
        $query->limit($this->max);

        return $query;
    }

    private function parseDate(?string $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            // Handles absolute dates and LiveWhale's relative forms ("-24 hours", "+1 week").
            return CarbonImmutable::parse($value, config()->string('passcal.timezone', 'America/Chicago'));
        } catch (\Throwable) {
            return null;
        }
    }
}
