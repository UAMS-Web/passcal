<?php

/**
 * The LiveWhale importer end to end: App\Console\Commands\ImportLiveWhale, run
 * against an in-memory stand-in for the restored LiveWhale database.
 */

declare(strict_types=1);

// cspell:ignore passcal livewhale firstname lastname gids rrule rdate rdates exdates waitlisted fullname EXDATE

use App\Models\Event;
use App\Models\EventType;
use App\Models\Group;
use App\Models\Image;
use App\Models\LinkedCalendar;
use App\Models\Place;
use App\Models\Tag;
use App\Models\User;
use App\Models\Widget;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->travelTo('2027-03-10 12:00:00');
    config(['database.connections.livewhale' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('livewhale');
    $schema = Schema::connection('livewhale');

    $schema->create('groups', function (Blueprint $t): void {
        $t->integer('id');
        $t->string('fullname');
        $t->string('fullname_public')->nullable();
        $t->string('directory')->nullable();
        $t->string('timezone')->nullable();
        $t->integer('is_excluded')->default(0);
    });
    $schema->create('users', function (Blueprint $t): void {
        $t->integer('id');
        $t->string('username');
        $t->string('firstname')->nullable();
        $t->string('lastname')->nullable();
        $t->string('email')->nullable();
        $t->integer('gid')->nullable();
        $t->string('switch_groups')->nullable();
    });
    $schema->create('users_settings', function (Blueprint $t): void {
        $t->integer('uid');
        $t->string('name');
        $t->string('value');
    });
    $schema->create('events_categories', function (Blueprint $t): void {
        $t->integer('id');
        $t->string('title');
        $t->string('type');
        $t->integer('is_starred')->default(0);
    });
    $schema->create('tags', function (Blueprint $t): void {
        $t->integer('id');
        $t->string('title');
        $t->integer('gid')->nullable();
        $t->integer('is_starred')->default(0);
    });
    $schema->create('places', function (Blueprint $t): void {
        $t->integer('id');
        $t->string('title');
        $t->string('latitude')->nullable();
        $t->string('longitude')->nullable();
        $t->integer('is_preset')->default(0);
        $t->integer('requires_reservation')->default(0);
        $t->string('reservation_instructions')->nullable();
    });
    $schema->create('images', function (Blueprint $t): void {
        $t->integer('id');
        $t->integer('gid')->nullable();
        $t->string('filename')->nullable();
        $t->string('extension')->nullable();
        $t->string('alt')->nullable();
        $t->string('caption')->nullable();
        $t->string('credit')->nullable();
        $t->integer('is_decoration')->default(0);
        $t->string('hash')->nullable();
    });
    $schema->create('widgets', function (Blueprint $t): void {
        $t->integer('id');
        $t->integer('gid')->nullable();
        $t->string('title');
        $t->string('name')->nullable();
        $t->string('type')->default('events');
        $t->text('args')->nullable();
        $t->text('syntax')->nullable();
        $t->string('date_created')->nullable();
        $t->string('last_modified')->nullable();
    });
    $schema->create('events_subscriptions', function (Blueprint $t): void {
        $t->integer('id');
        $t->integer('status');
        $t->string('url');
        $t->integer('gid')->nullable();
        $t->string('title');
        $t->string('last_refreshed')->nullable();
    });
    foreach (['tags2any', 'events_categories2any', 'places2any', 'images2any'] as $table) {
        $schema->create($table, function (Blueprint $t): void {
            $t->integer('id1');
            $t->integer('id2');
            $t->string('type');
        });
    }
    $schema->create('slugs', function (Blueprint $t): void {
        $t->integer('pid');
        $t->string('type');
        $t->string('slug');
    });
    $schema->create('events', function (Blueprint $t): void {
        $t->integer('id');
        $t->string('status')->default('1');
        $t->string('eid')->nullable();
        $t->integer('gid')->nullable();
        $t->string('title')->default('Event');
        $t->text('summary')->nullable();
        $t->text('description')->nullable();
        $t->string('url')->nullable();
        $t->string('visibility')->default('1');
        $t->string('date_dt');
        $t->string('date2_dt')->nullable();
        $t->string('timezone')->nullable();
        $t->integer('is_all_day')->default(0);
        $t->integer('is_multi_day')->default(0);
        $t->integer('is_canceled')->default(0);
        $t->integer('repeats')->nullable();
        $t->string('repeats_on')->nullable();
        $t->integer('repeats_by')->nullable();
        $t->integer('repeats_every')->nullable();
        $t->string('repeats_until')->nullable();
        $t->integer('repeats_occurrences')->nullable();
        $t->string('location')->nullable();
        $t->string('cost')->nullable();
        $t->string('contact_info')->nullable();
        $t->integer('is_online')->default(0);
        $t->integer('online_type')->nullable();
        $t->string('online_url')->nullable();
        $t->string('online_button_label')->nullable();
        $t->text('online_instructions')->nullable();
        $t->integer('is_starred')->default(0);
        $t->integer('has_registration')->default(0);
        $t->integer('registration_limit')->nullable();
        $t->string('registration_open')->nullable();
        $t->string('registration_close')->nullable();
        $t->integer('has_wait_list')->default(0);
        $t->integer('wait_list_limit')->nullable();
        $t->string('date_created')->nullable();
        $t->string('last_modified')->nullable();
    });
    $schema->create('events_registrations', function (Blueprint $t): void {
        $t->integer('id');
        $t->integer('pid');
        $t->string('firstname')->nullable();
        $t->string('lastname')->nullable();
        $t->string('email')->nullable();
        $t->string('phone')->nullable();
        $t->integer('attending')->nullable();
        $t->integer('is_cancelled')->default(0);
        $t->integer('is_waitlisted')->default(0);
        $t->text('custom_fields')->nullable();
        $t->string('comments_by_registrant')->nullable();
        $t->string('date_created')->nullable();
    });
});

/** @param array<string, mixed> $row */
function importerRow(string $table, array $row): void
{
    DB::connection('livewhale')->table($table)->insert($row);
}

