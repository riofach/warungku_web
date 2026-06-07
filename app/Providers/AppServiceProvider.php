<?php

namespace App\Providers;

use App\Services\Payment\DuitkuGateway;
use App\Services\Payment\PaymentGateway;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Active payment gateway binding.
        // Switched to PakasirGateway in U5 of the Pakasir migration plan.
        $this->app->bind(PaymentGateway::class, DuitkuGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force HTTPS if APP_URL starts with https
        // This is crucial for Ngrok to work properly with mixed content restrictions
        if (str_contains(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
