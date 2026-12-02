<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class SsoTenantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'passcal.sso.enabled' => true,
            'services.azure.tenant' => 'a1b2c3d4-0000-0000-0000-000000000000',
        ]);
    }

    private function entraUser(string $email, string $name = 'Entra User'): SocialiteUser
    {
        return (new SocialiteUser)->map([
            'id' => 'oid-'.$email, 'nickname' => null, 'name' => $name, 'email' => $email,
        ]);
    }

    public function test_sso_is_unavailable_without_a_tenant(): void
    {
        config(['services.azure.tenant' => null]);

        $this->get('/auth/microsoft')->assertStatus(503);
        $this->get('/auth/microsoft/callback?code=x&state=y')->assertStatus(503);
    }

    public function test_sso_is_unavailable_on_a_shared_tenant_endpoint(): void
    {
        foreach (['common', 'organizations', 'consumers', 'Common'] as $tenant) {
            config(['services.azure.tenant' => $tenant]);

            $this->get('/auth/microsoft')->assertStatus(503);
        }
    }

    public function test_sso_still_404s_while_disabled(): void
    {
        config(['passcal.sso.enabled' => false, 'services.azure.tenant' => null]);

        $this->get('/auth/microsoft')->assertNotFound();
    }

    public function test_callback_matches_an_existing_user_by_email(): void
    {
        $existing = User::create([
            'name' => 'Jane', 'username' => 'jdoe', 'email' => 'jdoe@uams.edu', 'password' => 'x',
        ]);
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->entraUser('jdoe@uams.edu'));

        $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

        $this->assertAuthenticatedAs($existing);
        $this->assertSame(1, User::count());
    }

    public function test_callback_does_not_match_a_user_by_username(): void
    {
        $existing = User::create([
            'name' => 'Jane', 'username' => 'jdoe', 'email' => 'jdoe@uams.edu', 'password' => 'x',
        ]);
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->entraUser('jdoe@other.example'));

        $this->get('/auth/microsoft/callback')->assertRedirect('/admin');

        $this->assertAuthenticated();
        $this->assertFalse(auth()->user()->is($existing));
        $this->assertSame(2, User::count());
    }

    public function test_callback_refuses_an_identity_without_an_email(): void
    {
        Socialite::shouldReceive('driver->user')->once()->andReturn($this->entraUser(''));

        $this->get('/auth/microsoft/callback')->assertForbidden();

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }
}
