<?php

declare(strict_types=1);

return [

    // Base URL of the PassCal instance.
    'base_url' => env('PASSCAL_BASE_URL', 'https://calendar.uams.edu'),

    // Seconds to cache fetched events server-side.
    'cache_ttl' => env('PASSCAL_CACHE_TTL', 300),

];
