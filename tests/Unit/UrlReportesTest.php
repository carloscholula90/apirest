<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * La URL de reportes vive en el .env de cada servidor (SIAWEB_REPORTES_URL, ver config/siaweb.php).
 * Si alguien vuelve a escribirla a mano en el código, el mismo archivo ya no sirve para pruebas y producción.
 */
class UrlReportesTest extends TestCase
{
    public function test_ningun_archivo_de_app_escribe_a_mano_la_url_de_reportes(): void
    {
        $base = dirname(__DIR__, 2);
        $hallazgos = [];

        $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/app'));
        foreach ($archivos as $archivo) {
            if ($archivo->getExtension() !== 'php') {
                continue;
            }
            foreach (file($archivo->getPathname()) as $i => $linea) {
                if (preg_match('#reportes\.(pruebas\.)?siaweb\.com\.mx#i', $linea)) {
                    $hallazgos[] = substr($archivo->getPathname(), strlen($base) + 1).':'.($i + 1);
                }
            }
        }

        $this->assertSame(
            [],
            $hallazgos,
            "Usa config('siaweb.reportes_url') en lugar de escribir la URL de reportes:\n".implode("\n", $hallazgos)
        );
    }
}
