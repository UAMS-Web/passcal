<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Microsoft Entra single sign-on: availability by tenant, and how the callback
 * matches, binds and refuses identities.
 */
beforeEach(function (): void {
    config([
        'passcal.sso.enabled' => true,
        'services.azure.tenant' => 'a1b2c3d4-0000-0000-0000-000000000000',
    ]);
});

function entraUser(string $email, string $name = 'Entra User'): SocialiteUser
{
    return (new SocialiteUser)->map([
        'id' => 'oid-'.$email, 'nickname' => null, 'name' => $name, 'email' => $email,
    ]);
}

function ssoJane(): User
{
    return User::create([
        'name' => 'Jane', 'username' => 'jdoe', 'email' => 'jdoe@uams.edu', 'password' => 'x',
    ]);
}

it('is unavailable without a tenant', function (): void {
    config(['services.azure.tenant' => null]);

    $this->get('/auth/microsoft')->assertStatus(503);
    $this->get('/auth/microsoft/callback?code=x&state=y')->assertStatus(503);
});

it('is unavailable on a shared tenant endpoint', function (): void {
    foreach (['common', 'organizations', 'consumers', 'Common'] as $tenant) {
        config(['services.azure.tenant' => $tenant]);

        $this->get('/auth/microsoft')->assertStatus(503);
    }
});

it('still answers 404 while disabled', function (): void {
    config(['passcal.sso.enabled' => false, 'services.azure.tenant' => null]);

    $this->get('/auth/microsoft')->assertNotFound();
});

it('matches an existing user by email in the callback', function (): void {
    $existing = ssoJane();
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('jdoe@uams.edu'));

    $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

    $this->assertAuthenticatedAs($existing);
    expect(User::count())->toBe(1);
});

it('does not match a user by username in the callback', function (): void {
    $existing = ssoJane();
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('jdoe@other.example'));

    $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

    $this->assertAuthenticated();
    expect(auth()->user()->is($existing))->toBeFalse()
        ->and(User::count())->toBe(2);
});

it('refuses an identity without an email', function (): void {
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser(''));

    $this->get('/auth/microsoft/callback')->assertForbidden();

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

it('binds the Entra object id on first sign-in', function (): void {
    $existing = ssoJane();
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('jdoe@uams.edu'));

    $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

    expect($existing->fresh()->entra_id)->toBe('oid-jdoe@uams.edu');
});

it('signs in a bound object id even when the email changed', function (): void {
    $existing = ssoJane();
    $existing->forceFill(['entra_id' => 'oid-jdoe@uams.edu'])->save();
    $renamed = entraUser('jane.doe@uams.edu')->map(['id' => 'oid-jdoe@uams.edu']);
    Socialite::shouldReceive('driver->user')->once()->andReturn($renamed);

    $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

    $this->assertAuthenticatedAs($existing);
    expect(User::count())->toBe(1);
});

it('refuses an email bound to a different object id', function (): void {
    $existing = ssoJane();
    $existing->forceFill(['entra_id' => 'oid-someone-else'])->save();
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('jdoe@uams.edu'));

    $this->get('/auth/microsoft/callback')->assertForbidden();

    $this->assertGuest();
    expect($existing->fresh()->entra_id)->toBe('oid-someone-else');
});

it('records the object id on a new account', function (): void {
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('new@uams.edu'));

    $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

    expect(User::firstWhere('email', 'new@uams.edu')->entra_id)->toBe('oid-new@uams.edu');
});

it('refuses an identity without an object id', function (): void {
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('jdoe@uams.edu')->map(['id' => '']));

    $this->get('/auth/microsoft/callback')->assertForbidden();

    $this->assertGuest();
});
