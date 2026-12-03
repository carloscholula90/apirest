<?php

namespace App\Providers;

use Illuminate\Support\Facades\Log;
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
        $this->revisarUrlReportes();
    }

    /**
     * Avisa en el log si la URL de reportes no corresponde al servidor donde corre la API: falta
     * SIAWEB_REPORTES_URL en el .env, o la API de producción apunta a reportes.pruebas (o al revés).
     * Solo revisa peticiones a *.siaweb.com.mx, así el entorno local y las pruebas no la disparan.
     */
    private function revisarUrlReportes(): void
    {
        if ($this->app->runningInConsole()) {
            return;
        }

        $host = strtolower((string) request()->getHost());
        if (!str_ends_with($host, 'siaweb.com.mx')) {
            return;
        }

        $url = (string) config('siaweb.reportes_url');
        $hostEsPruebas = str_contains($host, 'pruebas');
        $urlEsPruebas = str_contains($url, 'pruebas');

        if ($url === '' || $hostEsPruebas !== $urlEsPruebas) {
            Log::critical('SIAWEB_REPORTES_URL no corresponde a este servidor', [
                'host' => $host,
                'reportes_url' => $url ?: '(vacía)',
            ]);
        }
    }
}
