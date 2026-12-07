<?php

/**
 * What the application and admin panel providers set up.
 */

declare(strict_types=1);

// cspell:ignore azure

use App\Models\Event;
use App\Models\Group;
use App\Services\Sharing\SharingService;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\Azure\Provider;

it('passes an edit of an event on to its linked copies', function (): void {
    $group = Group::create(['name' => 'G', 'slug' => 'g', 'timezone' => 'UTC']);
    $attributes = ['group_id' => $group->id, 'title' => 'T', 'status' => 'published', 'visibility' => 'public', 'starts_at' => '2027-03-12 18:00:00', 'timezone' => 'UTC', 'recurrence' => 'none'];
    $origin = Event::create($attributes);
    $copy = Event::create($attributes + ['origin_event_id' => $origin->id]);
    $sharing = $this->mock(SharingService::class);
    $sharing->shouldReceive('syncLinkedCopy')->once()->withArgs(fn (Event $synced): bool => $synced->is($copy));

    $origin->update(['title' => 'Changed']);
});

it('registers the azure driver with Socialite', function (): void {
    config(['services.azure' => ['client_id' => 'id', 'client_secret' => 'secret', 'redirect' => 'https://passcal.test/cb', 'tenant' => 'tenant']]);

    expect(Socialite::driver('azure'))->toBeInstanceOf(Provider::class);
});

it('sets up the admin panel', function (): void {
    $panel = present(Filament::getPanel('admin'));

    expect($panel->getId())->toBe('admin')
        ->and($panel->isDefault())->toBeTrue()
        ->and($panel->getPath())->toBe('admin')
        ->and($panel->hasLogin())->toBeTrue()
        ->and($panel->getColors())->toHaveKey('primary')
        ->and($panel->getPages())->toContain(Dashboard::class)
        ->and($panel->getWidgets())->toBe([AccountWidget::class, FilamentInfoWidget::class])
        ->and($panel->getAuthMiddleware())->toBe([Authenticate::class])
        // Filament puts its own panel marker first.
        ->and($panel->getMiddleware())->toBe([
            'panel:admin', EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, AuthenticateSession::class,
            ShareErrorsFromSession::class, PreventRequestForgery::class, SubstituteBindings::class,
            DisableBladeIconComponents::class, DispatchServingFilamentEvent::class,
        ])
        ->and($panel->getResourceDirectories())->toBe([app_path('Filament/Resources')])
        ->and($panel->getResourceNamespaces())->toBe(['App\Filament\Resources'])
        ->and($panel->getPageDirectories())->toBe([app_path('Filament/Pages')])
        ->and($panel->getWidgetDirectories())->toBe([app_path('Filament/Widgets')]);
});

it('uses amber as the primary color', function (): void {
    expect(present(Filament::getPanel('admin'))->getColors()['primary'])->toBe(Color::Amber);
});
