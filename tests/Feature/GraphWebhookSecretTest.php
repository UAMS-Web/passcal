<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Group;
use App\Models\LinkedCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class GraphWebhookSecretTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake();

        $group = Group::create(['slug' => 'g', 'name' => 'G', 'timezone' => 'America/Chicago']);
        LinkedCalendar::create([
            'group_id' => $group->id, 'title' => 'Outlook', 'provider' => 'microsoft_graph',
            'url' => 'mailbox@test.test', 'is_active' => true,
            'sync_state' => ['subscription_id' => 'sub-1'],
        ]);
    }

    private function notification(array $fields): array
    {
        return ['value' => [['subscriptionId' => 'sub-1'] + $fields]];
    }

    public function test_webhook_is_unavailable_until_a_secret_is_configured(): void
    {
        config(['passcal.graph.webhook_secret' => null]);

        $this->postJson('/webhooks/graph', $this->notification(['clientState' => '']))
            ->assertStatus(503);
        $this->post('/webhooks/graph?validationToken=abc123')
            ->assertStatus(503);

        Bus::assertNothingDispatched();
    }

    public function test_notification_with_matching_client_state_resyncs_the_calendar(): void
    {
        config(['passcal.graph.webhook_secret' => 'shared-secret']);

        $this->postJson('/webhooks/graph', $this->notification(['clientState' => 'shared-secret']))
            ->assertStatus(202);

        Bus::assertDispatchedAfterResponse(CallQueuedClosure::class);
    }

    public function test_notification_without_the_shared_secret_is_ignored(): void
    {
        config(['passcal.graph.webhook_secret' => 'shared-secret']);

        $this->postJson('/webhooks/graph', $this->notification(['clientState' => 'guess']))
            ->assertStatus(202);
        $this->postJson('/webhooks/graph', $this->notification([]))
            ->assertStatus(202);
        $this->postJson('/webhooks/graph', $this->notification(['clientState' => ['shared-secret']]))
            ->assertStatus(202);

        Bus::assertNothingDispatched();
    }
}
