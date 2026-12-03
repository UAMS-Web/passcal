<?php

declare(strict_types=1);

namespace Passcal\Statamic;

use Passcal\Statamic\Tags\Passcal;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    protected $tags = [
        Passcal::class,
    ];

    public function bootAddon(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/passcal.php', 'statamic-passcal');

        $this->publishes([
            __DIR__.'/../config/passcal.php' => config_path('statamic-passcal.php'),
        ], 'statamic-passcal-config');
    }
}
