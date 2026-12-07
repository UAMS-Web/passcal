<?php

/**
 * Structural rules the code is meant to keep, each with a control that must fail.
 */

declare(strict_types=1);

// cspell:ignore passcal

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

it('fails each rule on a known violation', function (Closure $rule): void {
    expect($rule)->toThrow('Expecting');
})->with([
    // Pest marks OppositeExpectation internal, but `->not` is its documented API.
    'debugging calls' => [expect(['count'])->not->toBeUsed(...)], // @phpstan-ignore method.internalClass
    'models reaching out' => [fn () => expect('App\Models')->not->toUse('Illuminate\Database')],
    'services reaching out' => [fn () => expect('App\Services')->not->toUse('Illuminate\Support')],
    'controllers reaching out' => [fn () => expect('App\Http')->not->toUse('App\Models')],
    // Pest marks OppositeExpectation internal, but `->not` is its documented API.
    'strict types' => [expect('App')->not->toUseStrictTypes(...)], // @phpstan-ignore method.internalClass
]);
