<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retos de firma (WebAuthn): el servidor da un reto aleatorio para cada firma; el dispositivo lo firma y
 * la API lo verifica con la llave pública. Cada reto vale para un profesor, grupo y parcial, vence a los
 * pocos minutos y solo se puede usar una vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retoFirmaCalificaciones', function (Blueprint $table) {
            $table->string('reto', 64)->primary()->comment('Reto aleatorio en base64url (32 bytes)');
            $table->unsignedInteger('uid')->comment('Profesor que pidió el reto (persona.uid)');
            $table->integer('grupoSec')->comment('Grupo que se va a firmar');
            $table->unsignedTinyInteger('parcial')->comment('Parcial que se va a firmar; 0 = final directa');
            $table->dateTime('fechaCreacion')->useCurrent()->comment('Cuándo se dio el reto');
            $table->dateTime('fechaUso')->nullable()->comment('Cuándo se usó en una firma aprobada; nulo = sin usar');

            $table->index('fechaCreacion', 'idx_retoFirma_fecha');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retoFirmaCalificaciones');
    }
};
