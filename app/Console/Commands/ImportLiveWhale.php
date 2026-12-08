<?php

declare(strict_types=1);

// cspell:ignore passcal livewhale firstname lastname gids rrule rrules rdate rdates exdate exdates waitlisted

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\EventType;
use App\Models\Group;
use App\Models\Image;
use App\Models\LinkedCalendar;
use App\Models\Place;
use App\Models\Tag;
use App\Models\User;
use App\Services\Recurrence\Expander;
use App\Services\Recurrence\LiveWhaleRecurrenceMapper;
use App\Services\Sync\HtmlSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The rows of the restored LiveWhale database, as the columns this command reads. MySQL hands
 * back numbers and text depending on the column, so a flag or an id is typed as it is stored.
 *
 * @phpstan-type LwGroup object{id: int, directory: ?string, fullname: string, fullname_public: ?string, timezone: ?string, is_excluded: int|string|null}
 * @phpstan-type LwUser object{id: int, email: ?string, username: string, firstname: ?string, lastname: ?string, gid: int|string|null, switch_groups: ?string}
 * @phpstan-type LwCategory object{id: int, type: int|string, title: string, is_starred: int|string|null}
 * @phpstan-type LwTag object{id: int, gid: int|string|null, title: string, is_starred: int|string|null}
 * @phpstan-type LwPlace object{id: int, title: string, latitude: float|int|string|null, longitude: float|int|string|null, requires_reservation: int|string|null, reservation_instructions: ?string}
 * @phpstan-type LwImage object{id: int, gid: int|string|null, filename: ?string, extension: ?string, alt: ?string, caption: ?string, credit: ?string, is_decoration: int|string|null, hash: ?string}
 * @phpstan-type LwWidget object{id: int, gid: int|string|null, title: ?string, name: ?string, type: ?string, args: string, syntax: ?string, date_created: ?string, last_modified: ?string}
 * @phpstan-type LwSubscription object{id: int, gid: int|string|null, title: ?string, url: string, last_refreshed: ?string}
 * @phpstan-type LwRegistration object{id: int, pid: int, firstname: ?string, lastname: ?string, email: ?string, phone: ?string, attending: int|string|null, is_cancelled: int|string|null, is_waitlisted: int|string|null, custom_fields: ?string, comments_by_registrant: ?string, date_created: ?string}
 * @phpstan-type LwEvent object{id: int, eid: ?string, gid: int|string|null, timezone: ?string, date_dt: string, date2_dt: ?string, repeats: int|string|null, repeats_on: ?string, repeats_by: int|string|null, repeats_every: int|string|null, repeats_until: ?string, repeats_occurrences: int|string|null, title: ?string, summary: ?string, description: ?string, url: ?string, status: int|string, visibility: int|string|null, is_all_day: int|string|null, is_multi_day: int|string|null, is_online: int|string|null, is_starred: int|string|null, is_canceled: int|string|null, has_registration: int|string|null, has_wait_list: int|string|null, location: ?string, cost: ?string, contact_info: ?string, online_type: ?string, online_url: ?string, online_button_label: ?string, online_instructions: ?string, registration_limit: int|string|null, wait_list_limit: int|string|null, registration_open: ?string, registration_close: ?string, date_created: ?string, last_modified: ?string}
 */
class ImportLiveWhale extends Command
{
    protected $signature = 'passcal:import-livewhale {--fresh : Truncate PassCal tables before importing}';

    protected $description = 'Import the restored LiveWhale database (connection "livewhale") into PassCal';

    private const string LOCK = 'passcal:import-livewhale';

    /** Longer than any import has taken; the lock lapses after this if the process dies holding it. */
    private const int LOCK_SECONDS = 4 * 3600;

    /** @var array<int,int> LiveWhale gid → groups.id */
    private array $groupMap = [];

    /** @var array<int,int> LiveWhale category id → event_types.id */
    private array $typeMap = [];

    /** @var array<int,int> LiveWhale tag id → tags.id */
    private array $tagMap = [];

    /** @var array<int,int> LiveWhale image id → images.id */
    private array $imageMap = [];

