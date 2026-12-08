<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Group;
use App\Services\Feeds\V2EventSerializer;

/**
 * The LiveWhale v2 JSON feed (envelope, field groups, pagination), the month
 * view and the subscribe links.
 */
function v2Event(string $title = 'V2 Event'): Event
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
        'description' => '<p>Body</p>',
    ]);
    $event->instances()->create(['starts_at' => $event->starts_at]);

    return $event;
}

it('serves the v2 envelope with the default fields', function (): void {
    v2Event();

    $response = $this->get('/live/json/v2/events/max/1');

    $response->assertOk()
        ->assertJsonStructure(['meta' => ['type', 'total_results', 'per_page', 'page', 'total_pages', 'response_fields', 'supported_fields', 'response_time'], 'links' => ['self', 'first', 'prev', 'next', 'last'], 'data'])
        ->assertJsonPath('meta.supported_fields', V2EventSerializer::SUPPORTED_FIELDS);

    /** @var array<string, mixed> $item */
    $item = $response->json('data.0');

    // Default v2 items exclude the heavy field groups, include the core fields,
    // and tz_offset is an int in v2 (a string in v1).
    expect($item)->not->toHaveKey('description')
        ->not->toHaveKey('group_title')
        ->not->toHaveKey('tags')
        ->toHaveKey('cost')
        ->and($item['tz_offset'])->toBeInt();
});

it('adds the full field groups with response_fields all', function (): void {
    v2Event();

    /** @var array<string, mixed> $item */
    $item = $this->get('/live/json/v2/events/max/1/response_fields/all')->json('data.0');

    expect($item['description'])->toBe('<p>Body</p>')
        ->and($item['group_title'])->toBe('Test Group')
        ->and($item)->not->toHaveKey('thumbnail:html');
});

it('links the pages of the v2 feed', function (): void {
    foreach (range(1, 3) as $i) {
        v2Event("Event {$i}");
    }

    $response = $this->get('/live/json/v2/events/max/1?page=2');

    $response->assertJsonPath('meta.total_results', 3)
        ->assertJsonPath('meta.total_pages', 3)
        ->assertJsonPath('meta.page', 2);

    expect($response->json('links.next'))->toContain('page=3')
        ->and($response->json('links.first'))->not->toContain('page=');
});

it('renders the month view grid with the event', function (): void {
    $event = v2Event('Month Grid Event');
    $month = $event->starts_at->setTimezone('America/Chicago')->format('Y-m');

    $this->get("/?view=month&month={$month}")
        ->assertOk()
        ->assertSee('month-grid', false)
        ->assertSee('Month Grid Event');
});

it('shows the subscribe links', function (): void {
    v2Event();

    $this->get('/test-group')
        ->assertOk()
        ->assertSee('webcal://', false)
        ->assertSee('Subscribe to Test Group events');
});
