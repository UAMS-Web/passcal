<?php

declare(strict_types=1);

// Product names and the LiveWhale-compatible paths this command checks.
// cspell:ignore passcal cutover livewhale ical lwcw

use App\Models\Event;
use App\Models\Image;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * The passcal:cutover-check command: App\Console\Commands\CutoverCheck, with
 * the LiveWhale source database and every HTTP request replaced.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The passing flag's default: tested, but not a covered line.
 */
beforeEach(function (): void {
    fakeLiveWhale();
    Http::preventStrayRequests();
    $this->travelTo('2027-03-01 12:00:00');
});

/**
 * Fakes both sites. A null live list means the live site is unreachable, and a
 * string is sent as the body of its answer.
 *
 * @param  array<mixed>|string|null  $live
 * @param  array<int, mixed>  $ours  our item by event id, 'down' for no answer or 'error' for a 500
 * @param  array<string, int>  $statuses  local path => status, 0 for unreachable
 * @param  array<string, mixed>  $asked  each requested URL, with the timeout it was given
 */
function fakeSites(array|string|null $live = [], array $ours = [], array $statuses = [], array &$asked = [], int $liveStatus = 200): void
{
    Http::fake(function (Request $request, array $options) use ($live, $ours, $statuses, &$asked, $liveStatus) {
        $url = $request->url();
        $asked[$url] = $options['timeout'];

        if (str_ends_with($url, '/live/json/events/max/3')) {
            return $live === null ? throw new ConnectionException('down') : Http::response($live, $liveStatus);
        }

        if (preg_match('#/live/json/events/id/(\d+)$#', $url, $m)) {
            if (($ours[$m[1]] ?? null) === 'down') {
                throw new ConnectionException('down');
            }

            if (($ours[$m[1]] ?? null) === 'error') {
                return Http::response([['id' => (int) $m[1]]], 500);
            }

            return Http::response(isset($ours[$m[1]]) ? [$ours[$m[1]]] : []);
        }

        $status = $statuses[(string) parse_url($url, PHP_URL_PATH)] ?? 200;

        return $status === 0 ? throw new ConnectionException('down') : Http::response('', $status);
    });
}

/** A finished import run whose backup's newest change is the given date, and one imported event. */
function freshImport(string $changedAt = '2027-02-28 12:00:00'): void
{
    consoleEvent(['lw_id' => 1, 'a11y_status' => 'passed']);
    DB::table('import_runs')->insert(['started_at' => '2027-03-01 11:00:00', 'completed_at' => '2027-03-01 11:05:00', 'newest_change_at' => $changedAt]);
}

/**
 * A LiveWhale source database with one group and one event per change date,
 * holding what passcal:import-livewhale reads.
 *
 * @param  array<int, string>  $changed  change date by LiveWhale event id
 */
function fakeBackup(array $changed): void
{
    fakeLiveWhale();
    $schema = Schema::connection('livewhale');
    $lw = DB::connection('livewhale');

    foreach (['events', 'groups', 'users', 'widgets', 'tags', 'events_categories', 'images', 'events_registrations'] as $table) {
        $schema->drop($table);
    }

    $columns = [
        'groups' => ['fullname', 'fullname_public', 'directory', 'timezone', 'is_excluded'],
        'events' => [
            'eid', 'gid', 'title', 'summary', 'description', 'url', 'status', 'visibility', 'date_dt', 'date2_dt',
            'timezone', 'is_all_day', 'is_multi_day', 'location', 'cost', 'contact_info', 'is_online', 'online_type',
            'online_url', 'online_button_label', 'online_instructions', 'is_starred', 'is_canceled', 'has_registration',
            'registration_limit', 'registration_open', 'registration_close', 'has_wait_list', 'wait_list_limit',
            'date_created', 'last_modified',
        ],
        'users_settings' => ['name', 'value', 'uid'],
        'places' => ['is_preset'],
        'events_subscriptions' => ['status'],
        'slugs' => ['type', 'slug', 'pid'],
        'tags2any' => ['type', 'id1', 'id2'],
        'events_categories2any' => ['type', 'id1', 'id2'],
        'places2any' => ['type', 'id1', 'id2'],
        'images2any' => ['type', 'id1', 'id2'],
        'users' => [], 'widgets' => [], 'tags' => [], 'events_categories' => [], 'images' => [], 'events_registrations' => [],
    ];

    foreach ($columns as $table => $names) {
        $schema->create($table, function (Blueprint $blueprint) use ($names): void {
            $blueprint->id();

            foreach ($names as $name) {
                $blueprint->string($name)->nullable();
            }
        });
    }

    $lw->table('groups')->insert(['id' => 1, 'fullname' => 'G', 'directory' => 'https://old.test/g/']);

    foreach ($changed as $id => $date) {
        $lw->table('events')->insert([
            'id' => $id, 'gid' => 1, 'title' => "E{$id}", 'status' => 1, 'visibility' => 1, 'is_canceled' => 0,
            'date_dt' => '2027-03-05 18:00:00', 'date_created' => '2026-01-01 00:00:00', 'last_modified' => $date,
        ]);
    }
}

