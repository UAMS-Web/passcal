<?php

declare(strict_types=1);

// cspell:ignore passcal jsmith zoommtg msteams meetup vbscript

use App\Console\Commands\ImportLiveWhale;
use App\Models\Event;
use App\Models\Group;
use App\Services\Sync\HtmlSanitizer;
use Illuminate\Support\Facades\DB;

/**
 * Imported LiveWhale content is sanitized on the way in, and
 * passcal:clean-imported-html cleans what was stored before that.
 */
const DIRTY_HTML = '<p onclick="a()">Hi</p><script>b()</script>';

const CLEAN_FIELDS = [
    'summary' => '<p>Hi</p>',
    'description' => '<p>Hi</p>',
    'contact_info' => '<p>Hi</p>',
    'online_instructions' => '<p>Hi</p>',
    'online_url' => null,
];

const DIRTY_FIELDS = [
    'summary' => DIRTY_HTML,
    'description' => DIRTY_HTML,
    'contact_info' => DIRTY_HTML,
    'online_instructions' => DIRTY_HTML,
    'online_url' => 'javascript:b()',
];

it('leaves a value that opens no tag as it is', function (?string $value): void {
    expect(app(HtmlSanitizer::class)->sanitizeMarkup($value))->toBe($value);
})->with([null, '', 'Pat & Sam', 'ages < 5', 'Call 479-751-3043']);

it('sanitizes a value that opens a tag', function (string $value, ?string $expected): void {
    expect(app(HtmlSanitizer::class)->sanitizeMarkup($value))->toBe($expected);
})->with([
    'handler and script' => [DIRTY_HTML, '<p>Hi</p>'],
    'capitals' => ['<IMG SRC=x ONERROR=b()>', '<img src="x">'],
    'only active content' => ['<script>b()</script>', null],
    'address beside markup' => ['<p>Smith <jsmith@uams.edu></p>', '<p>Smith &lt;jsmith@uams.edu&gt;</p>'],
    'address beside a script' => ['<jsmith@uams.edu><script>b()</script>', '&lt;jsmith@uams.edu&gt;'],
]);

it('keeps an address or link written in angle brackets', function (string $value, string $expected): void {
    expect(app(HtmlSanitizer::class)->sanitizeMarkup($value))->toBe($expected);
})->with([
    ['Smith <jsmith@uams.edu>, 501-555-1212', 'Smith &lt;jsmith@uams.edu&gt;, 501-555-1212'],
    ['See <https://uams.edu/x> now', 'See &lt;https://uams.edu/x&gt; now'],
    ['Write <MAILTO:jsmith@uams.edu>', 'Write &lt;MAILTO:jsmith@uams.edu&gt;'],
]);

it('drops only a link target that could run script', function (?string $url, ?string $expected): void {
    expect(app(HtmlSanitizer::class)->sanitizeLink($url))->toBe($expected);
})->with([
    [null, null],
    ['https://uams.edu/a', 'https://uams.edu/a'],
    ['mailto:a@uams.edu', 'mailto:a@uams.edu'],
    ['uams.zoom.us/j/1', 'uams.zoom.us/j/1'],
    ['uams.zoom.us:8443/j/1', 'uams.zoom.us:8443/j/1'],
    ['zoommtg://zoom.us/join?x=1', 'zoommtg://zoom.us/join?x=1'],
    ['msteams:/l/meetup-join/x', 'msteams:/l/meetup-join/x'],
    ['Meeting ID: 123 456', 'Meeting ID: 123 456'],
    ['javascript:b()', null],
    [' JavaScript:b()', null],
    ["java\tscript:b()", null],
    ['data:text/html,x', null],
    ['vbscript:b', null],
]);

it('sanitizes the fields as it imports an event', function (): void {
    $group = Group::create(['name' => 'G', 'slug' => 'g', 'timezone' => 'America/Chicago']);
    $command = app(ImportLiveWhale::class);
    new ReflectionProperty($command, 'groupMap')->setValue($command, [1 => $group->id]);

    $master = (object) [
        ...DIRTY_FIELDS,
        'id' => 7, 'eid' => null, 'gid' => 1, 'title' => 'T', 'url' => null, 'status' => 1, 'visibility' => 1,
        'date_dt' => '2027-01-05 18:00:00', 'date2_dt' => null, 'timezone' => 'America/Chicago',
        'is_all_day' => 0, 'is_multi_day' => 0, 'location' => null, 'cost' => null, 'is_online' => 1,
        'online_type' => null, 'online_button_label' => null, 'is_starred' => 0, 'has_registration' => 0,
        'registration_limit' => null, 'registration_open' => null, 'registration_close' => null,
        'has_wait_list' => 0, 'wait_list_limit' => null, 'date_created' => '2026-01-01 00:00:00',
        'last_modified' => '2026-01-02 00:00:00',
    ];
    $method = new ReflectionMethod($command, 'upsertEvent');
    $event = $method->invoke($command, $master, collect([(object) ['id' => 7, 'is_canceled' => 0]]), 'none', null, [], [], [], [], []);

    expect(stored(narrowTo($event, Event::class))->only(array_keys(CLEAN_FIELDS)))->toBe(CLEAN_FIELDS);
});

it('cleans stored events without moving their timestamp', function (): void {
    $dirty = consoleEvent(DIRTY_FIELDS);
    $plain = consoleEvent(['summary' => 'ages < 5', 'online_url' => 'https://uams.edu']);
    DB::table('events')->update(['updated_at' => '2026-01-02 00:00:00']);

    expect(runCommand('passcal:clean-imported-html', ['--dry-run' => true]))->toBe([0, [
        "  event {$dirty->id}: summary, description, contact_info, online_instructions, online_url",
        'Dry run: 1 event(s) would be cleaned.',
    ]]);
    expect(stored($dirty)->only(array_keys(DIRTY_FIELDS)))->toBe(DIRTY_FIELDS);

    expect(runCommand('passcal:clean-imported-html')[1])->toContain('1 event(s) cleaned.');

    expect(stored($dirty)->only(array_keys(CLEAN_FIELDS)))->toBe(CLEAN_FIELDS)
        ->and(stored($plain)->summary)->toBe('ages < 5')
        ->and(stored($plain)->online_url)->toBe('https://uams.edu')
        ->and(Event::pluck('updated_at')->map->toDateTimeString()->unique()->all())->toBe(['2026-01-02 00:00:00'])
        ->and(runCommand('passcal:clean-imported-html'))->toBe([0, ['0 event(s) cleaned.']]);
});
