<?php

declare(strict_types=1);

// cspell:ignore passcal jdoe

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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
    expect(present(auth()->user())->is($existing))->toBeFalse()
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

    expect(stored($existing)->entra_id)->toBe('oid-jdoe@uams.edu');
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
    expect(stored($existing)->entra_id)->toBe('oid-someone-else');
});

it('records the object id on a new account', function (): void {
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('new@uams.edu'));

    $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

    expect(User::where('email', 'new@uams.edu')->firstOrFail()->entra_id)->toBe('oid-new@uams.edu');
});

it('refuses an identity without an object id', function (): void {
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('jdoe@uams.edu')->map(['id' => '']));

    $this->get('/auth/microsoft/callback')->assertForbidden();

    $this->assertGuest();
});

it('sends the browser to Entra to sign in', function (): void {
    Socialite::shouldReceive('driver->redirect')->once()->andReturn(redirect('https://login.example.test/authorize'));

    $this->get('/auth/microsoft')->assertRedirect('https://login.example.test/authorize');
});

it('ignores spaces around the tenant when it checks for a shared endpoint', function (): void {
    config(['services.azure.tenant' => ' common ']);

    $this->get('/auth/microsoft')->assertStatus(503);
});

it('names a new account after the identity, or its address when it has no name', function (string $name, string $expected): void {
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('new@uams.edu', $name));

    $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

    expect(User::where('email', 'new@uams.edu')->firstOrFail()->name)->toBe($expected);
})->with([
    'a name' => ['Nora New', 'Nora New'],
    'no name' => ['', 'new@uams.edu'],
]);

it('gives a new account the address local-part as its username unless it is taken', function (): void {
    ssoJane();
    Socialite::shouldReceive('driver->user')->twice()->andReturn(entraUser('fresh@uams.edu'), entraUser('jdoe@other.example'));

    $this->get('/auth/microsoft/callback');
    $this->get('/auth/microsoft/callback');

    expect(User::where('email', 'fresh@uams.edu')->firstOrFail()->username)->toBe('fresh')
        ->and(User::where('email', 'jdoe@other.example')->firstOrFail()->username)->toBeNull();
});

it('gives a new account a random 40 character password', function (): void {
    $lengths = [];
    Str::createRandomStringsUsing(function (int $length) use (&$lengths): string {
        $lengths[] = $length;

        return str_repeat('x', $length);
    });
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('new@uams.edu'));

    try {
        $this->get('/auth/microsoft/callback')->assertRedirect('/admin');
    } finally {
        Str::createRandomStringsNormally();
    }

    expect($lengths)->toContain(40)
        ->and(Hash::check(str_repeat('x', 40), User::where('email', 'new@uams.edu')->firstOrFail()->password))->toBeTrue();
});

it('remembers the browser it signs in', function (): void {
    ssoJane();
    Socialite::shouldReceive('driver->user')->once()->andReturn(entraUser('jdoe@uams.edu'));

    $this->get('/auth/microsoft/callback')->assertCookie(Auth::guard()->getRecallerName());
});
