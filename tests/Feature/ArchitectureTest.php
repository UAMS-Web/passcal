<?php

/**
 * Structural rules the code is meant to keep, each with a control that must fail.
 */

declare(strict_types=1);

// cspell:ignore passcal

use PHPUnit\Framework\ExpectationFailedException;

arch('shipped code does not call debugging or process-ending functions')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'die', 'exit', 'eval', 'ray'])
    ->not->toBeUsed();

arch('models do not reach into HTTP or the admin panel')
    ->expect('App\Models')
    ->not->toUse(['App\Http', 'App\Filament']);

arch('services do not reach into HTTP or the admin panel')
    ->expect('App\Services')
    ->not->toUse(['App\Http', 'App\Filament']);

arch('controllers do not reach into the admin panel')
    ->expect('App\Http')
    ->not->toUse('App\Filament');

arch('every application file declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

it('fails a rule on a known violation', function (): void {
    expect(fn () => expect('App\Models')->not->toUse('Illuminate\Database'))
        ->toThrow(ExpectationFailedException::class);
});
