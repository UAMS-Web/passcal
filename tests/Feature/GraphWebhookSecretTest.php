<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\LinkedCalendar;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;

/**
 * The Microsoft Graph webhook refuses to act until a shared secret is
 * configured, and only a notification carrying that secret resyncs a calendar.
 */
beforeEach(function (): void {
    Bus::fake();

    $group = Group::create(['slug' => 'g', 'name' => 'G', 'timezone' => 'America/Chicago']);
    LinkedCalendar::create([
        'group_id' => $group->id, 'title' => 'Outlook', 'provider' => 'microsoft_graph',
        'url' => 'mailbox@test.test', 'is_active' => true,
        'sync_state' => ['subscription_id' => 'sub-1'],
    ]);
});

function graphNotification(array $fields): array
{
    return ['value' => [['subscriptionId' => 'sub-1'] + $fields]];
}

it('is unavailable until a secret is configured', function (): void {
    config(['passcal.graph.webhook_secret' => null]);

    $this->postJson('/webhooks/graph', graphNotification(['clientState' => '']))
        ->assertStatus(503);
    $this->post('/webhooks/graph?validationToken=abc123')
        ->assertStatus(503);

    Bus::assertNothingDispatched();
});

it('resyncs the calendar for a notification with the matching client state', function (): void {
    config(['passcal.graph.webhook_secret' => 'shared-secret']);

    $this->postJson('/webhooks/graph', graphNotification(['clientState' => 'shared-secret']))
        ->assertStatus(202);

    Bus::assertDispatchedAfterResponse(CallQueuedClosure::class);
});

it('ignores a notification without the shared secret', function (): void {
    config(['passcal.graph.webhook_secret' => 'shared-secret']);

    $this->postJson('/webhooks/graph', graphNotification(['clientState' => 'guess']))
        ->assertStatus(202);
    $this->postJson('/webhooks/graph', graphNotification([]))
        ->assertStatus(202);
    $this->postJson('/webhooks/graph', graphNotification(['clientState' => ['shared-secret']]))
        ->assertStatus(202);

    Bus::assertNothingDispatched();
});