/**
 * Imports a backup holding the given events.
 *
 * @param  array<int, string>  $changed  change date by LiveWhale event id
 */
function importBackup(array $changed): void
{
    fakeBackup($changed);

    expect(runCommand('passcal:import-livewhale')[0])->toBe(0);
}

/** The freshness line of the cutover check. */
function freshnessLine(): string
{
    fakeSites();

    return runCommand('passcal:cutover-check')[1][0];
}

/** @param  array<string, mixed>  $attributes */
function upcoming(array $attributes, string $startsAt = '2027-03-01 12:00:00'): void
{
    consoleEvent($attributes)->instances()->create(['starts_at' => $startsAt]);
}

it('passes when every check passes', function (): void {
    freshImport();
    Image::create(['filename' => 'one', 'extension' => 'jpg']);
    $item = ['id' => 9, 'title' => 'T', 'date_utc' => '2027-03-02 10:00:00'];
    $asked = [];
    fakeSites(live: [$item], ours: [9 => $item], asked: $asked);
    $ok = "  \u{2713} ";

    expect(runCommand('passcal:cutover-check'))->toBe([0, [
        $ok."Import freshness: latest change in the last import's backup 2027-02-28 12:00:00",
        $ok.'A11y queue: 0 upcoming events failing checks',
        $ok.'A11y coverage: 0 upcoming events never audited',
        $ok.'Widget ids: all LiveWhale ids present',
        $ok.'Images: 1 not harvested',
        $ok.'Live parity: event 9 matches (fields + start time)',
        $ok.'Endpoint /live/json/events/max/1: HTTP 200',
        $ok.'Endpoint /live/ical/events/max/1: HTTP 200',
        $ok.'Endpoint /live/rss/events/max/1: HTTP 200',
        $ok.'Endpoint /livewhale/theme/core/scripts/lwcw.js: HTTP 200',
        '',
        'CUTOVER CHECK PASSED',
    ]]);

    expect($asked)->toBe([
        'https://calendar.uams.edu/live/json/events/max/3' => 15,
        url('/live/json/events/id/9') => 10,
        url('/live/json/events/max/1') => 10,
        url('/live/ical/events/max/1') => 10,
        url('/live/rss/events/max/1') => 10,
        url('/livewhale/theme/core/scripts/lwcw.js') => 10,
    ]);
});

