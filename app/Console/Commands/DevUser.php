<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Local-development convenience: create or reset the developer admin login.
 * Refuses to run outside the local environment.
 */
class DevUser extends Command
{
    protected $signature = 'passcal:dev-user {--password=dev-passcal : Password to set}';

    protected $description = 'Create/reset the local developer admin user (local env only)';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Refusing: not a local environment.');

            return self::FAILURE;
        }

        // The option is already a string when given or defaulted.
        // @pest-mutate-ignore: RemoveStringCast
        $password = (string) $this->option('password');

        $user = User::updateOrCreate(['email' => 'dev@passcal.test'], [
            'name' => 'PassCal Developer',
            'username' => 'dev',
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);

        $this->info('Developer login ready:');
        $this->line('  URL:      '.url('/admin'));
        $this->line('  Email:    '.$user->email);
        $this->line("  Password: {$password}");

        return self::SUCCESS;
    }
}