function importerGroup(int $id = 1, string $zone = 'UTC'): void
{
    importerRow('groups', ['id' => $id, 'fullname' => "G{$id}", 'directory' => "https://calendar.uams.edu/g{$id}/", 'timezone' => $zone]);
}

/** @param array<string, mixed> $row */
function importerEvent(int $id, array $row = []): void
{
    importerRow('events', array_merge([
        'id' => $id, 'gid' => 1, 'date_dt' => '2027-03-12 18:00:00', 'date_created' => '2027-01-01 00:00:00', 'last_modified' => '2027-03-01 00:00:00',
    ], $row));
}

/** @return array{int, list<string>} */
function runImporter(bool $fresh = false): array
{
    $status = Artisan::call('passcal:import-livewhale', $fresh ? ['--fresh' => true] : []);

    return [$status, preg_split('/\r?\n/', rtrim(Artisan::output())) ?: []];
}

it('imports groups and keeps the path of the directory as the slug', function (): void {
    importerRow('groups', ['id' => 1, 'fullname' => 'Outreach &amp; Engagement', 'fullname_public' => 'Public &amp; Open', 'directory' => 'https://calendar.uams.edu/get-healthy-uams/', 'timezone' => 'America/New_York', 'is_excluded' => 1]);
    importerRow('groups', ['id' => 2, 'fullname' => 'No Directory', 'fullname_public' => null, 'directory' => null, 'timezone' => null]);

    [$status, $lines] = runImporter();
    $first = Group::where('lw_id', 1)->sole();
    $second = Group::where('lw_id', 2)->sole();

    expect($status)->toBe(0)
        ->and($lines)->toContain('Groups: 2')
        ->and($lines)->toContain('Import complete.')
        ->and($first->only(['name', 'public_name', 'slug', 'timezone', 'is_excluded']))->toBe([
            'name' => 'Outreach & Engagement', 'public_name' => 'Public & Open', 'slug' => 'get-healthy-uams', 'timezone' => 'America/New_York', 'is_excluded' => true,
        ])
        ->and($second->only(['name', 'public_name', 'slug', 'timezone', 'is_excluded']))->toBe([
            'name' => 'No Directory', 'public_name' => null, 'slug' => 'no-directory', 'timezone' => 'America/Chicago', 'is_excluded' => false,
        ]);
});

it('suffixes a slug another group already holds, and updates a group on a second run', function (): void {
    importerRow('groups', ['id' => 1, 'fullname' => 'One', 'directory' => 'https://calendar.uams.edu/same/']);
    importerRow('groups', ['id' => 2, 'fullname' => 'Two', 'directory' => 'https://calendar.uams.edu/same/']);
    runImporter();

    expect(Group::orderBy('lw_id')->pluck('slug')->all())->toBe(['same', 'same-2']);

    DB::connection('livewhale')->table('groups')->where('id', 1)->update(['fullname' => 'One renamed']);
    runImporter();

    expect(Group::count())->toBe(2)
        ->and(Group::where('lw_id', 1)->value('name'))->toBe('One renamed')
        ->and(Group::orderBy('lw_id')->pluck('slug')->all())->toBe(['same', 'same-2']);
});

it('imports users with a role from their permission flags and a membership in each group they may use', function (): void {
    foreach ([1, 2, 3] as $gid) {
        importerGroup($gid);
    }
    foreach ([[10, 'core_admin'], [11, 'core_approval'], [12, 'core_publish'], [13, 'core_edit'], [14, 'core_admin']] as [$uid, $flag]) {
        importerRow('users_settings', ['uid' => $uid, 'name' => $flag, 'value' => $uid === 14 ? '0' : '1']);
    }
    importerRow('users_settings', ['uid' => 13, 'name' => 'other_flag', 'value' => '1']);
    importerRow('users', ['id' => 10, 'username' => 'adm', 'firstname' => 'Ada', 'lastname' => 'Min', 'email' => 'ada@uams.test', 'gid' => 1, 'switch_groups' => '2|3']);
    importerRow('users', ['id' => 11, 'username' => 'cur', 'firstname' => 'Cy', 'lastname' => null, 'email' => 'cy@uams.test', 'gid' => 1, 'switch_groups' => '2,99']);
    importerRow('users', ['id' => 12, 'username' => 'pub', 'firstname' => null, 'lastname' => null, 'email' => null, 'gid' => 2, 'switch_groups' => null]);
    importerRow('users', ['id' => 13, 'username' => 'edt', 'firstname' => 'Ed', 'lastname' => 'It', 'email' => 'ed@uams.test', 'gid' => 3, 'switch_groups' => '3']);
    importerRow('users', ['id' => 14, 'username' => 'off', 'firstname' => 'Off', 'lastname' => 'Flag', 'email' => 'off@uams.test', 'gid' => 99, 'switch_groups' => null]);

    [, $lines] = runImporter();
    $roles = fn (int $lw): array => User::where('lw_id', $lw)->sole()->groups()
        ->pluck('group_user.role', 'groups.lw_id')->sortKeys()->all();

    expect($lines)->toContain('Users: 5')
        ->and(User::where('lw_id', 10)->sole()->only(['name', 'username', 'email', 'is_admin']))->toBe(['name' => 'Ada Min', 'username' => 'adm', 'email' => 'ada@uams.test', 'is_admin' => true])
        ->and($roles(10))->toBe([1 => 'admin', 2 => 'admin', 3 => 'admin'])
        ->and($roles(11))->toBe([1 => 'curator', 2 => 'curator'])
        ->and($roles(12))->toBe([2 => 'publisher'])
        ->and($roles(13))->toBe([3 => 'editor'])
        ->and($roles(14))->toBe([])
        ->and(User::where('lw_id', 11)->value('name'))->toBe('Cy')
        ->and(User::where('lw_id', 12)->sole()->only(['name', 'email', 'is_admin']))->toBe(['name' => 'pub', 'email' => 'pub@placeholder.uams.edu', 'is_admin' => false])
        ->and(User::where('lw_id', 14)->value('is_admin'))->toBeFalse();
});

