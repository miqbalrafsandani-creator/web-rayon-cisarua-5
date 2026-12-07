<?php

namespace App\Providers;

use App\Support\CurrentRayon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped (bukan singleton): konteks rayon hanya berlaku dalam satu
        // request/job. Pada runtime proses panjang (mis. Octane), instance
        // scoped dibersihkan di batas antar-request sehingga konteks rayon
        // tidak terbawa ke request berikutnya.
        $this->app->scoped(CurrentRayon::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('login')).'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });
    }
}
