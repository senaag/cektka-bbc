<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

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
        if (! in_array((string) config('school.level'), ['SD', 'SMP', 'SMA', 'SMK'], true)) {
            throw new \RuntimeException('Konfigurasi SCHOOL_LEVEL tidak valid. Gunakan SD, SMP, SMA, atau SMK.');
        }

        RateLimiter::for('result-lookup', fn (Request $request) => Limit::perMinute(8)->by($request->ip()));
        RateLimiter::for('admin-login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }
}