it('gives each imported user a different random password', function (): void {
    importerRow('users', ['id' => 10, 'username' => 'a', 'email' => 'a@uams.test']);
    importerRow('users', ['id' => 11, 'username' => 'b', 'email' => 'b@uams.test']);
    runImporter();
    [$a, $b] = User::orderBy('lw_id')->pluck('password')->all();

    assert(is_string($a));

    expect($a)->not->toBe($b)
        ->and(Hash::info($a)['algoName'])->not->toBe('unknown');
});

it('suffixes the email of a second account that shares one', function (): void {
    importerRow('users', ['id' => 10, 'username' => 'a', 'email' => 'same@uams.test']);
    importerRow('users', ['id' => 11, 'username' => 'b', 'email' => 'same@uams.test']);
    runImporter();

    expect(User::orderBy('lw_id')->pluck('email')->all())->toBe(['same@uams.test', 'same+lw11@uams.test']);
});

it('imports event types by dimension, tags with their group, and decodes titles', function (): void {
    importerGroup();
    importerRow('events_categories', ['id' => 1, 'title' => '  Health &amp; Wellness ', 'type' => 1, 'is_starred' => 1]);
    importerRow('events_categories', ['id' => 2, 'title' => 'Staff', 'type' => 2]);
    importerRow('events_categories', ['id' => 3, 'title' => 'Main', 'type' => 3]);
    importerRow('events_categories', ['id' => 4, 'title' => 'Other', 'type' => 9]);
    importerRow('tags', ['id' => 1, 'title' => ' Sleep &amp; Rest ', 'gid' => 1, 'is_starred' => 1]);
    importerRow('tags', ['id' => 2, 'title' => 'Global', 'gid' => 99]);

    [, $lines] = runImporter();

    expect($lines)->toContain('Event types: 4')
        ->and($lines)->toContain('Tags: 2')
        ->and(EventType::orderBy('lw_id')->get()->map(fn ($t): array => [$t->dimension, $t->title, $t->is_starred])->all())->toBe([
            ['type', 'Health & Wellness', true], ['audience', 'Staff', false], ['campus', 'Main', false], ['campus', 'Other', false],
        ])
        ->and(Tag::orderBy('lw_id')->get()->map(fn ($t): array => [$t->title, $t->group_id === null ? null : Group::query()->whereKey($t->group_id)->firstOrFail()->lw_id, $t->is_starred])->all())->toBe([
            ['Sleep & Rest', 1, true], ['Global', null, false],
        ]);
});

it('imports only the preset places up front and reads blank coordinates as none', function (): void {
    importerRow('places', ['id' => 1, 'title' => ' Hall &amp; Annex ', 'latitude' => '34.7465', 'longitude' => '-92.2896', 'is_preset' => 1, 'requires_reservation' => 1, 'reservation_instructions' => 'Call ahead']);
    importerRow('places', ['id' => 2, 'title' => 'Blank', 'latitude' => '0', 'longitude' => '', 'is_preset' => 1]);
    importerRow('places', ['id' => 3, 'title' => 'Ad hoc', 'is_preset' => 0]);

    [, $lines] = runImporter();

    expect($lines)->toContain('Preset places: 2')
        ->and(Place::orderBy('lw_id')->get()->map(fn ($p): array => [$p->title, $p->latitude, $p->longitude, $p->is_preset, $p->requires_reservation, $p->reservation_instructions])->all())->toBe([
            ['Hall & Annex', 34.7465, -92.2896, true, true, 'Call ahead'], ['Blank', null, null, true, false, null],
        ]);
});

it('imports images with their group and flags', function (): void {
    importerGroup();
    importerRow('images', ['id' => 1, 'gid' => 1, 'filename' => 'pic', 'extension' => 'png', 'alt' => 'A pic', 'caption' => 'Cap', 'credit' => 'Me', 'is_decoration' => 1, 'hash' => 'abc']);
    importerRow('images', ['id' => 2, 'gid' => 99, 'filename' => 'two', 'extension' => 'jpg']);

    [, $lines] = runImporter();

    expect($lines)->toContain('Images: 2')
        ->and(Image::orderBy('lw_id')->get()->map(fn ($i): array => [$i->filename, $i->extension, $i->alt, $i->caption, $i->credit, $i->is_decorative, $i->hash, $i->group_id === null ? null : Group::query()->whereKey($i->group_id)->firstOrFail()->lw_id])->all())->toBe([
            ['pic', 'png', 'A pic', 'Cap', 'Me', true, 'abc', 1], ['two', 'jpg', null, null, null, false, null, null],
        ]);
});

it('keeps widget ids and decodes saved settings, or keeps the raw text when it cannot', function (): void {
    importerGroup();
    importerRow('widgets', ['id' => 55, 'gid' => 1, 'title' => 'Up &amp; Coming', 'name' => 'Up &amp; Name', 'type' => 'events', 'args' => serialize(['max' => '5', 'tag' => 'a']), 'syntax' => '<xml/>', 'date_created' => '2026-01-01 00:00:00', 'last_modified' => '2026-02-01 00:00:00']);
    importerRow('widgets', ['id' => 56, 'gid' => 99, 'title' => 'Broken', 'args' => 'not serialized']);

    [, $lines] = runImporter();
    /** @var object{title: string, name: string, type: string, syntax: string, created_at: string, updated_at: string, group_id: int|null, args: string} $first */
    $first = DB::table('widgets')->where('id', 55)->firstOrFail();
    /** @var object{title: string, name: string, type: string, syntax: string, created_at: string, updated_at: string, group_id: int|null, args: string} $second */
    $second = DB::table('widgets')->where('id', 56)->firstOrFail();

    expect($lines)->toContain('Widgets: 2 (ids preserved)')
        ->and([$first->title, $first->name, $first->type, $first->syntax, $first->created_at, $first->updated_at])->toBe(['Up & Coming', 'Up & Name', 'events', '<xml/>', '2026-01-01 00:00:00', '2026-02-01 00:00:00'])
        ->and(json_decode($first->args, true))->toBe(['max' => '5', 'tag' => 'a'])
        ->and(Group::where('id', $first->group_id)->value('lw_id'))->toBe(1)
        ->and($second->group_id)->toBeNull()
        ->and(json_decode($second->args, true))->toBe(['_raw' => 'not serialized']);
});

