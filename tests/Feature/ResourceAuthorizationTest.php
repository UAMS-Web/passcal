<?php

namespace Tests\Feature;

use App\Filament\Resources\EventSuggestions\EventSuggestionResource;
use App\Filament\Resources\EventTypes\EventTypeResource;
use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tags\TagResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Widgets\WidgetResource;
use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Characterization of the admin resources that have no policy: every panel
 * member (anyone in any group) reaches every page of every resource. Pinned
 * before the policies land so the change shows up as a difference.
 */
class ResourceAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function group(string $slug = 'g'): Group
    {
        return Group::firstOrCreate(['slug' => $slug], ['name' => strtoupper($slug), 'timezone' => 'America/Chicago']);
    }

    private function member(string $role, ?Group $group = null): User
    {
        $user = User::create([
            'name' => "u-{$role}", 'email' => "{$role}@test.test", 'password' => 'x',
        ]);
        $user->groups()->attach($group ?? $this->group(), ['role' => $role]);

        return $user;
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'admin', 'email' => 'admin@test.test', 'password' => 'x', 'is_admin' => true,
        ]);
    }

    private function registration(Group $group): Registration
    {
        $event = Event::create([
            'group_id' => $group->id, 'title' => "E-{$group->slug}", 'status' => 'published',
            'visibility' => 'public', 'starts_at' => now()->addDay(),
            'timezone' => 'America/Chicago', 'recurrence' => 'none', 'has_registration' => true,
        ]);

        return Registration::create([
            'event_id' => $event->id, 'firstname' => 'A', 'lastname' => 'B',
            'email' => "a@{$group->slug}.test", 'cancel_token' => "t-{$group->slug}",
        ]);
    }

    // ── Users and groups ────────────────────────────────────────────────

    public function test_editor_currently_reaches_user_and_group_pages(): void
    {
        $admin = $this->admin();
        $editor = $this->member('editor');

        $this->actingAs($editor);
        $this->get(UserResource::getUrl('index'))->assertOk();
        $this->get(UserResource::getUrl('edit', ['record' => $admin]))->assertOk();
        $this->get(GroupResource::getUrl('index'))->assertOk();
        $this->get(GroupResource::getUrl('edit', ['record' => $this->group()]))->assertOk();
    }

    public function test_admin_reaches_user_and_group_pages(): void
    {
        $this->actingAs($this->admin());
        $this->get(UserResource::getUrl('index'))->assertOk();
        $this->get(UserResource::getUrl('create'))->assertOk();
        $this->get(GroupResource::getUrl('index'))->assertOk();
        $this->get(GroupResource::getUrl('edit', ['record' => $this->group()]))->assertOk();
    }

    // ── Registrations ───────────────────────────────────────────────────

    public function test_editor_currently_sees_every_groups_registrations(): void
    {
        $own = $this->registration($this->group());
        $foreign = $this->registration($this->group('other'));

        $this->actingAs($this->member('editor'));
        $this->assertEqualsCanonicalizing(
            [$own->id, $foreign->id],
            RegistrationResource::getEloquentQuery()->pluck('id')->all(),
        );
        $this->get(RegistrationResource::getUrl('edit', ['record' => $foreign]))->assertOk();
    }

    // ── Lookup tables and suggestions ───────────────────────────────────

    public function test_editor_currently_reaches_every_create_page(): void
    {
        $this->actingAs($this->member('editor'));

        foreach ([EventSuggestionResource::class, EventTypeResource::class, PlaceResource::class, TagResource::class, WidgetResource::class] as $resource) {
            $this->get($resource::getUrl('index'))->assertOk();
            $this->get($resource::getUrl('create'))->assertOk();
        }
    }
}
