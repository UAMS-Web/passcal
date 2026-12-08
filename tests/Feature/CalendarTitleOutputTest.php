<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Group;

/**
 * The public calendar prints an event title as text: markup in a title is
 * shown, not run, and an entity already in the stored title is not encoded a
 * second time.
 */
function titledEvent(string $title): Event
{
    $group = Group::firstOrCreate(
        ['slug' => 'test-group'],
        ['name' => 'Test Group', 'timezone' => 'America/Chicago'],
    );

    $event = Event::create([
        'group_id' => $group->id,
        'title' => $title,
        'status' => 'published',
        'visibility' => 'public',
        'starts_at' => now()->addDay()->setTime(18, 0),
        'timezone' => 'America/Chicago',
        'recurrence' => 'none',
    ]);
    $event->instances()->create(['starts_at' => $event->starts_at]);

    return $event;
}

dataset('calendar title pages', [
    'home' => fn (Event $event): string => '/',
    'month view' => fn (Event $event): string => '/?view=month&month='.$event->starts_at->setTimezone('America/Chicago')->format('Y-m'),
    'event page' => fn (Event $event): string => "/test-group/event/{$event->id}",
]);

it('prints markup in a title as text', function (Closure $path): void {
    /** @var Closure(Event): string $path */
    $event = titledEvent('Bake <b>Sale</b> <script>alert(1)</script>');

    $this->get($path($event))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<b>Sale</b>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
})->with('calendar title pages');

it('does not encode an entity in a title twice', function (Closure $path): void {
    /** @var Closure(Event): string $path */
    $event = titledEvent('Q&amp;A with the Dean');

    $this->get($path($event))
        ->assertOk()
        ->assertSee('Q&amp;A with the Dean', false)
        ->assertDontSee('Q&amp;amp;A', false);
})->with('calendar title pages');
