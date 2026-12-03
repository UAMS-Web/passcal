<?php

declare(strict_types=1);

namespace Passcal\Statamic\Tags;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Statamic\Tags\Tags;

/**
 * {{ passcal:events }} — server-rendered PassCal events (PLAN §4c).
 *
 * Server-side fetch + cache means Statamic pages don't depend on client JS for
 * core content (the WCAG commitment), unlike the script-embed widget.
 *
 * Usage:
 *   {{ passcal:events group="Get Healthy UAMS" max="5" }}
 *     <a href="{{ url }}">{{ title }}</a> — {{ date }} {{ date_time }}
 *   {{ /passcal:events }}
 *
 * Params map to PassCal's feed filter grammar: group, tag, tag_mode, category,
 * audience, start_date, end_date, only_starred, search, max.
 */
class Passcal extends Tags
{
    private const array FILTER_PARAMS = [
        'group', 'tag', 'tag_mode', 'category', 'audience',
        'start_date', 'end_date', 'only_starred', 'search', 'max',
    ];

    public function events(): array
    {
        $segments = [];
        foreach (self::FILTER_PARAMS as $param) {
            if (filled($value = $this->params->get($param))) {
                $segments[] = rawurlencode($param).'/'.rawurlencode((string) $value);
            }
        }

        $url = rtrim(config('statamic-passcal.base_url'), '/')
            .'/live/json/events'.($segments !== [] ? '/'.implode('/', $segments) : '');

        $events = Cache::remember(
            'statamic-passcal:'.md5($url),
            (int) config('statamic-passcal.cache_ttl', 300),
            function () use ($url) {
                try {
                    return Http::timeout(10)->get($url)->throw()->json() ?? [];
                } catch (\Throwable) {
                    return []; // degrade to empty list, like the JS widget does
                }
            },
        );

        return ['events' => $events, 'no_results' => $events === []];
    }
}
