<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Folio de un solo uso: cada firma aprobada ampara un solo guardado de calificaciones
 * (una nota o todas). Al guardar se llena fechaUso; un folio con fechaUso ya no se acepta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bitacoraFirmaCalificaciones', function (Blueprint $table) {
            $table->dateTime('fechaUso')->nullable()->after('fechaFirma')
                ->comment('Cuándo se usó el folio para guardar; nulo = sin usar');
        });
    }

    public function down(): void
    {
        Schema::table('bitacoraFirmaCalificaciones', function (Blueprint $table) {
            $table->dropColumn('fechaUso');
        });
    }
};
