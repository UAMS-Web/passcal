<?php

declare(strict_types=1);

// cspell:ignore PASSCAL

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;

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
 * Matching: by the Entra object id once bound, otherwise by the email Entra
 * asserts (binding the id on that first sign-in), and nothing else. The LiveWhale import
 * preserved usernames (the UAMS mailbox local-parts), but matching on a
 * local-part would let an identity whose local-part collides sign in as that
 * user. New users get an account with no group roles — a group admin assigns
 * roles in the panel.
 */
class SsoController extends Controller
{
    /** Entra endpoints that are not a single tenant. */
    private const array SHARED_TENANTS = ['common', 'organizations', 'consumers'];

    public function redirect(): RedirectResponse
    {
        $this->ensureAvailable();

        return Socialite::driver('azure')->redirect();
    }

    public function callback(): RedirectResponse
    {
        $this->ensureAvailable();

        $azure = Socialite::driver('azure')->user();
        $email = $azure->getEmail();

        abort_if(blank($email), 403, 'Entra ID did not assert an email address for this account.');

        // Entra ids are strings already; the cast only guards a provider that returns another scalar.
        // @pest-mutate-ignore: RemoveStringCast
        $objectId = (string) $azure->getId();

        abort_if(blank($objectId), 403, 'Entra ID did not assert an object id for this account.');

        // The object id is the stable identity: it survives a renamed or
        // reissued email. An account with no bound id is matched by email once,
        // and the id is bound on that first sign-in. entra_id is not mass
        // assignable, so a form cannot set it.
        $user = User::where('entra_id', $objectId)->first();

        if ($user === null) {
            $user = User::where('email', $email)->first();

            abort_if(
                $user !== null && filled($user->entra_id),
                403,
                'This account is bound to a different Entra ID identity.',
            );

            $user?->forceFill(['entra_id' => $objectId])->save();
        }

        // The local-part is a display convenience. A collision with an
        // imported username is not an identity match, so leave it empty.
        // The address is a non-blank string here, so the cast changes nothing.
        // @pest-mutate-ignore: RemoveStringCast
        $username = Str::before((string) $email, '@');

        if ($user === null) {
            $user = new User([
                'name' => $azure->getName() ?: $email,
                'username' => User::where('username', $username)->exists() ? null : $username,
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
            ]);
            $user->entra_id = $objectId;
            // Signing in with remember-me saves the user to store the token, so the save is also
            // done there.
            // @pest-mutate-ignore: RemoveMethodCall
            $user->save();
        }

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
        abort_unless(config()->boolean('passcal.sso.enabled'), 404);

        $tenant = strtolower(trim(config()->string('services.azure.tenant', '')));

        abort_if(
            $tenant === '' || in_array($tenant, self::SHARED_TENANTS, true),
            503,
            'SSO is not configured for a single Entra ID tenant.',
        );
    }
}
