<?php

/**
 * Pest configuration for a Laravel or Statamic application.
 */

declare(strict_types=1);

use App\Models\Event;
use App\Models\Group;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/*
 * Feature tests boot the application through Tests\TestCase. Unit tests do
 * not: Pest's default base is PHPUnit's own TestCase, which is what a unit
 * test of a plain class needs, and booting the framework for it only costs
 * time. A unit test that needs the container declares
 * `uses(Tests\TestCase::class);` in its own file.
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Runs a console command and returns its exit status and output lines.
 *
 * @param  array<string, mixed>  $parameters
 * @return array{0: int, 1: list<string>}
 */
function runCommand(string $command, array $parameters = []): array
{
    $status = Artisan::call($command, $parameters);

    return [$status, preg_split('/\r?\n/', rtrim(Artisan::output()))];
}

/**
 * A published event in a shared test group.
 *
 * @param  array<string, mixed>  $attributes
 */
function consoleEvent(array $attributes = []): Event
{
    $group = Group::firstOrCreate(['slug' => 'console'], ['name' => 'Console', 'timezone' => 'America/Chicago']);

    return Event::create(array_merge([
        'group_id' => $group->id, 'title' => 'Talk', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-01 18:00:00', 'timezone' => 'UTC', 'recurrence' => 'none',
    ], $attributes));
}

/** An in-memory stand-in for the LiveWhale source database, with the tables the commands read. */
function fakeLiveWhale(): void
{
    config(['database.connections.livewhale' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'livewhale_']]);
    DB::purge('livewhale');
    $schema = Schema::connection('livewhale');

    $schema->create('events', function (Blueprint $table): void {
        $table->id();
        $table->integer('status');
        $table->string('eid')->nullable();
        $table->integer('is_canceled');
    });

    foreach (['groups', 'users', 'widgets', 'tags', 'events_categories', 'images', 'events_registrations'] as $name) {
        $schema->create($name, fn (Blueprint $table) => $table->id());
    }
}
