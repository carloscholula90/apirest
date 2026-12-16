<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de logotipos que se eligen en Oferta de asignaturas para el acta.
 * grupos.logoSep guarda el nombre del archivo (columna archivo), así que ese nombre no cambia nunca.
 * Se cargan los 7 logotipos que la pantalla tenía fijos; sus imágenes siguen en /secciones/img/logos
 * hasta que se vuelvan a subir por la API.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('logotipos')) {
            return;
        }

        Schema::create('logotipos', function (Blueprint $table) {
            $table->increments('idLogotipo');
            $table->string('descripcion', 100)->comment('Nombre para mostrar, en mayúsculas');
            $table->string('archivo', 60)->unique()->comment('Nombre del archivo; es el valor que guarda grupos.logoSep');
            $table->tinyInteger('activo')->default(1)->comment('1 = se puede elegir en Oferta de asignaturas');
            $table->dateTime('fechaAlta')->useCurrent();
            $table->dateTime('fechaModificacion')->nullable();
        });

        $logos = [];
        foreach (['01', '02', '03', '04', '05', '06', '07'] as $n) {
            $logos[] = ['descripcion' => 'LOGOTIPO SEP ' . $n, 'archivo' => 'logo-sep-ajustado-' . $n . '.png', 'activo' => 1];
        }
        DB::table('logotipos')->insert($logos);
    }

    public function down(): void
    {
        Schema::dropIfExists('logotipos');
    }
};
