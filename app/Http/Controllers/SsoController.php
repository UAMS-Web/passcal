<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

/**
 * Entra ID OIDC sign-in (PLAN §4e). Inactive until PASSCAL_SSO_ENABLED=true
 * and the shared Entra app registration credentials are set — see
 * config/passcal.php for the UAMS IT activation steps.
 *
 * Both routes also stay closed (503) until PASSCAL_GRAPH_TENANT_ID names a
 * single tenant: the Socialite Azure provider falls back to the shared
 * `common` endpoint otherwise, which accepts an account from any Entra tenant
 * or personal Microsoft account.
 *
 * Matching: by the email Entra asserts, and nothing else. The LiveWhale import
 * preserved usernames (the UAMS mailbox local-parts), but matching on a
 * local-part would let an identity whose local-part collides sign in as that
 * user. New users get an account with no group roles — a group admin assigns
 * roles in the panel.
 */
class SsoController extends Controller
{
    /** Entra endpoints that are not a single tenant. */
    private const array SHARED_TENANTS = ['common', 'organizations', 'consumers'];

    public function redirect()
    {
        $this->ensureAvailable();

        return Socialite::driver('azure')->redirect();
    }

    public function callback()
    {
        $this->ensureAvailable();

        $azure = Socialite::driver('azure')->user();
        $email = $azure->getEmail();

        abort_if(blank($email), 403, 'Entra ID did not assert an email address for this account.');

        $user = User::where('email', $email)->first();

        // The local-part is a display convenience. A collision with an
        // imported username is not an identity match, so leave it empty.
        $username = Str::before((string) $email, '@');

        $user ??= User::create([
            'name' => $azure->getName() ?: $email,
            'username' => User::where('username', $username)->exists() ? null : $username,
            'email' => $email,
            'password' => Hash::make(Str::random(40)),
        ]);

        Auth::login($user, remember: true);

        return redirect()->intended('/admin');
    }

    /**
     * 404 while SSO is switched off; 503 while it is on but the tenant is unset
     * or one of the shared endpoints, so nobody is sent to a sign-in that would
     * accept any Microsoft account.
     */
    private function ensureAvailable(): void
    {
        abort_unless(config('passcal.sso.enabled'), 404);

        $tenant = strtolower(trim((string) config('services.azure.tenant')));

        abort_if(
            $tenant === '' || in_array($tenant, self::SHARED_TENANTS, true),
            503,
            'SSO is not configured for a single Entra ID tenant.',
        );
    }
}
