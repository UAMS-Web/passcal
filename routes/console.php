<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

// Linked external calendars refresh hourly (matching LiveWhale's cadence).
Schedule::command('passcal:sync-calendars')->hourly()->withoutOverlapping();