it('imports live subscriptions as linked calendars and skips the defunct host', function (): void {
    importerGroup();
    importerRow('events_subscriptions', ['id' => 1, 'status' => 1, 'url' => 'https://feeds.test/a.ics?x=1&amp;y=2', 'gid' => 1, 'title' => 'Feed &amp; One', 'last_refreshed' => '2027-02-01 00:00:00']);
    importerRow('events_subscriptions', ['id' => 2, 'status' => 1, 'url' => 'https://cal.uams.edu/export', 'gid' => 1, 'title' => 'Dead']);
    importerRow('events_subscriptions', ['id' => 3, 'status' => 0, 'url' => 'https://feeds.test/off.ics', 'gid' => 1, 'title' => 'Off']);
    importerRow('events_subscriptions', ['id' => 4, 'status' => 1, 'url' => 'https://feeds.test/b.ics', 'gid' => 99, 'title' => 'No group']);

    [, $lines] = runImporter();
    $calendars = LinkedCalendar::orderBy('lw_id')->get();

    expect($lines)->toContain('Linked calendars: 2 imported, 1 dead (cal.uams.edu) skipped')
        ->and($calendars->map(fn ($c): array => [$c->title, $c->provider, $c->url, $c->is_active, $c->last_refreshed_at?->toDateTimeString()])->all())->toBe([
            ['Feed & One', 'ics', 'https://feeds.test/a.ics?x=1&y=2', true, '2027-02-01 00:00:00'],
            ['No group', 'ics', 'https://feeds.test/b.ics', true, null],
        ])
        ->and(present($calendars[1])->group_id)->toBe(Group::orderBy('id')->value('id'));
});

it('imports a single event with everything it carries', function (): void {
    importerGroup(1, 'America/Chicago');
    importerEvent(500, [
        'title' => 'Talk &amp; Tea', 'summary' => 'Sum', 'description' => '<p>Body &amp; more</p>', 'url' => 'https://uams.test/x', 'visibility' => 3,
        'date_dt' => '2027-03-12 18:00:00', 'date2_dt' => '2027-03-12 19:30:00', 'timezone' => 'America/New_York', 'is_all_day' => 1, 'is_multi_day' => 1,
        'location' => 'Room &amp; Hall', 'cost' => 'Free', 'contact_info' => '<p>Call</p>', 'is_online' => 1, 'online_type' => 2, 'online_url' => 'https://meet.test',
        'online_button_label' => 'Join', 'online_instructions' => 'Mute', 'is_starred' => 1, 'has_registration' => 1, 'registration_limit' => 40,
        'registration_open' => '2027-03-01 00:00:00', 'registration_close' => '2027-03-11 00:00:00', 'has_wait_list' => 1, 'wait_list_limit' => 5,
        'is_canceled' => 1, 'date_created' => '2027-01-01 08:00:00', 'last_modified' => '2027-03-01 09:00:00',
    ]);

    [, $lines] = runImporter();
    $event = Event::sole();

    expect($lines)->toContain('Events: 1 singles + 0 series (1 LiveWhale rows)')
        ->and($lines)->toContain('Series recurrence: 0 clean RRULEs, 0 RRULE+EXDATE, 0 RDATE fallbacks')
        ->and($event->only([
            'lw_id', 'title', 'summary', 'description', 'url', 'status', 'visibility', 'timezone', 'is_all_day', 'is_multi_day', 'recurrence', 'rrule', 'rdates',
            'exdates', 'rrule_verified', 'location_text', 'place_id', 'cost', 'contact_info', 'is_online', 'online_type', 'online_url', 'online_button_label',
            'online_instructions', 'is_starred', 'is_canceled', 'has_registration', 'registration_limit', 'has_wait_list', 'wait_list_limit', 'a11y_status', 'slug',
        ]))->toBe([
            'lw_id' => 500, 'title' => 'Talk & Tea', 'summary' => 'Sum', 'description' => '<p>Body &amp; more</p>', 'url' => 'https://uams.test/x',
            'status' => 'published', 'visibility' => 'link_only', 'timezone' => 'America/New_York', 'is_all_day' => true, 'is_multi_day' => true,
            'recurrence' => 'none', 'rrule' => null, 'rdates' => null, 'exdates' => null, 'rrule_verified' => false, 'location_text' => 'Room & Hall',
            'place_id' => null, 'cost' => 'Free', 'contact_info' => '<p>Call</p>', 'is_online' => true, 'online_type' => 2, 'online_url' => 'https://meet.test',
            'online_button_label' => 'Join', 'online_instructions' => 'Mute', 'is_starred' => true, 'is_canceled' => true, 'has_registration' => true,
            'registration_limit' => 40, 'has_wait_list' => true, 'wait_list_limit' => 5, 'a11y_status' => 'legacy', 'slug' => null,
        ])
        ->and($event->starts_at->toDateTimeString())->toBe('2027-03-12 18:00:00')
        ->and(present($event->ends_at)->toDateTimeString())->toBe('2027-03-12 19:30:00')
        ->and(present($event->registration_opens_at)->toDateTimeString())->toBe('2027-03-01 00:00:00')
        ->and(present($event->registration_closes_at)->toDateTimeString())->toBe('2027-03-11 00:00:00')
        ->and(present($event->created_at)->toDateTimeString())->toBe('2027-01-01 08:00:00')
        ->and(present($event->updated_at)->toDateTimeString())->toBe('2027-03-01 09:00:00')
        ->and($event->group->lw_id)->toBe(1)
        ->and($event->instances->map(fn ($i): array => [$i->lw_id, present($i->starts_at)->toDateTimeString(), present($i->ends_at)->toDateTimeString(), $i->is_canceled])->all())
        ->toBe([[500, '2027-03-12 18:00:00', '2027-03-12 19:30:00', true]]);
});

