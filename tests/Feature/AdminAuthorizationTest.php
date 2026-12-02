<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\UsersRelationManager;
use App\Models\Group;
use App\Models\LinkedCalendar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The membership panel and the linked-calendar resource are elevated admin
 * surfaces: only global admins (is_admin) and curators may manage them.
 */
class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function group(): Group
    {
        return Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);
    }

    private function member(string $role): User
    {
        $user = User::create([
            'name' => "u-{$role}", 'email' => "{$role}@test.test", 'password' => 'x',
        ]);
        $user->groups()->attach($this->group(), ['role' => $role]);

        return $user;
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'admin', 'email' => 'admin@test.test', 'password' => 'x', 'is_admin' => true,
        ]);
    }

    // ── Linked-calendar resource policy ─────────────────────────────────

    public function test_admin_and_curator_can_manage_linked_calendars(): void
    {
        foreach ([$this->admin(), $this->member('curator')] as $user) {
            $this->assertTrue($user->can('viewAny', LinkedCalendar::class));
            $this->assertTrue($user->can('create', LinkedCalendar::class));
        }
    }

    public function test_editor_and_publisher_cannot_manage_linked_calendars(): void
    {
        foreach (['editor', 'publisher'] as $role) {
            $user = $this->member($role);
            $this->assertFalse($user->can('viewAny', LinkedCalendar::class));
            $this->assertFalse($user->can('create', LinkedCalendar::class));
        }
    }

    // ── Members relation manager visibility ─────────────────────────────

    public function test_members_panel_visible_to_admin_and_curator(): void
    {
        $group = $this->group();

        foreach ([$this->admin(), $this->member('curator')] as $user) {
            $this->actingAs($user);
            $this->assertTrue(UsersRelationManager::canViewForRecord($group, EditGroup::class));
        }
    }

    public function test_members_panel_hidden_from_editor_and_publisher(): void
    {
        $group = $this->group();

        foreach (['editor', 'publisher'] as $role) {
            $this->actingAs($this->member($role));
            $this->assertFalse(UsersRelationManager::canViewForRecord($group, EditGroup::class));
        }
    }
}