it('fails each local check with its hint', function (): void {
    freshImport('2027-02-22 12:00:00');
    upcoming(['a11y_status' => 'failed']);
    upcoming(['a11y_status' => 'failed'], '2027-03-01 11:59:59');
    upcoming(['a11y_status' => 'legacy']);
    upcoming(['a11y_status' => 'unchecked']);
    upcoming(['a11y_status' => 'unchecked', 'a11y_report' => ['passed' => true]]);
    upcoming(['a11y_status' => 'legacy'], '2027-03-01 11:59:59');
    upcoming(['a11y_status' => 'passed']);
    DB::connection('livewhale')->table('widgets')->insert([['id' => 3], ['id' => 4], ['id' => 5]]);
    DB::table('widgets')->insert(['id' => 4, 'title' => 'W']);
    Image::create(['filename' => 'one', 'extension' => 'jpg']);
    Image::create(['filename' => 'two', 'extension' => 'jpg']);
    Image::create(['filename' => 'done', 'extension' => 'jpg', 'disk_path' => 'images/1/done.jpg']);
    Image::create(['extension' => 'jpg']);
    fakeSites(live: null, statuses: ['/live/ical/events/max/1' => 500, '/live/rss/events/max/1' => 0]);
    $ok = "  \u{2713} ";
    $no = "  \u{2717} ";
    $hint = "      \u{2192} ";

    expect(runCommand('passcal:cutover-check'))->toBe([1, [
        $no."Import freshness: latest change in the last import's backup 2027-02-22 12:00:00",
        $hint.'Re-export a LiveWhale backup and re-run passcal:import-livewhale before cutover.',
        $no.'A11y queue: 1 upcoming events failing checks',
        $hint.'Work the queue in /admin/events (filter A11y status = Failed).',
        $no.'A11y coverage: 2 upcoming events never audited',
        $hint.'Run passcal:a11y-audit --upcoming-only.',
        $no.'Widget ids: all LiveWhale ids present',
        $hint.'Missing: 3, 5',
        $no.'Images: 2 not harvested',
        $hint.'Run passcal:harvest-images while the live site is still up.',
        '~ Live parity: live site unreachable, skipped',
        $ok.'Endpoint /live/json/events/max/1: HTTP 200',
        $no.'Endpoint /live/ical/events/max/1: HTTP 500',
        $hint.'Fix before cutover.',
        $no.'Endpoint /live/rss/events/max/1: HTTP 0',
        $hint.'Fix before cutover.',
        $ok.'Endpoint /livewhale/theme/core/scripts/lwcw.js: HTTP 200',
        '',
        'CUTOVER CHECK: items need attention',
    ]]);
});

it('counts an import as fresh for under seven days', function (string $updatedAt, string $mark): void {
    freshImport($updatedAt);
    fakeSites();

    expect(runCommand('passcal:cutover-check')[1][0])->toStartWith("  {$mark} Import freshness");
})->with([
    'six and a half days' => ['2027-02-23 00:00:00', "\u{2713}"],
    'seven days' => ['2027-02-22 12:00:00', "\u{2717}"],
    'seven and a half days' => ['2027-02-22 00:00:00', "\u{2717}"],
]);

it('reports where the live feed and ours differ', function (): void {
    freshImport();
    $title = str_repeat('a', 40);
    fakeSites(
        live: [
            ['id' => 1, 'title' => $title, 'date_utc' => 'd'],
            ['id' => 2, 'title' => 'T', 'date_utc' => 'd', 'location' => 'x', 'url' => 'u'],
            ['id' => 3, 'title' => 'T', 'date_utc' => '2027-03-02'],
        ],
        ours: [
            2 => ['id' => 2, 'title' => 'T', 'date_utc' => 'd'],
            3 => ['id' => 3, 'title' => 'T', 'date_utc' => '2027-03-03'],
        ],
    );

    [$status, $lines] = runCommand('passcal:cutover-check', ['--live' => 'https://old.test/']);
    $no = "  \u{2717} ";
    $hint = "      \u{2192} ";

    expect($status)->toBe(1)->and(array_slice($lines, 5, 6))->toBe([
        $no.'Live parity: event 1 ("'.str_repeat('a', 30).'...") not found in PassCal',
        $hint."Data drift \u{2014} re-import from a fresh backup.",
        $no.'Live parity: event 2 matches (fields + start time)',
        $hint.'Missing fields: location, url',
        $no.'Live parity: event 3 matches (fields + start time)',
        $hint.'Start differs: ours=2027-03-03 live=2027-03-02',
    ]);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://old.test/live/json/events/max/3');
});

it('fails the freshness check when no import is on record', function (): void {
    consoleEvent(['lw_id' => 1]);
    fakeSites();

    [$status, $lines] = runCommand('passcal:cutover-check');

    expect($status)->toBe(1)->and(array_slice($lines, 0, 2))->toBe([
        "  \u{2717} Import freshness: no import on record",
        "      \u{2192} Re-export a LiveWhale backup and re-run passcal:import-livewhale before cutover.",
    ]);
});