it('maps status and visibility codes', function (int $status, int $visibility, string $state, string $shown): void {
    importerGroup();
    importerEvent(1, ['status' => $status, 'visibility' => $visibility]);
    runImporter();

    expect(Event::sole()->only(['status', 'visibility']))->toBe(['status' => $state, 'visibility' => $shown]);
})->with([
    'published public' => [1, 1, 'published', 'public'],
    'hidden sso' => [2, 2, 'hidden', 'sso'],
    'published link only' => [1, 3, 'published', 'link_only'],
    'published group only' => [1, 4, 'published', 'group_only'],
    'unknown visibility' => [1, 7, 'published', 'public'],
]);

it('leaves out events that are neither published nor hidden', function (): void {
    importerGroup();
    importerEvent(1, ['status' => 0]);
    importerEvent(2, ['status' => 3]);
    importerEvent(3, ['status' => 1]);
    runImporter();

    expect(Event::pluck('lw_id')->all())->toBe([3]);
});

it('puts an event in the first group when its own is unknown, and defaults the zone', function (): void {
    importerGroup();
    importerEvent(1, ['gid' => 99, 'timezone' => null]);
    runImporter();
    $event = Event::sole();

    expect($event->group->lw_id)->toBe(1)
        ->and($event->timezone)->toBe('America/Chicago');
});

it('links tags, types, images and one place to an event, and strips the id from the slug', function (): void {
    importerGroup();
    importerRow('tags', ['id' => 1, 'title' => 'a']);
    importerRow('tags', ['id' => 2, 'title' => 'b']);
    importerRow('events_categories', ['id' => 1, 'title' => 'Talk', 'type' => 1]);
    importerRow('images', ['id' => 1, 'filename' => 'one', 'extension' => 'png']);
    importerRow('images', ['id' => 2, 'filename' => 'two', 'extension' => 'png']);
    importerRow('places', ['id' => 7, 'title' => 'Room', 'latitude' => '1.5', 'longitude' => '2.5', 'is_preset' => 0]);
    foreach ([1, 2, 99] as $tag) {
        importerRow('tags2any', ['id1' => $tag, 'id2' => 10, 'type' => 'events']);
    }
    importerRow('tags2any', ['id1' => 2, 'id2' => 11, 'type' => 'other']);
    importerRow('events_categories2any', ['id1' => 1, 'id2' => 10, 'type' => 'events']);
    importerRow('images2any', ['id1' => 2, 'id2' => 10, 'type' => 'events']);
    importerRow('images2any', ['id1' => 1, 'id2' => 10, 'type' => 'events']);
    importerRow('places2any', ['id1' => 7, 'id2' => 10, 'type' => 'events']);
    importerRow('slugs', ['pid' => 10, 'type' => 'events', 'slug' => '10-online-mindfulness']);
    importerRow('slugs', ['pid' => 11, 'type' => 'other', 'slug' => '11-wrong']);
    importerEvent(10);
    importerEvent(11, ['date_dt' => '2027-03-13 18:00:00']);
    runImporter();
    $event = Event::where('lw_id', 10)->sole();
    $other = Event::where('lw_id', 11)->sole();

    expect($event->tags->pluck('title')->sort()->values()->all())->toBe(['a', 'b'])
        ->and($event->types->pluck('title')->all())->toBe(['Talk'])
        ->and($event->images()->orderByPivot('position')->pluck('event_image.position', 'images.filename')->all())->toBe(['two' => 0, 'one' => 1])
        ->and(present($event->place)->only(['title', 'latitude', 'longitude', 'is_preset']))->toBe(['title' => 'Room', 'latitude' => 1.5, 'longitude' => 2.5, 'is_preset' => false])
        ->and($event->slug)->toBe('online-mindfulness')
        ->and($other->tags()->count())->toBe(0)
        ->and($other->slug)->toBeNull();
});

it('leaves an event without a place when the place is unknown or has no title, and shares a place between events', function (): void {
    importerGroup();
    importerRow('places', ['id' => 7, 'title' => 'Room', 'latitude' => '1.5', 'longitude' => '2.5']);
    importerRow('places', ['id' => 8, 'title' => ' room ', 'latitude' => '1.500001', 'longitude' => '2.5']);
    importerRow('places', ['id' => 9, 'title' => '  ']);
    foreach ([[7, 10], [8, 11], [9, 12], [123, 13]] as [$place, $event]) {
        importerRow('places2any', ['id1' => $place, 'id2' => $event, 'type' => 'events']);
        importerEvent($event, ['date_dt' => '2027-03-1'.($event - 10).' 18:00:00']);
    }
    runImporter();
    $places = Event::orderBy('lw_id')->pluck('place_id', 'lw_id')->all();

    expect($places[10])->not->toBeNull()
        ->and($places[11])->toBe($places[10])
        ->and($places[12])->toBeNull()
        ->and($places[13])->toBeNull()
        ->and(Place::count())->toBe(1);
});

it('reuses a preset place for an event that names it', function (): void {
    importerGroup();
    importerRow('places', ['id' => 7, 'title' => 'Hall', 'latitude' => '1.5', 'longitude' => '2.5', 'is_preset' => 1]);
    importerRow('places2any', ['id1' => 7, 'id2' => 10, 'type' => 'events']);
    importerEvent(10);
    runImporter();

    expect(Place::count())->toBe(1)
        ->and(present(Event::sole()->place)->is_preset)->toBeTrue();
});

