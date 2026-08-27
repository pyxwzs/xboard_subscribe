<?php

namespace App\Providers;

use App\Support\ProtocolManager;
use App\Support\Setting;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Setting::class, fn () => new Setting());

        $this->app->scoped('protocols.manager', function ($app) {
            return new ProtocolManager($app);
        });

        $this->app->scoped('protocols.flags', function ($app) {
            return $app->make('protocols.manager')->getAllFlags();
        });
    }

    public function boot(): void
    {
        $this->app->make('protocols.manager')->registerAllProtocols();
    }
}