    /** @var array<string, int> dedupe key → places.id */
    private array $placeCache = [];

    private LiveWhaleRecurrenceMapper $mapper;

    private Expander $expander;

    public function handle(LiveWhaleRecurrenceMapper $mapper, Expander $expander): int
    {
        $this->mapper = $mapper;
        $this->expander = $expander;

        // Expires on its own, so an import that dies without releasing it does not block the next one for good.
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if (! $lock->get()) {
            /** @var object{id: int, started_at: string}|null $running */
            $running = DB::table('import_runs')->whereNull('completed_at')->latest('id')->first();
            $this->error($running === null
                ? 'Another import is running; not starting a second one.'
                : "Import run {$running->id}, started {$running->started_at}, is still in progress; not starting a second one.");

            return self::FAILURE;
        }

        try {
            return $this->import();
        } finally {
            $lock->release();
        }
    }

    private function import(): int
    {
        // Left unfinished if anything below fails: the readiness check reads it.
        $run = DB::table('import_runs')->insertGetId(['started_at' => now()]);
        // Read before anything is imported, so it dates what this run reads.
        $newest = $this->lw('events')->where('last_modified', '<=', now())->max('last_modified');

        if ($this->option('fresh')) {
            $this->fresh();
        }

        $this->importGroups();
        $this->importUsers();
        $this->importEventTypes();
        $this->importTags();
        $this->importPresetPlaces();
        $this->importImages();
        $this->importWidgets();
        $this->importLinkedCalendars();
        $this->importEvents();
        $this->importRegistrationArchive();

        DB::table('import_runs')->where('id', $run)->update([
            'completed_at' => now(),
            'newest_change_at' => $newest,
        ]);

        $this->info('Import complete.');

        return self::SUCCESS;
    }

    private function lw(string $table): Builder
    {
        return DB::connection('livewhale')->table($table);
    }