it('imports a clean repeating series as a rule, and keeps every occurrence as an instance', function (): void {
    importerGroup();
    foreach ([1 => '2027-03-12', 2 => '2027-03-13', 3 => '2027-03-14'] as $id => $day) {
        importerEvent($id, ['eid' => 'series-a', 'date_dt' => "{$day} 18:00:00", 'date2_dt' => "{$day} 19:00:00", 'timezone' => 'UTC', 'repeats' => 1, 'repeats_occurrences' => 3, 'title' => 'Daily']);
    }

    [, $lines] = runImporter();
    $event = Event::sole();

    expect($lines)->toContain('Events: 0 singles + 1 series (3 LiveWhale rows)')
        ->and($lines)->toContain('Series recurrence: 1 clean RRULEs, 0 RRULE+EXDATE, 0 RDATE fallbacks')
        ->and($event->only(['recurrence', 'rrule', 'rdates', 'exdates', 'rrule_verified', 'lw_eid']))->toBe([
            'recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=3', 'rdates' => null, 'exdates' => null, 'rrule_verified' => true, 'lw_eid' => 'series-a',
        ])
        ->and($event->instances()->orderBy('starts_at')->pluck('lw_id')->all())->toBe([1, 2, 3]);
});

it('records an occurrence an editor deleted as an exception to the rule', function (): void {
    importerGroup();
    foreach ([1 => '2027-03-12', 3 => '2027-03-14'] as $id => $day) {
        importerEvent($id, ['eid' => 'series-b', 'date_dt' => "{$day} 18:00:00", 'timezone' => 'UTC', 'repeats' => 1, 'repeats_occurrences' => 3]);
    }

    [, $lines] = runImporter();
    $event = Event::sole();

    expect($lines)->toContain('Series recurrence: 0 clean RRULEs, 1 RRULE+EXDATE, 0 RDATE fallbacks')
        ->and($event->recurrence)->toBe('rrule')
        ->and($event->exdates)->toBe(['2027-03-13 18:00:00']);
});

it('falls back to an explicit date list when a series does not fit its rule', function (): void {
    importerGroup();
    importerEvent(1, ['eid' => 'series-c', 'date_dt' => '2027-03-12 18:00:00', 'date2_dt' => '2027-03-12 19:00:00', 'timezone' => 'UTC', 'repeats' => 1, 'repeats_occurrences' => 3]);
    importerEvent(2, ['eid' => 'series-c', 'date_dt' => '2027-03-20 18:00:00', 'date2_dt' => null, 'timezone' => 'UTC', 'repeats' => 1, 'repeats_occurrences' => 3]);

    [, $lines] = runImporter();
    $event = Event::sole();

    expect($lines)->toContain('Series recurrence: 0 clean RRULEs, 0 RRULE+EXDATE, 1 RDATE fallbacks')
        ->and($event->only(['recurrence', 'rrule', 'exdates', 'rrule_verified']))->toBe(['recurrence' => 'rdate', 'rrule' => null, 'exdates' => null, 'rrule_verified' => false])
        ->and($event->rdates)->toEqual([
            ['start' => '2027-03-12 18:00:00', 'end' => '2027-03-12 19:00:00'],
            ['start' => '2027-03-20 18:00:00', 'end' => null],
        ]);
});

it('uses an explicit date list for a series with no rule, in the zone of the event', function (): void {
    importerGroup();
    importerEvent(1, ['eid' => 'series-d', 'date_dt' => '2027-03-12 18:00:00', 'date2_dt' => '2027-03-12 19:00:00', 'repeats' => 0]);
    importerEvent(2, ['eid' => 'series-d', 'date_dt' => '2027-03-05 18:00:00', 'date2_dt' => '2027-03-05 19:00:00', 'repeats' => 0]);

    runImporter();
    $event = Event::sole();

    expect($event->recurrence)->toBe('rdate')
        ->and($event->starts_at->toDateTimeString())->toBe('2027-03-05 18:00:00')
        ->and($event->rdates)->toEqual([
            ['start' => '2027-03-05 12:00:00', 'end' => '2027-03-05 13:00:00'],
            ['start' => '2027-03-12 12:00:00', 'end' => '2027-03-12 13:00:00'],
        ]);
});

it('marks a series canceled only when every occurrence is', function (): void {
    importerGroup();
    importerEvent(1, ['eid' => 'one', 'date_dt' => '2027-03-12 18:00:00', 'is_canceled' => 1]);
    importerEvent(2, ['eid' => 'one', 'date_dt' => '2027-03-13 18:00:00', 'is_canceled' => 0]);
    importerEvent(3, ['eid' => 'two', 'date_dt' => '2027-03-14 18:00:00', 'is_canceled' => 1]);
    importerEvent(4, ['eid' => 'two', 'date_dt' => '2027-03-15 18:00:00', 'is_canceled' => 1]);
    runImporter();

    expect(Event::orderBy('lw_eid')->pluck('is_canceled', 'lw_eid')->all())->toBe(['one' => false, 'two' => true])
        ->and(Event::where('lw_eid', 'one')->sole()->instances()->orderBy('starts_at')->pluck('is_canceled')->all())->toBe([true, false]);
});

it('updates an event in place on a second run and rebuilds its instances', function (): void {
    importerGroup();
    importerEvent(1, ['title' => 'First']);
    runImporter();
    DB::connection('livewhale')->table('events')->where('id', 1)->update(['title' => 'Renamed', 'date_dt' => '2027-03-13 18:00:00']);
    runImporter();

    expect(Event::count())->toBe(1)
        ->and(Event::sole()->title)->toBe('Renamed')
        ->and(Event::sole()->instances()->count())->toBe(1)
        ->and(Event::sole()->instances()->sole()->starts_at->toDateTimeString())->toBe('2027-03-13 18:00:00');
});