it('dates an import by the newest change in its backup', function (): void {
    importBackup([7 => '2027-02-28 12:00:00', 8 => '2026-01-01 00:00:00']);

    expect(freshnessLine())->toBe("  \u{2713} Import freshness: latest change in the last import's backup 2027-02-28 12:00:00")
        ->and((array) DB::table('import_runs')->first(['started_at', 'completed_at']))
        ->toBe(['started_at' => '2027-03-01 12:00:00', 'completed_at' => '2027-03-01 12:00:00']);
});

it('keeps the date of an import after an edit here', function (): void {
    importBackup([7 => '2027-01-01 00:00:00']);

    Event::where('lw_id', 7)->firstOrFail()->update(['title' => 'Edited']);

    expect(freshnessLine())->toBe("  \u{2717} Import freshness: latest change in the last import's backup 2027-01-01 00:00:00");
});

it('fails after an older backup is imported over a newer one', function (): void {
    // Event 8 is only in the newer backup, so its recent date stays in PassCal.
    importBackup([7 => '2027-01-01 00:00:00', 8 => '2027-02-28 12:00:00']);
    importBackup([7 => '2027-01-01 00:00:00']);

    expect(Event::where('lw_id', 8)->exists())->toBeTrue()
        ->and(freshnessLine())->toBe("  \u{2717} Import freshness: latest change in the last import's backup 2027-01-01 00:00:00");
});

it('fails after an import that stops partway, whatever it wrote first', function (): void {
    importBackup([7 => '2027-02-28 12:00:00']);
    fakeBackup([7 => '2027-02-28 12:00:00', 8 => '2027-02-28 12:00:00']);
    // The registration archive is read after the events are written.
    Schema::connection('livewhale')->drop('events_registrations');

    expect(fn (): array => runCommand('passcal:import-livewhale'))->toThrow(QueryException::class)
        ->and(Event::where('lw_id', 8)->exists())->toBeTrue()
        ->and(freshnessLine())->toBe("  \u{2717} Import freshness: the import started 2027-03-01 12:00:00 did not finish");
});

it('records a --fresh import that stops while clearing the tables', function (): void {
    importBackup([7 => '2027-02-28 12:00:00']);

    // Clearing fails when one of the tables it empties is gone.
    Schema::drop('event_tag');

    expect(fn (): array => runCommand('passcal:import-livewhale', ['--fresh' => true]))->toThrow(QueryException::class)
        ->and(freshnessLine())->toBe("  \u{2717} Import freshness: the import started 2027-03-01 12:00:00 did not finish");
});

it('does not date an import by a change later than now', function (array $changed, string $line): void {
    /** @var array<int, string> $changed */
    importBackup($changed);

    expect(freshnessLine())->toBe($line);
})->with([
    'beside an old change' => [[7 => '2027-01-01 00:00:00', 8 => '2028-01-01 00:00:00'], "  \u{2717} Import freshness: latest change in the last import's backup 2027-01-01 00:00:00"],
    'one second ahead' => [[7 => '2027-03-01 12:00:01'], "  \u{2717} Import freshness: the last import read no change date"],
    'at the time of the import' => [[7 => '2027-03-01 12:00:00'], "  \u{2713} Import freshness: latest change in the last import's backup 2027-03-01 12:00:00"],
]);

