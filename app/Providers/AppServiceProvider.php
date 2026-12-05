<?php

namespace App\Providers;

use App\Auth\JsonUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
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
        // Akun disimpan sebagai file JSON (lihat App\Services\UserStore), bukan di database
        Auth::provider('json-users', fn ($app) => new JsonUserProvider($app['hash']));

        // Batas request untuk route akun. Pakai limiter bernama dengan key sendiri, karena "throttle:N,1" biasa
        // memakai satu hitungan per IP untuk semua route (termasuk join-room), jadi saling menghabiskan jatah.
        RateLimiter::for('auth-forms', fn (Request $request) => Limit::perMinute(20)->by('auth-forms|' . $request->ip()));
        RateLimiter::for('username-tools', fn (Request $request) => Limit::perMinute(60)->by('username-tools|' . $request->ip()));
    }
}