it('archives registrations and ties them to the event of the occurrence', function (): void {
    importerGroup();
    importerEvent(500);
    importerRow('events_registrations', ['id' => 1, 'pid' => 500, 'firstname' => 'Ann', 'lastname' => 'Lee', 'email' => 'ann@test.test', 'phone' => '555', 'attending' => 2, 'is_cancelled' => 1, 'is_waitlisted' => 1, 'custom_fields' => 'raw', 'comments_by_registrant' => 'Hi', 'date_created' => '2027-02-01 10:00:00']);
    importerRow('events_registrations', ['id' => 2, 'pid' => 999, 'firstname' => 'Bo']);

    [, $lines] = runImporter();
    runImporter();
    $archive = DB::table('registration_archives')->orderBy('lw_id')->get()->all();

    expect($lines)->toContain('Registration archive: 2')
        ->and($archive)->toHaveCount(2)
        ->and([$archive[0]->lw_event_id, $archive[0]->event_id, $archive[0]->firstname, $archive[0]->lastname, $archive[0]->email, $archive[0]->phone, $archive[0]->attending])->toBe([500, Event::sole()->id, 'Ann', 'Lee', 'ann@test.test', '555', 2])
        ->and([(bool) $archive[0]->is_cancelled, (bool) $archive[0]->is_waitlisted, $archive[0]->custom_fields, $archive[0]->comments_by_registrant, $archive[0]->registered_at])->toBe([true, true, 'raw', 'Hi', '2027-02-01 10:00:00'])
        ->and([$archive[1]->lw_event_id, $archive[1]->event_id])->toBe([999, null]);
});

it('records a finished run with the date of the newest change it read', function (): void {
    importerGroup();
    importerEvent(1, ['last_modified' => '2027-03-01 09:00:00']);
    importerEvent(2, ['date_dt' => '2027-03-13 18:00:00', 'last_modified' => '2027-03-09 09:00:00']);
    importerEvent(3, ['date_dt' => '2027-03-14 18:00:00', 'last_modified' => '2027-04-01 09:00:00']);
    runImporter();
    $run = DB::table('import_runs')->sole();

    expect($run->started_at)->toBe('2027-03-10 12:00:00')
        ->and($run->completed_at)->toBe('2027-03-10 12:00:00')
        ->and($run->newest_change_at)->toBe('2027-03-09 09:00:00');
});

it('leaves a run unfinished when the import fails part way', function (): void {
    Schema::connection('livewhale')->drop('groups');

    expect(fn (): array => runImporter())->toThrow(Exception::class);

    expect(DB::table('import_runs')->sole()->completed_at)->toBeNull();
});

it('truncates what it imported before a fresh import and keeps users that were not imported', function (): void {
    $group = Group::create(['name' => 'Old', 'slug' => 'old', 'timezone' => 'UTC', 'lw_id' => 777]);
    User::create(['name' => 'Imported', 'email' => 'imported@test.test', 'password' => 'x', 'lw_id' => 888]);
    User::create(['name' => 'Local', 'email' => 'local@test.test', 'password' => 'x']);
    Tag::create(['title' => 'old']);
    importerRow('groups', ['id' => 1, 'fullname' => 'New', 'directory' => 'https://calendar.uams.edu/new/']);

    [, $lines] = runImporter(fresh: true);

    expect($lines)->toContain('Truncated PassCal tables.')
        ->and(Group::pluck('name')->all())->toBe(['New'])
        ->and(Group::where('id', $group->id)->where('lw_id', 777)->exists())->toBeFalse()
        ->and(Tag::count())->toBe(0)
        ->and(User::pluck('name')->all())->toBe(['Local']);
});

it('keeps the earlier import runs on a fresh import', function (): void {
    DB::table('import_runs')->insert(['started_at' => '2027-01-01 00:00:00', 'completed_at' => '2027-01-01 00:01:00']);
    importerGroup();
    runImporter(fresh: true);

    expect(DB::table('import_runs')->count())->toBe(2);
});

it('decodes every kind of quote entity in a label', function (): void {
    importerRow('groups', ['id' => 1, 'fullname' => 'Say &quot;hi&quot; it&#039;s &apos;ok&apos;', 'directory' => 'https://calendar.uams.edu/g/']);
    runImporter();

    expect(Group::sole()->name)->toBe('Say "hi" it\'s \'ok\'');
});

it('suffixes only the first at sign of a shared email that has two', function (): void {
    importerRow('users', ['id' => 10, 'username' => 'a', 'email' => 'a@b@uams.test']);
    importerRow('users', ['id' => 11, 'username' => 'b', 'email' => 'a@b@uams.test']);
    runImporter();

    expect(User::orderBy('lw_id')->pluck('email')->all())->toBe(['a@b@uams.test', 'a+lw11@b@uams.test']);
});

it('tells places apart by title and by each coordinate, and joins those that round to the same point', function (): void {
    importerGroup();
    $places = [
        [7, 'Room', '1.5', '2.5'],
        [8, 'Room', '1.500002', '2.5'],
        [9, 'Hall', '1.5', '2.5'],
        [10, 'Room', '1.50001', '2.5'],
        [11, 'Room', '1.5', '2.50001'],
        [12, 'Room', '1.5', '2.500002'],
        [13, 'Room1', '5', '9'],
        [14, 'Room', '15', '9'],
        [15, 'Room', '1.25', '5'],
        [16, 'Room', '1.2', '55'],
    ];
    foreach ($places as [$id, $title, $lat, $lon]) {
        importerRow('places', ['id' => $id, 'title' => $title, 'latitude' => $lat, 'longitude' => $lon]);
        importerRow('places2any', ['id1' => $id, 'id2' => 100 + $id, 'type' => 'events']);
        importerEvent(100 + $id, ['date_dt' => '2027-03-'.(10 + $id).' 18:00:00']);
    }
    runImporter();
    $placeOf = Event::orderBy('lw_id')->pluck('place_id', 'lw_id')->all();

    expect(Place::count())->toBe(8)
        ->and($placeOf[108])->toBe($placeOf[107])
        ->and($placeOf[112])->toBe($placeOf[107])
        ->and(array_unique([$placeOf[107], $placeOf[109], $placeOf[110], $placeOf[111], $placeOf[113], $placeOf[114], $placeOf[115], $placeOf[116]], SORT_REGULAR))->toHaveCount(8);
});

it('stores the title of an ad hoc place without the spaces around it', function (): void {
    importerGroup();
    importerRow('places', ['id' => 20, 'title' => '  Padded  ']);
    importerRow('places2any', ['id1' => 20, 'id2' => 1, 'type' => 'events']);
    importerEvent(1);
    runImporter();

    expect(Place::sole()->title)->toBe('Padded');
});

