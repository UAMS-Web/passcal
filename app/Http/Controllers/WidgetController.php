<?php

declare(strict_types=1);

// cspell:ignore lwcw livewhale

namespace App\Http\Controllers;

use App\Models\Widget;
use App\Services\Feeds\FeedQuery;
use App\Services\Feeds\V1EventSerializer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * lwcw-compatible embeddable widget (PLAN §4b).
 *
 * The public contract is LiveWhale's embed snippet, which the UAMS WordPress
 * theme already emits:
 *
 *   <div class="lwcw" data-options="id=540&format=html"></div>
 *   <script id="lw_lwcw" src="…/livewhale/theme/core/scripts/lwcw.js"></script>
 *
 * Saved widget ids were imported verbatim from LiveWhale, so existing embeds
 * resolve unchanged. Markup uses LiveWhale's lw_* class names so host-page CSS
 * (e.g. uams-2020's .lw_events_* rules) keeps applying.
 */
class WidgetController extends Controller
{
    public function __construct(
        private readonly FeedQuery $feedQuery,
        private readonly V1EventSerializer $serializer,
    ) {}

    public function script(): ResponseFactory|Response
    {
        $js = view('widgets.lwcw-js', ['endpoint' => url('/live/widget/render')])->render();

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function render(Request $request): ResponseFactory|Response
    {
        $options = $request->query();

        // Saved widget settings form the base; inline data-options override.
        if ($id = $request->query('id')) {
            $widget = Widget::query()->whereKey($id)->first();
            if ($widget) {
                $options = array_merge((array) $widget->args, $options);
            }
        }

        // Saved widget settings and inline options are text or numbers; nothing nested reaches the filter grammar.
        /** @var array<string, scalar|null> $filterOptions */
        $filterOptions = $options;

        $instances = $this->feedQuery->build($this->optionsToFilterPath($filterOptions))->get();

        // Group by local calendar day, LiveWhale-style.
        $days = $instances->groupBy(
            fn ($i): string => CarbonImmutable::parse($i->starts_at, 'UTC')->setTimezone($i->event->timezone)->format('Y-m-d'),
        );

        $html = view('widgets.events', [
            'days' => $days,
            'header' => $options['header'] ?? null,
            'serializer' => $this->serializer,
        ])->render();

        return response($html, 200, [
            // The framework sends the same type for a string body, so the header is explicit but not observable.
            // @pest-mutate-ignore: RemoveArrayItem
            'Content-Type' => 'text/html; charset=UTF-8',
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * Translate widget args (saved or inline) into the feed filter grammar.
     *
     * @param  array<string, scalar|null>  $options
     */
    private function optionsToFilterPath(array $options): string
    {
        $segments = [];
        $push = function (string $key, string $value) use (&$segments): void {
            $segments[] = rawurlencode($key).'/'.rawurlencode($value);
        };

        foreach (['group', 'category', 'start_date', 'end_date', 'tag_mode', 'search'] as $key) {
            if (! empty($options[$key])) {
                $push($key, (string) $options[$key]);
            }
        }

        // LiveWhale widget tags use | as OR within a single arg.
        if (! empty($options['tag'])) {
            // A limit of 0 splits without limit, as -1 does.
            // @pest-mutate-ignore: IncrementInteger
            $tags = preg_split('/\|/', (string) $options['tag'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($tags as $tag) {
                $push('tag', trim($tag));
            }

            // One tag reads the same either way, so the mode is set whenever none was given.
            if (empty($options['tag_mode'])) {
                $push('tag_mode', 'any');
            }
        }

        if (! empty($options['max_days'])) {
            $push('end_date', sprintf('+%d days', $options['max_days']));
        }

        if (! empty($options['only_starred'])) {
            $push('only_starred', 'true');
        }

        $push('max', (string) (int) ($options['max'] ?? 25));

        return implode('/', $segments);
    }
}
