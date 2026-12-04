<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * The passcal:dev-user command: App\Console\Commands\DevUser.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The password's string cast: the option is already a string.
 */
it('refuses outside the local environment', function (): void {
    expect(runCommand('passcal:dev-user'))->toBe([1, ['Refusing: not a local environment.']])
        ->and(User::count())->toBe(0);
});

it('creates the developer admin and prints the login', function (): void {
    $this->app['env'] = 'local';

    expect(runCommand('passcal:dev-user'))->toBe([0, [
        'Developer login ready:',
        '  URL:      '.url('/admin'),
        '  Email:    dev@passcal.test',
        '  Password: dev-passcal',
    ]]);

    $user = User::sole();
    expect([$user->email, $user->name, $user->username, (bool) $user->is_admin])
        ->toBe(['dev@passcal.test', 'PassCal Developer', 'dev', true])
        ->and(Hash::check('dev-passcal', $user->password))->toBeTrue();
});

it('resets the same user to a given password', function (): void {
    $this->app['env'] = 'local';
    runCommand('passcal:dev-user');

    expect(runCommand('passcal:dev-user', ['--password' => 'another-one'])[1][3])->toBe('  Password: another-one')
        ->and(Hash::check('another-one', User::sole()->password))->toBeTrue();
});
