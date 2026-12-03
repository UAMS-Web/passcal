<?php

/**
 * Pest configuration for a Laravel or Statamic application.
 */

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Feature tests boot the application through Tests\TestCase. Unit tests do
 * not: Pest's default base is PHPUnit's own TestCase, which is what a unit
 * test of a plain class needs, and booting the framework for it only costs
 * time. A unit test that needs the container declares
 * `uses(Tests\TestCase::class);` in its own file.
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
