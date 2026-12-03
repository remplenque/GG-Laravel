<?php

namespace App\Providers;

use App\Database\NeonPostgresConnector;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Postgres con el endpoint de Neon en el DSN (la libpq de Vercel no
        // tiene SNI). Ver App\Database\NeonPostgresConnector.
        $this->app->bind('db.connector.pgsql', NeonPostgresConnector::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // En producción todo va por HTTPS (enlaces, assets y formularios).
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Fechas en el idioma de la app ("Lunes 9 de noviembre").
        Carbon::setLocale(config('app.locale'));
        CarbonImmutable::setLocale(config('app.locale'));

        RateLimiter::for('ia', fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('ia-rutinas', fn (Request $request) => Limit::perMinute(5)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // API: 120 peticiones por minuto por cuenta (o por IP sin token), y
        // para entrar o crear cuenta 5 intentos por minuto por correo y 20
        // por IP, para frenar a quien prueba contraseñas.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('api-auth', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);
    }
}
