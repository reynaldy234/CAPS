<?php

namespace App\Providers;

use App\Events\OrderPlaced;
use App\Listeners\NotifyOwnersOfNewOrder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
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
        if ($this->app->environment('production') || isset($_ENV['VERCEL']) || getenv('VERCEL')) {
            URL::forceScheme('https');
        }

        Event::listen(OrderPlaced::class, NotifyOwnersOfNewOrder::class);
    }
}
