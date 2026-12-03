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
 * Matching: by email first, then by username (the LiveWhale import preserved
 * usernames, which at UAMS are the mailbox local-parts). New users get an
 * account with no group roles — a group admin assigns roles in the panel.
 */
class SsoController extends Controller
{
    public function redirect()
    {
        abort_unless(config('passcal.sso.enabled'), 404);

        return Socialite::driver('azure')->redirect();
    }

    public function callback()
    {
        abort_unless(config('passcal.sso.enabled'), 404);

        $azure = Socialite::driver('azure')->user();
        $email = $azure->getEmail() ?? $azure->getNickname();

        $user = User::where('email', $email)
            ->orWhere('username', Str::before((string) $email, '@'))
            ->first();

        $user ??= User::create([
            'name' => $azure->getName() ?: $email,
            'username' => Str::before((string) $email, '@'),
            'email' => $email,
            'password' => Hash::make(Str::random(40)),
        ]);

        Auth::login($user, remember: true);

        return redirect()->intended('/admin');
    }
}
