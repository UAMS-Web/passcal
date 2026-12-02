<?php

declare(strict_types=1);

namespace App\Providers;

use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Azure\Provider;
use App\Observers\EventObserver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(function (SocialiteWasCalled $event): void {
            $event->extendSocialite('azure', Provider::class);
        });

        \App\Models\Event::observe(EventObserver::class);
    }
}
