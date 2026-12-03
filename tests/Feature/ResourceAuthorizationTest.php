<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\EventSuggestions\EventSuggestionResource;
use App\Filament\Resources\EventTypes\EventTypeResource;
use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\UsersRelationManager;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tags\TagResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Widgets\WidgetResource;
use App\Models\Event;
use App\Models\EventSuggestion;
use App\Models\Group;
use App\Models\Registration;
use App\Models\Tag;
use App\Models\User;
use App\Models\Widget;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Policies for the admin resources beyond events and linked calendars: users
 * and groups are elevated surfaces, registrations are scoped to the member's
 * own groups, and the lookup tables are readable by every member but managed
 * by admins and curators (or, for group-owned tags and widgets, the group).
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

    private function event(Group $group): Event
    {
        return Event::create([
            'group_id' => $group->id, 'title' => "E-{$group->slug}", 'status' => 'published',
            'visibility' => 'public', 'starts_at' => now()->addDay(),
            'timezone' => 'America/Chicago', 'recurrence' => 'none', 'has_registration' => true,
        ]);
    }

    private function registration(Group $group): Registration
    {
        return Registration::create([
            'event_id' => $this->event($group)->id, 'firstname' => 'A', 'lastname' => 'B',
            'email' => "a@{$group->slug}.test", 'cancel_token' => "t-{$group->slug}",
        ]);
    }

    // ── Users and groups ────────────────────────────────────────────────

    public function test_editor_and_publisher_get_403_on_user_and_group_pages(): void
    {
        $admin = $this->admin();

        foreach (['editor', 'publisher'] as $role) {
            $user = $this->member($role);
            $this->assertFalse($user->can('update', $admin));
            $this->assertFalse($user->can('update', $this->group()));

            $this->flushSession();
            $this->actingAs($user);
            $this->get(UserResource::getUrl('index'))->assertForbidden();
            $this->get(UserResource::getUrl('edit', ['record' => $admin]))->assertForbidden();
            $this->get(GroupResource::getUrl('index'))->assertForbidden();
            $this->get(GroupResource::getUrl('create'))->assertForbidden();
            $this->get(GroupResource::getUrl('edit', ['record' => $this->group()]))->assertForbidden();
        }
    }

    public function test_admin_reaches_user_and_group_pages(): void
    {
        $this->actingAs($this->admin());
        $this->get(UserResource::getUrl('index'))->assertOk();
        $this->get(UserResource::getUrl('create'))->assertOk();
        $this->get(GroupResource::getUrl('index'))->assertOk();
        $this->get(GroupResource::getUrl('create'))->assertOk();
        $this->get(GroupResource::getUrl('edit', ['record' => $this->group()]))->assertOk();
    }

    public function test_curator_edits_groups_but_cannot_create_them_or_manage_users(): void
    {
        $this->actingAs($this->member('curator'));
        $this->get(GroupResource::getUrl('edit', ['record' => $this->group()]))->assertOk();
        $this->get(GroupResource::getUrl('create'))->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();
    }

    // ── Registrations ───────────────────────────────────────────────────

    public function test_editor_sees_only_own_groups_registrations(): void
    {
        $own = $this->registration($this->group());
        $foreign = $this->registration($this->group('other'));
        $editor = $this->member('editor');

        $this->assertTrue($editor->can('view', $own));
        $this->assertFalse($editor->can('view', $foreign));
        $this->assertFalse($editor->can('update', $foreign));

        $this->actingAs($editor);
        $this->assertSame([$own->id], RegistrationResource::getEloquentQuery()->pluck('id')->all());
        $this->get(RegistrationResource::getUrl('edit', ['record' => $own]))->assertOk();
        // The foreign row is outside the scoped query, so the page cannot resolve it.
        $this->get(RegistrationResource::getUrl('edit', ['record' => $foreign]))->assertNotFound();
    }

    public function test_admin_and_curator_see_every_groups_registrations(): void
    {
        $own = $this->registration($this->group());
        $foreign = $this->registration($this->group('other'));

        foreach ([$this->admin(), $this->member('curator')] as $user) {
            $this->assertTrue($user->can('update', $foreign));

            $this->flushSession();
            $this->actingAs($user);
            $this->assertEqualsCanonicalizing(
                [$own->id, $foreign->id],
                RegistrationResource::getEloquentQuery()->pluck('id')->all(),
            );
            $this->get(RegistrationResource::getUrl('edit', ['record' => $foreign]))->assertOk();
        }
    }

    // ── Lookup tables and suggestions ───────────────────────────────────

    public function test_editor_reads_lookup_tables_but_cannot_manage_them(): void
    {
        $this->actingAs($this->member('editor'));

        foreach ([EventSuggestionResource::class, EventTypeResource::class, PlaceResource::class, TagResource::class, WidgetResource::class] as $resource) {
            $this->get($resource::getUrl('index'))->assertOk();
        }

        foreach ([EventSuggestionResource::class, EventTypeResource::class, PlaceResource::class] as $resource) {
            $this->get($resource::getUrl('create'))->assertForbidden();
        }
    }

    public function test_editor_manages_own_groups_tags_and_widgets_only(): void
    {
        $other = $this->group('other');
        $ownTag = Tag::create(['title' => 'Own', 'group_id' => $this->group()->id]);
        $globalTag = Tag::create(['title' => 'Global']);
        $ownWidget = Widget::create(['title' => 'Own', 'group_id' => $this->group()->id]);
        $foreignWidget = Widget::create(['title' => 'Foreign', 'group_id' => $other->id]);

        $this->actingAs($this->member('editor'));
        $this->get(TagResource::getUrl('create'))->assertOk();
        $this->get(TagResource::getUrl('edit', ['record' => $ownTag]))->assertOk();
        $this->get(TagResource::getUrl('edit', ['record' => $globalTag]))->assertForbidden();
        $this->get(WidgetResource::getUrl('create'))->assertOk();
        $this->get(WidgetResource::getUrl('edit', ['record' => $ownWidget]))->assertOk();
        $this->get(WidgetResource::getUrl('edit', ['record' => $foreignWidget]))->assertForbidden();
    }

    public function test_editor_sees_only_suggestions_involving_own_groups(): void
    {
        $other = $this->group('other');
        $third = $this->group('third');
        $sent = EventSuggestion::create(['event_id' => $this->event($this->group())->id, 'to_group_id' => $other->id]);
        $received = EventSuggestion::create(['event_id' => $this->event($other)->id, 'to_group_id' => $this->group()->id]);
        $unrelated = EventSuggestion::create(['event_id' => $this->event($third)->id, 'to_group_id' => $other->id]);
        $editor = $this->member('editor');

        $this->assertTrue($editor->can('view', $received));
        $this->assertFalse($editor->can('view', $unrelated));

        $this->actingAs($editor);
        $this->assertEqualsCanonicalizing(
            [$sent->id, $received->id],
            EventSuggestionResource::getEloquentQuery()->pluck('id')->all(),
        );
    }

    public function test_admin_and_curator_manage_lookup_tables(): void
    {
        $globalTag = Tag::create(['title' => 'Global']);

        foreach ([$this->admin(), $this->member('curator')] as $user) {
            $this->flushSession();
            $this->actingAs($user);

            foreach ([EventSuggestionResource::class, EventTypeResource::class, PlaceResource::class, TagResource::class, WidgetResource::class] as $resource) {
                $this->get($resource::getUrl('create'))->assertOk();
            }

            $this->get(TagResource::getUrl('edit', ['record' => $globalTag]))->assertOk();
        }
    }

    // ── Navigation, create buttons and the members panel ────────────────

    /**
     * Filament registers a resource's navigation item only when the resource is
     * both flagged for navigation and accessible to the signed-in user, and it
     * caches the built menu per process, so the two checks are read directly.
     *
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    private function inNavigation(string $resource, User $user): bool
    {
        $this->flushSession();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $resource::shouldRegisterNavigation() && $resource::canAccess();
    }

    public function test_navigation_hides_users_and_groups_from_editors_and_shows_groups_to_curators(): void
    {
        foreach (['editor', 'publisher'] as $role) {
            $user = $this->member($role);
            $this->assertFalse($this->inNavigation(UserResource::class, $user));
            $this->assertFalse($this->inNavigation(GroupResource::class, $user));
            $user->delete();
        }

        $curator = $this->member('curator');
        $this->assertTrue($this->inNavigation(GroupResource::class, $curator));
        $this->assertFalse($this->inNavigation(UserResource::class, $curator));

        $admin = $this->admin();
        $this->assertTrue($this->inNavigation(UserResource::class, $admin));
        $this->assertTrue($this->inNavigation(GroupResource::class, $admin));
    }

    public function test_editor_has_no_create_button_on_places_and_event_types(): void
    {
        $this->actingAs($this->member('editor'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertTrue(PlaceResource::canViewAny());
        $this->assertFalse(PlaceResource::canCreate());
        $this->assertTrue(EventTypeResource::canViewAny());
        $this->assertFalse(EventTypeResource::canCreate());

        $this->get(PlaceResource::getUrl('index'))->assertOk()->assertDontSee('New place');
        $this->get(EventTypeResource::getUrl('index'))->assertOk()->assertDontSee('New event type');
    }

    public function test_members_panel_is_reachable_by_curators_and_admins_only(): void
    {
        $group = $this->group();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach ([['curator', true], ['editor', false], ['publisher', false]] as [$role, $expected]) {
            $this->flushSession();
            $this->actingAs($this->member($role));
            $this->assertSame($expected, UsersRelationManager::canViewForRecord($group, EditGroup::class));
            User::query()->where('email', "{$role}@test.test")->delete();
        }

        $this->flushSession();
        $this->actingAs($this->admin());
        $this->assertTrue(UsersRelationManager::canViewForRecord($group, EditGroup::class));
    }
}
// probe
