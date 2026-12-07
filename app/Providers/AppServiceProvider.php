<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        RateLimiter::for('acceso-institucional', function (Request $request): array {
            $correo = $request->input('correoInstitucional');
            $correo = is_string($correo) ? Str::lower(trim($correo)) : '';

            return [
                Limit::perMinute(5)->by('cuenta:'.hash('sha256', $correo.'|'.$request->ip())),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });
    }
}
