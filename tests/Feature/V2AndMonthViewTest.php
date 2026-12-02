<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Group;
use App\Services\Feeds\V2EventSerializer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class V2AndMonthViewTest extends TestCase
{
    use RefreshDatabase;

    private function makeEvent(string $title = 'V2 Event'): Event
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

    public function test_v2_envelope_and_default_fields(): void
    {
        $this->makeEvent();

        $response = $this->get('/live/json/v2/events/max/1');

        $response->assertOk()
            ->assertJsonStructure(['meta' => ['type', 'total_results', 'per_page', 'page', 'total_pages', 'response_fields', 'supported_fields', 'response_time'], 'links' => ['self', 'first', 'prev', 'next', 'last'], 'data'])
            ->assertJsonPath('meta.supported_fields', V2EventSerializer::SUPPORTED_FIELDS);

        $item = $response->json('data.0');
        // Default v2 items exclude heavy field groups…
        $this->assertArrayNotHasKey('description', $item);
        $this->assertArrayNotHasKey('group_title', $item);
        $this->assertArrayNotHasKey('tags', $item);
        // …include core fields, and tz_offset is an int in v2 (string in v1).
        $this->assertArrayHasKey('cost', $item);
        $this->assertIsInt($item['tz_offset']);
    }

    public function test_v2_response_fields_all(): void
    {
        $this->makeEvent();

        $item = $this->get('/live/json/v2/events/max/1/response_fields/all')->json('data.0');

        $this->assertSame('<p>Body</p>', $item['description']);
        $this->assertSame('Test Group', $item['group_title']);
        $this->assertArrayNotHasKey('thumbnail:html', $item);
    }

    public function test_v2_pagination_links(): void
    {
        foreach (range(1, 3) as $i) {
            $this->makeEvent("Event {$i}");
        }

        $response = $this->get('/live/json/v2/events/max/1?page=2');

        $response->assertJsonPath('meta.total_results', 3)
            ->assertJsonPath('meta.total_pages', 3)
            ->assertJsonPath('meta.page', 2);
        $this->assertStringContainsString('page=3', $response->json('links.next'));
        $this->assertStringNotContainsString('page=', (string) $response->json('links.first'));
    }

    public function test_month_view_renders_grid_with_event(): void
    {
        $event = $this->makeEvent('Month Grid Event');
        $month = $event->starts_at->setTimezone('America/Chicago')->format('Y-m');

        $this->get("/?view=month&month={$month}")
            ->assertOk()
            ->assertSee('month-grid', false)
            ->assertSee('Month Grid Event');
    }

    public function test_subscribe_links_present(): void
    {
        $this->makeEvent();

        $this->get('/test-group')
            ->assertOk()
            ->assertSee('webcal://', false)
            ->assertSee('Subscribe to Test Group events');
    }
}