it('reports a live answer that is not a list of events and goes on', function (array|string $body, int $status): void {
    freshImport();
    fakeSites(live: $body, liveStatus: $status);

    [$exit, $lines] = runCommand('passcal:cutover-check');

    expect($exit)->toBe(1)->and(array_slice($lines, 5))->toBe([
        "  \u{2717} Live parity: no events to compare in the live site's answer (HTTP {$status})",
        "      \u{2192} Check --live and the live site, then run this again.",
        "  \u{2713} Endpoint /live/json/events/max/1: HTTP 200",
        "  \u{2713} Endpoint /live/ical/events/max/1: HTTP 200",
        "  \u{2713} Endpoint /live/rss/events/max/1: HTTP 200",
        "  \u{2713} Endpoint /livewhale/theme/core/scripts/lwcw.js: HTTP 200",
        '',
        'CUTOVER CHECK: items need attention',
    ]);
})->with([
    'an HTML error page' => ['<html>Service Unavailable</html>', 503],
    'an HTML page with a 200' => ['<html>Sign in</html>', 200],
    'a bare JSON value' => ['"ok"', 200],
    'a JSON object' => [['error' => 'nope'], 200],
    'an object of events' => [['a' => ['id' => 1, 'title' => 'T', 'date_utc' => 'd']], 200],
    'a list of strings' => [['nope'], 200],
    'an entry with no id' => [[['title' => 'T', 'date_utc' => 'd']], 200],
    'an entry with no title' => [[['id' => 1, 'date_utc' => 'd']], 200],
    'an entry with no start' => [[['id' => 1, 'title' => 'T']], 200],
    'a later entry that is broken' => [[['id' => 1, 'title' => 'T', 'date_utc' => 'd'], ['id' => [1], 'title' => 'T', 'date_utc' => 'd']], 200],
    'an entry whose title is not a value' => [[['id' => 1, 'title' => ['T'], 'date_utc' => 'd']], 200],
    'an entry whose start is not a value' => [[['id' => 1, 'title' => 'T', 'date_utc' => ['d']]], 200],
    'an empty list' => [[], 200],
    'an empty object' => ['{}', 200],
    'a list sent with an error status' => [[['id' => 1, 'title' => 'T', 'date_utc' => 'd']], 500],
]);

it('reports an event PassCal does not answer for and goes on to the next', function (string $failure): void {
    freshImport();
    $item = ['id' => 2, 'title' => 'T', 'date_utc' => 'd'];
    fakeSites(live: [['id' => 1, 'title' => 'T', 'date_utc' => 'd'], $item], ours: [1 => $failure, 2 => $item]);

    [$exit, $lines] = runCommand('passcal:cutover-check');

    expect($exit)->toBe(1)->and(array_slice($lines, 5, 3))->toBe([
        "  \u{2717} Live parity: PassCal did not answer for event 1",
        "      \u{2192} Fix before cutover.",
        "  \u{2713} Live parity: event 2 matches (fields + start time)",
    ]);
})->with(['down', 'error']);

it('reports an entry of ours that cannot be compared', function (mixed $ours, array $expected): void {
    freshImport();
    fakeSites(live: [['id' => 1, 'title' => 'T', 'date_utc' => 'd']], ours: [1 => $ours]);

    [$exit, $lines] = runCommand('passcal:cutover-check');

    expect($exit)->toBe(1)->and(array_slice($lines, 5, 2))->toBe($expected);
})->with([
    'no start' => [['id' => 1, 'title' => 'T'], [
        "  \u{2717} Live parity: event 1 matches (fields + start time)",
        "      \u{2192} Start differs: ours=none live=d",
    ]],
    'not an event' => [true, [
        "  \u{2717} Live parity: event 1 (\"T\") not found in PassCal",
        "      \u{2192} Data drift \u{2014} re-import from a fresh backup.",
    ]],
]);

it('names an entry of the live feed whose title is a number', function (): void {
    freshImport();
    fakeSites(live: [['id' => 1, 'title' => 123, 'date_utc' => 'd']], ours: [1 => true]);

    [$exit, $lines] = runCommand('passcal:cutover-check');

    expect($exit)->toBe(1)->and(array_slice($lines, 5, 2))->toBe([
        "  \u{2717} Live parity: event 1 (\"123\") not found in PassCal",
        "      \u{2192} Data drift \u{2014} re-import from a fresh backup.",
    ]);
});

it('shows console markup from the live site as text', function (): void {
    freshImport();
    fakeSites(live: [['id' => 1, 'title' => '<fg=foo>x</>', 'date_utc' => '<info>d</info>']], ours: [1 => ['id' => 1, 'title' => 'T', 'date_utc' => 'e']]);

    expect(runCommand('passcal:cutover-check')[1][6])->toBe("      \u{2192} Start differs: ours=e live=<info>d</info>");
});

it('shows a live title as written when PassCal lacks the event', function (): void {
    freshImport();
    fakeSites(live: [['id' => 1, 'title' => '<fg=foo>x</>', 'date_utc' => 'd']]);

    expect(runCommand('passcal:cutover-check')[1][5])->toBe("  \u{2717} Live parity: event 1 (\"<fg=foo>x</>\") not found in PassCal");
});
