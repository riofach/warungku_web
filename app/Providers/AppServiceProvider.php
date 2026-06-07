<?php

namespace App\Providers;

use App\Services\Payment\PakasirGateway;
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
        // Active payment gateway. Pakasir per migration plan U5.
        // Duitku tetap dapat dipanggil eksplisit di WebhookController@handle
        // selama route legacy /webhook/payment masih aktif.
        $this->app->bind(PaymentGateway::class, PakasirGateway::class);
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
