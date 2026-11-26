<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Llaves de acceso (WebAuthn) de los profesores y bitácora de las firmas de calificaciones.
 *
 * - llaveAccesoProfesor: relaciona el uid con el identificador alfanumérico de la llave que el
 *   dispositivo aprobó al registrarla. Las siguientes firmas se validan contra esta relación.
 * - bitacoraFirmaCalificaciones: un renglón por cada intento de firma (aprobado o rechazado) con su fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('llaveAccesoProfesor', function (Blueprint $table) {
            $table->increments('idLlave');
            $table->unsignedInteger('uid')->comment('Profesor dueño de la llave (persona.uid)');
            $table->string('credentialId', 255)->comment('Identificador alfanumérico (base64url) de la llave aprobada');
            $table->text('llavePublica')->nullable()->comment('Llave pública de la credencial, para verificar la firma');
            $table->unsignedInteger('contadorFirmas')->default(0)->comment('Contador que reporta el dispositivo en cada firma');
            $table->string('dispositivo', 100)->nullable()->comment('Descripción del dispositivo, p. ej. WINDOWS HELLO');
            $table->boolean('activo')->default(true);
            $table->dateTime('fechaRegistro')->useCurrent()->comment('Cuándo se aprobó y guardó la llave');
            $table->dateTime('fechaUltimoUso')->nullable()->comment('Última firma aprobada con esta llave');

            $table->unique('credentialId', 'uq_llaveAcceso_credential');
            $table->index('uid', 'idx_llaveAcceso_uid');
            $table->foreign('uid', 'fk_llaveAcceso_persona')->references('uid')->on('persona')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        Schema::create('bitacoraFirmaCalificaciones', function (Blueprint $table) {
            $table->bigIncrements('idFirma');
            $table->unsignedInteger('uid')->comment('Profesor que firmó (persona.uid)');
            $table->unsignedInteger('idLlave')->nullable()->comment('Llave usada; nulo si el identificador no se reconoció');
            $table->string('credentialId', 255)->comment('Identificador que mandó el dispositivo, tal cual');
            $table->integer('grupoSec')->comment('Grupo de las calificaciones firmadas');
            $table->unsignedTinyInteger('parcial')->comment('Parcial firmado; 0 = calificación final directa');
            $table->string('folio', 40)->nullable()->comment('Folio de la firma, solo si fue aprobada');
            $table->enum('resultado', ['APROBADA', 'RECHAZADA']);
            $table->string('motivo', 200)->nullable()->comment('Por qué se rechazó');
            $table->string('ip', 45)->nullable();
            $table->dateTime('fechaFirma')->useCurrent()->comment('Fecha y hora del intento de firma');

            $table->unique('folio', 'uq_bitacoraFirma_folio');
            $table->index(['uid', 'fechaFirma'], 'idx_bitacoraFirma_uid_fecha');
            $table->index('grupoSec', 'idx_bitacoraFirma_grupo');
            $table->foreign('idLlave', 'fk_bitacoraFirma_llave')->references('idLlave')->on('llaveAccesoProfesor')
                ->onDelete('restrict')->onUpdate('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacoraFirmaCalificaciones');
        Schema::dropIfExists('llaveAccesoProfesor');
    }
};