it('keeps the type of a widget and never builds an object out of its saved settings', function (): void {
    importerRow('widgets', ['id' => 57, 'title' => 'Object', 'type' => 'banner', 'args' => 'O:8:"stdClass":1:{s:1:"a";i:1;}']);
    runImporter();
    $row = DB::table('widgets')->where('id', 57)->firstOrFail();

    expect($row->type)->toBe('banner')
        ->and($row->args)->toContain('__PHP_Incomplete_Class_Name');
});

it('puts a linked calendar and an event in their own group, and in the first when the group is unknown', function (): void {
    importerGroup(1);
    importerGroup(2);
    importerRow('events_subscriptions', ['id' => 1, 'status' => 1, 'url' => 'https://feeds.test/a.ics', 'gid' => 2, 'title' => 'Second']);
    importerRow('events_subscriptions', ['id' => 2, 'status' => 1, 'url' => 'https://feeds.test/b.ics', 'gid' => 99, 'title' => 'Unknown']);
    importerEvent(1, ['gid' => 2]);
    importerEvent(2, ['gid' => 99, 'date_dt' => '2027-03-13 18:00:00']);
    runImporter();
    $groupOf = fn (object $model): ?int => Group::query()->whereKey(data_get($model, 'group_id'))->firstOrFail()->lw_id;

    expect($groupOf(LinkedCalendar::where('lw_id', 1)->sole()))->toBe(2)
        ->and($groupOf(LinkedCalendar::where('lw_id', 2)->sole()))->toBe(1)
        ->and($groupOf(Event::where('lw_id', 1)->sole()))->toBe(2)
        ->and($groupOf(Event::where('lw_id', 2)->sole()))->toBe(1);
});

it('keeps the rule when as many occurrences were deleted as remain', function (): void {
    importerGroup();
    foreach ([1 => '2027-03-12', 4 => '2027-03-15'] as $id => $day) {
        importerEvent($id, ['eid' => 'series-e', 'date_dt' => "{$day} 18:00:00", 'timezone' => 'UTC', 'repeats' => 1, 'repeats_occurrences' => 4]);
    }
    runImporter();
    $event = Event::sole();

    expect($event->only(['recurrence', 'exdates', 'lw_id']))->toBe([
        'recurrence' => 'rrule', 'exdates' => ['2027-03-13 18:00:00', '2027-03-14 18:00:00'], 'lw_id' => 1,
    ]);
});

it('empties every table it imports into on a fresh import', function (): void {
    $group = Group::create(['name' => 'G', 'slug' => 'g', 'timezone' => 'UTC']);
    $user = User::create(['name' => 'U', 'email' => 'u@test.test', 'password' => 'x', 'lw_id' => 9]);
    $group->users()->attach($user, ['role' => 'editor']);
    $event = Event::create([
        'group_id' => $group->id, 'title' => 'T', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-12 18:00:00', 'timezone' => 'UTC', 'recurrence' => 'none',
    ]);
    $event->instances()->create(['starts_at' => '2027-03-12 18:00:00']);
    $event->tags()->attach(Tag::create(['title' => 't']));
    $event->types()->attach(EventType::create(['title' => 'e']));
    $event->images()->attach(Image::create(['filename' => 'i']), ['position' => 0]);
    DB::table('registration_archives')->insert(['lw_id' => 1, 'lw_event_id' => 2, 'event_id' => $event->id]);
    Widget::create(['title' => 'w']);
    LinkedCalendar::create(['group_id' => $group->id, 'title' => 'f']);
    Place::create(['title' => 'p']);
    $tables = [
        'event_instances', 'event_tag', 'event_event_type', 'event_image', 'registration_archives', 'events', 'widgets',
        'linked_calendars', 'images', 'tags', 'event_types', 'places', 'group_user', 'groups',
    ];

    runImporter(fresh: true);

    expect(array_values(array_filter($tables, fn (string $table): bool => DB::table($table)->exists())))->toBe([]);
});

it('refuses to start while another import holds the lock, and imports nothing', function (): void {
    importerGroup();
    $lock = Cache::lock('passcal:import-livewhale', 60);
    expect($lock->get())->toBeTrue();

    [$status, $lines] = runImporter();
    $lock->release();

    expect($status)->toBe(1)
        ->and($lines)->toBe(['Another import is running; not starting a second one.'])
        ->and(Group::count())->toBe(0)
        ->and(DB::table('import_runs')->count())->toBe(0);
});

it('names the run in progress when it refuses to start', function (): void {
    $id = DB::table('import_runs')->insertGetId(['started_at' => '2027-03-10 11:00:00']);
    DB::table('import_runs')->insert(['started_at' => '2027-03-01 11:00:00', 'completed_at' => '2027-03-01 11:30:00']);
    $lock = Cache::lock('passcal:import-livewhale', 60);
    $lock->get();

    [$status, $lines] = runImporter(fresh: true);
    $lock->release();

    expect($status)->toBe(1)
        ->and($lines)->toBe(["Import run {$id}, started 2027-03-10 11:00:00, is still in progress; not starting a second one."]);
});

it('releases the lock when an import finishes', function (): void {
    importerGroup();
    runImporter();
    $lock = Cache::lock('passcal:import-livewhale', 60);

    expect($lock->get())->toBeTrue();
    $lock->release();
});

it('releases the lock when an import fails', function (): void {
    Schema::connection('livewhale')->drop('groups');

    expect(fn (): array => runImporter())->toThrow(Exception::class);

    $lock = Cache::lock('passcal:import-livewhale', 60);

    expect($lock->get())->toBeTrue();
    $lock->release();
});

it('holds the lock for four hours', function (): void {
    importerGroup();
    $cache = Cache::spy();
    runImporter();

    $cache->shouldHaveReceived('lock')->with('passcal:import-livewhale', 14400)->once();
});