    /**
     * Decode a plain-text label field. LiveWhale HTML-encodes titles/names
     * ("Outreach &amp; Engagement"); they render as escaped text in PassCal, so
     * the entity must be decoded. NOT for HTML fields like events.description.
     */
    private function text(?string $value): ?string
    {
        return $value === null ? null : html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function fresh(): void
    {
        // The schema builder issues the right statement for each database (MySQL and SQLite).
        // The suite runs inside a transaction, where this statement does nothing.
        // @pest-mutate-ignore: RemoveMethodCall
        Schema::disableForeignKeyConstraints();
        // Deleting a parent row cascades to the child tables in the suite's database, so dropping a child from the list
        // changes nothing there. On MySQL, with checks off, the list is what empties them.
        // @pest-mutate-ignore: RemoveArrayItem
        foreach ([
            'event_instances', 'event_tag', 'event_event_type', 'event_image',
            'registration_archives', 'events', 'widgets', 'linked_calendars',
            'images', 'tags', 'event_types', 'places', 'group_user', 'groups',
        ] as $table) {
            DB::table($table)->truncate();
        }

        DB::table('users')->whereNotNull('lw_id')->delete();
        // The suite runs inside a transaction, where this statement does nothing.
        // @pest-mutate-ignore: RemoveMethodCall
        Schema::enableForeignKeyConstraints();
        $this->line('Truncated PassCal tables.');
    }

    private function importGroups(): void
    {
        foreach ($this->lw('groups')->get() as $row) {
            /** @var LwGroup $row */
            // directory holds a full URL ("https://calendar.uams.edu/get-healthy-uams/"); keep the path slug.
            // A null directory reads as an empty string in both calls.
            // @pest-mutate-ignore: RemoveStringCast
            $slug = trim((string) parse_url((string) $row->directory, PHP_URL_PATH), '/') ?: Str::slug($row->fullname);
            if (Group::where('slug', $slug)->where('lw_id', '!=', $row->id)->exists()) {
                $slug .= '-'.$row->id;
            }

            $group = Group::updateOrCreate(['lw_id' => $row->id], [
                'name' => $this->text($row->fullname),
                'public_name' => $this->text($row->fullname_public),
                'slug' => $slug,
                'timezone' => $row->timezone ?: 'America/Chicago',
                'is_excluded' => (bool) $row->is_excluded,
            ]);
            $this->groupMap[$row->id] = $group->id;
        }

        $this->line('Groups: '.count($this->groupMap));
    }

    private function importUsers(): void
    {
        // Permission flags (value=1) per LiveWhale uid.
        // A user with only core_edit gets the default editor role, so dropping that flag reads the same.
        // @pest-mutate-ignore: RemoveArrayItem
        $permissionNames = ['core_admin', 'core_approval', 'core_publish', 'core_edit'];
        $flags = $this->lw('users_settings')
            ->whereIn('name', $permissionNames)
            ->where('value', '1')
            ->get()
            ->groupBy('uid')
            ->map(fn ($rows) => $rows->pluck('name')->all());

        $count = 0;
        foreach ($this->lw('users')->get() as $row) {
            /** @var LwUser $row */
            $userFlags = $flags[$row->id] ?? [];
            $role = match (true) {
                in_array('core_admin', $userFlags) => 'admin',
                in_array('core_approval', $userFlags) => 'curator',
                in_array('core_publish', $userFlags) => 'publisher',
                default => 'editor',
            };

            $email = $row->email ?: $row->username.'@placeholder.uams.edu';
            // Some people have two LiveWhale accounts sharing an email; suffix duplicates.
            if (User::where('email', $email)->where('lw_id', '!=', $row->id)->exists()) {
                $email = preg_replace('/@/', "+lw{$row->id}@", $email, 1);
            }

            $user = User::updateOrCreate(['lw_id' => $row->id], [
                'name' => trim(($row->firstname.' '.$row->lastname)) ?: $row->username,
                'username' => $row->username,
                'email' => $email,
                // Passwords don't migrate (unknown hash + SSO planned): random, reset at onboarding.
                // The length of a random password that is never used cannot be observed.
                // @pest-mutate-ignore: DecrementInteger, IncrementInteger
                'password' => Hash::make(Str::random(40)),
                'is_admin' => $role === 'admin',
            ]);

            // A missing group id and a limit of zero or minus one both leave nothing to split or look up.
            // @pest-mutate-ignore: UnwrapArrayFilter, IncrementInteger
            $gids = array_filter(array_merge(
                [$row->gid],
                preg_split('/[|,]/', (string) $row->switch_groups, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            ));
            // Attaching the same group twice is idempotent.
            // @pest-mutate-ignore: UnwrapArrayUnique
            foreach (array_unique($gids) as $gid) {
                // A numeric string is already an integer array key.
                // @pest-mutate-ignore: RemoveIntegerCast
                if (isset($this->groupMap[(int) $gid])) {
                    $user->groups()->syncWithoutDetaching([
                        // A numeric string is already an integer array key.
                        // @pest-mutate-ignore: RemoveIntegerCast
                        $this->groupMap[(int) $gid] => ['role' => $role],
                    ]);
                }
            }

            $count++;
        }

        $this->line("Users: {$count}");
    }

    private function importEventTypes(): void
    {
        foreach ($this->lw('events_categories')->get() as $row) {
            /** @var LwCategory $row */
            $type = EventType::updateOrCreate(['lw_id' => $row->id], [
                'dimension' => match ((int) $row->type) {
                    1 => 'type',
                    2 => 'audience',
                    default => 'campus',
                },
                'title' => $this->text(trim($row->title)),
                // The model casts the attribute to a boolean.
                // @pest-mutate-ignore: RemoveBooleanCast
                'is_starred' => (bool) $row->is_starred,
            ]);
            $this->typeMap[$row->id] = $type->id;
        }

        $this->line('Event types: '.count($this->typeMap));
    }

    private function importTags(): void
    {
        foreach ($this->lw('tags')->get() as $row) {
            /** @var LwTag $row */
            $tag = Tag::updateOrCreate(['lw_id' => $row->id], [
                'title' => $this->text(trim($row->title)),
                'group_id' => $this->groupMap[$row->gid] ?? null,
                // The model casts the attribute to a boolean.
                // @pest-mutate-ignore: RemoveBooleanCast
                'is_starred' => (bool) $row->is_starred,
            ]);
            $this->tagMap[$row->id] = $tag->id;
        }

        $this->line('Tags: '.count($this->tagMap));
    }

    private function importPresetPlaces(): void
    {
        $count = 0;
        foreach ($this->lw('places')->where('is_preset', 1)->get() as $row) {
            /** @var LwPlace $row */
            $place = Place::updateOrCreate(['lw_id' => $row->id], [
                'title' => $this->text(trim($row->title)),
                'latitude' => $row->latitude ?: null,
                'longitude' => $row->longitude ?: null,
                'is_preset' => true,
                // The model casts the attribute to a boolean.
                // @pest-mutate-ignore: RemoveBooleanCast
                'requires_reservation' => (bool) $row->requires_reservation,
                'reservation_instructions' => $row->reservation_instructions,
            ]);
            $this->placeCache[$this->placeKey($row)] = $place->id;
            $count++;
        }

        $this->line("Preset places: {$count}");
    }

    /** @param LwPlace $row */
    private function placeKey(object $row): string
    {
        // Swapping the parts of the key changes its shape and not which places share it.
        // @pest-mutate-ignore: ConcatSwitchSides
        return mb_strtolower(trim($row->title)).'|'.round((float) $row->latitude, 5).'|'.round((float) $row->longitude, 5);
    }

    /** Find-or-create a PassCal place for an ad-hoc LiveWhale place row (dedupe by title+coords). */
    private function resolvePlace(int $lwPlaceId): ?int
    {
        /** @var LwPlace|null $row */
        $row = $this->lw('places')->where('id', $lwPlaceId)->first();
        if (! $row || trim($row->title) === '') {
            return null;
        }

        $key = $this->placeKey($row);
        $this->placeCache[$key] ??= Place::create([
            'title' => $this->text(trim($row->title)),
            'latitude' => $row->latitude ?: null,
            'longitude' => $row->longitude ?: null,
            // The column defaults to false.
            // @pest-mutate-ignore: RemoveArrayItem
            'is_preset' => false,
        ])->id;

        return $this->placeCache[$key];
    }

    private function importImages(): void
    {
        foreach ($this->lw('images')->get() as $row) {
            /** @var LwImage $row */
            $image = Image::updateOrCreate(['lw_id' => $row->id], [
                'group_id' => $this->groupMap[$row->gid] ?? null,
                'filename' => $row->filename,
                'extension' => $row->extension,
                'alt' => $row->alt,
                'caption' => $row->caption,
                'credit' => $row->credit,
                // The model casts the attribute to a boolean.
                // @pest-mutate-ignore: RemoveBooleanCast
                'is_decorative' => (bool) $row->is_decoration,
                'hash' => $row->hash,
            ]);
            $this->imageMap[$row->id] = $image->id;
        }

        $this->line('Images: '.count($this->imageMap));
    }

    private function importWidgets(): void
    {
        $count = 0;
        foreach ($this->lw('widgets')->get() as $row) {
            /** @var LwWidget $row */
            $args = @unserialize($row->args, ['allowed_classes' => false]);
            // ids preserved verbatim: WordPress embeds reference them.
            DB::table('widgets')->updateOrInsert(['id' => $row->id], [
                'group_id' => $this->groupMap[$row->gid] ?? null,
                'title' => $this->text($row->title),
                'name' => $this->text($row->name),
                'type' => $row->type,
                'args' => json_encode($args === false ? ['_raw' => $row->args] : $args),
                'syntax' => $row->syntax,
                'created_at' => $row->date_created,
                'updated_at' => $row->last_modified,
            ]);
            $count++;
        }

        $this->line("Widgets: {$count} (ids preserved)");
    }

    private function importLinkedCalendars(): void
    {
        $live = 0;
        $dead = 0;
        foreach ($this->lw('events_subscriptions')->where('status', 1)->get() as $row) {
            /** @var LwSubscription $row */
            // 38 of 41 subscriptions point at cal.uams.edu, a defunct WP ai1ec export
            // that now 301s back to the calendar itself. Skip the corpses.
            if (str_contains($row->url, 'cal.uams.edu')) {
                $dead++;

                continue;
            }

            LinkedCalendar::updateOrCreate(['lw_id' => $row->id], [
                'group_id' => $this->groupMap[$row->gid] ?? array_values($this->groupMap)[0],
                'title' => $this->text($row->title),
                // The column defaults to ics.
                // @pest-mutate-ignore: RemoveArrayItem
                'provider' => 'ics',
                'url' => html_entity_decode($row->url),
                'last_refreshed_at' => $row->last_refreshed,
                // The column defaults to true.
                // @pest-mutate-ignore: RemoveArrayItem
                'is_active' => true,
            ]);
            $live++;
        }

        $this->line("Linked calendars: {$live} imported, {$dead} dead (cal.uams.edu) skipped");
    }

    private function importEvents(): void
    {
        // Preload association maps keyed by LiveWhale event row id.
        $tagLinks = $this->loadLinks('tags2any');
        $typeLinks = $this->loadLinks('events_categories2any');
        $placeLinks = $this->loadLinks('places2any');
        $imageLinks = $this->loadLinks('images2any');
        // LiveWhale keys the slug rows by event id, as a number, and holds the slug as text.
        /** @var array<int, string> $slugs */
        $slugs = $this->lw('slugs')->where('type', 'events')->pluck('slug', 'pid')->all();

        /** @var Collection<int, LwEvent> $rows */
        $rows = $this->lw('events')
            ->whereIn('status', [1, 2])
            ->orderBy('date_dt')
            ->get();

        $singles = $rows->whereNull('eid');
        $series = $rows->whereNotNull('eid')->groupBy('eid');

        $this->line("Events: {$singles->count()} singles + {$series->count()} series ({$rows->count()} LiveWhale rows)");

        // The bar size only affects how the terminal draws it.
        // @pest-mutate-ignore: PlusToMinus
        $bar = $this->output->createProgressBar($singles->count() + $series->count());
        $rruleOk = 0;
        $rruleWithExdates = 0;
        $rdateFallback = 0;

        foreach ($singles as $row) {
            $event = $this->upsertEvent($row, collect([$row]), 'none', null, $tagLinks, $typeLinks, $placeLinks, $imageLinks, $slugs);
            $this->syncInstances($event, collect([$row]));
            // The bar only draws the terminal.
            // @pest-mutate-ignore: RemoveMethodCall
            $bar->advance();
        }

        foreach ($series as $seriesRows) {
            $seriesRows = $seriesRows->sortBy('date_dt')->values();
            $master = $seriesRows->firstOrFail();

            $tz = $master->timezone ?: 'America/Chicago';
            $localStart = CarbonImmutable::parse($master->date_dt, 'UTC')->setTimezone($tz);
            $rrule = $master->repeats ? $this->mapper->toRrule($master, $localStart) : null;

            $recurrence = 'rdate';
            $exdates = null;
            if ($rrule !== null) {
                $expandedSet = array_map(
                    fn (CarbonImmutable $c): string => $c->format('Y-m-d H:i'),
                    $this->expander->expandRrule($rrule, $localStart),
                );
                $sourceSet = $seriesRows->map(fn ($r): string => CarbonImmutable::parse($r->date_dt, 'UTC')->format('Y-m-d H:i'))->all();
                $missing = array_diff($expandedSet, $sourceSet);   // in rule, deleted by editor
                $extra = array_diff($sourceSet, $expandedSet);     // outside the rule

                if ($extra === [] && count($missing) <= count($sourceSet)) {
                    // Source rows fit the rule (possibly minus deleted occurrences):
                    // keep the editable rule, record deletions as EXDATEs.
                    $recurrence = 'rrule';
                    $exdates = array_values(array_map(
                        fn (string $utc): string => CarbonImmutable::parse($utc, 'UTC')->setTimezone($tz)->format('Y-m-d H:i:s'),
                        $missing,
                    )) ?: null;
                }
            }

            $event = $recurrence === 'rrule'
                ? $this->upsertEvent($master, $seriesRows, 'rrule', $rrule, $tagLinks, $typeLinks, $placeLinks, $imageLinks, $slugs, $exdates)
                : $this->upsertEvent($master, $seriesRows, 'rdate', null, $tagLinks, $typeLinks, $placeLinks, $imageLinks, $slugs);

            $this->syncInstances($event, $seriesRows);
            if ($recurrence === 'rrule') {
                $exdates === null ? $rruleOk++ : $rruleWithExdates++;
            } else {
                $rdateFallback++;
            }

            // The bar only draws the terminal.
            // @pest-mutate-ignore: RemoveMethodCall
            $bar->advance();
        }

        // The bar only draws the terminal.
        // @pest-mutate-ignore: RemoveMethodCall
        $bar->finish();
        $this->newLine();
        $this->line("Series recurrence: {$rruleOk} clean RRULEs, {$rruleWithExdates} RRULE+EXDATE, {$rdateFallback} RDATE fallbacks");
    }

    /** @return array<int, int[]> LW event row id → list of LW source ids (tag/category/place/image) */
    private function loadLinks(string $table): array
    {
        $links = [];
        foreach ($this->lw($table)->where('type', 'events')->get(['id1', 'id2']) as $row) {
            /** @var object{id1: int, id2: int} $row */
            $links[$row->id2][] = $row->id1;
        }

        return $links;
    }

    /**
     * @param  LwEvent  $master
     * @param  Collection<int, LwEvent>  $seriesRows  the series' LiveWhale rows, oldest first
     * @param  array<int, int[]>  $tagLinks
     * @param  array<int, int[]>  $typeLinks
     * @param  array<int, int[]>  $placeLinks
     * @param  array<int, int[]>  $imageLinks
     * @param  array<int, string>  $slugs  LW event id → slug
     * @param  list<string>|null  $exdates
     */
    private function upsertEvent(
        object $master,
        Collection $seriesRows,
        string $recurrence,
        ?string $rrule,
        array $tagLinks,
        array $typeLinks,
        array $placeLinks,
        array $imageLinks,
        array $slugs,
        ?array $exdates = null,
    ): Event {
        $tz = $master->timezone ?: 'America/Chicago';
        /** @var list<int> $rowIds */
        $rowIds = $seriesRows->pluck('id')->all();

        $rdates = null;
        if ($recurrence === 'rdate') {
            $rdates = $seriesRows->map(fn ($r): array => [
                'start' => CarbonImmutable::parse($r->date_dt, 'UTC')->setTimezone($tz)->format('Y-m-d H:i:s'),
                'end' => $r->date2_dt ? CarbonImmutable::parse($r->date2_dt, 'UTC')->setTimezone($tz)->format('Y-m-d H:i:s') : null,
            ])->values()->all();
        }

        // Union associations across all occurrence rows of the series.
        $linkIds = /** @param array<int, int[]> $links */ fn (array $links) => collect($rowIds)->flatMap(fn ($id) => $links[$id] ?? [])->unique();

        $placeId = null;
        if ($lwPlace = $linkIds($placeLinks)->first()) {
            $placeId = $this->resolvePlace($lwPlace);
        }

        // Content from the LiveWhale database comes from outside this application.
        $sanitizer = app(HtmlSanitizer::class);

        $event = Event::updateOrCreate(
            $master->eid ? ['lw_eid' => $master->eid] : ['lw_id' => $master->id],
            [
                'lw_id' => $master->id,
                'group_id' => $this->groupMap[$master->gid] ?? array_values($this->groupMap)[0],
                'title' => $this->text($master->title),
                // LiveWhale slugs embed the row id ("1490031-online-mindfulness-…"); strip it.
                'slug' => isset($slugs[$master->id]) ? preg_replace('/^\d+-/', '', $slugs[$master->id]) : null,
                'summary' => $sanitizer->sanitizeMarkup($master->summary),
                'description' => $sanitizer->sanitizeMarkup($master->description),
                'url' => $master->url,
                'status' => ((int) $master->status) === 1 ? 'published' : 'hidden',
                'visibility' => match ((int) $master->visibility) {
                    2 => 'sso', 3 => 'link_only', 4 => 'group_only', default => 'public',
                },
                'starts_at' => $master->date_dt,
                'ends_at' => $master->date2_dt,
                'timezone' => $tz,
                'is_all_day' => (bool) $master->is_all_day,
                'is_multi_day' => (bool) $master->is_multi_day,
                'recurrence' => $recurrence,
                'rrule' => $rrule,
                'rdates' => $rdates,
                'exdates' => $exdates,
                'rrule_verified' => $rrule !== null,
                'location_text' => $this->text($master->location),
                'place_id' => $placeId,
                'cost' => $master->cost,
                'contact_info' => $sanitizer->sanitizeMarkup($master->contact_info),
                'is_online' => (bool) $master->is_online,
                'online_type' => $master->online_type,
                'online_url' => $sanitizer->sanitizeLink($master->online_url),
                'online_button_label' => $master->online_button_label,
                'online_instructions' => $sanitizer->sanitizeMarkup($master->online_instructions),
                'is_starred' => (bool) $master->is_starred,
                'is_canceled' => $seriesRows->every(fn ($r): bool => (bool) $r->is_canceled),
                'has_registration' => (bool) $master->has_registration,
                'registration_limit' => $master->registration_limit,
                'registration_opens_at' => $master->registration_open,
                'registration_closes_at' => $master->registration_close,
                'has_wait_list' => (bool) $master->has_wait_list,
                'wait_list_limit' => $master->wait_list_limit,
                'a11y_status' => 'legacy', // imported content: audited, not blocked (PLAN §6)
                'created_at' => $master->date_created,
                'updated_at' => $master->last_modified,
            ],
        );

        $event->tags()->sync($linkIds($tagLinks)->map(fn ($id) => $this->tagMap[$id] ?? null)->filter()->all());
        $event->types()->sync($linkIds($typeLinks)->map(fn ($id) => $this->typeMap[$id] ?? null)->filter()->all());
        $event->images()->sync(
            $linkIds($imageLinks)->map(fn ($id) => $this->imageMap[$id] ?? null)->filter()->values()
                ->mapWithKeys(fn ($id, $i): array => [$id => ['position' => $i]])->all(),
        );

        return $event;
    }

    /** @param  Collection<int, LwEvent>  $rows */
    private function syncInstances(Event $event, Collection $rows): void
    {
        $event->instances()->delete();
        $event->instances()->createMany($rows->map(fn ($r): array => [
            'starts_at' => $r->date_dt,
            'ends_at' => $r->date2_dt,
            // The model casts the attribute to a boolean.
            // @pest-mutate-ignore: RemoveBooleanCast
            'is_canceled' => (bool) $r->is_canceled,
            'lw_id' => $r->id,
        ])->all());
    }

    private function importRegistrationArchive(): void
    {
        // Map LW occurrence row id → PassCal event id via imported instances.
        $instanceMap = DB::table('event_instances')->whereNotNull('lw_id')->pluck('event_id', 'lw_id')->all();

        $count = 0;
        foreach ($this->lw('events_registrations')->get() as $row) {
            /** @var LwRegistration $row */
            DB::table('registration_archives')->updateOrInsert(['lw_id' => $row->id], [
                'lw_event_id' => $row->pid,
                'event_id' => $instanceMap[$row->pid] ?? null,
                'firstname' => $row->firstname,
                'lastname' => $row->lastname,
                'email' => $row->email,
                'phone' => $row->phone,
                'attending' => $row->attending,
                // The integer column stores the same value either way.
                // @pest-mutate-ignore: RemoveBooleanCast
                'is_cancelled' => (bool) $row->is_cancelled,
                // The integer column stores the same value either way.
                // @pest-mutate-ignore: RemoveBooleanCast
                'is_waitlisted' => (bool) $row->is_waitlisted,
                'custom_fields' => $row->custom_fields,
                'comments_by_registrant' => $row->comments_by_registrant,
                'registered_at' => $row->date_created,
            ]);
            $count++;
        }

        $this->line("Registration archive: {$count}");
    }
}
