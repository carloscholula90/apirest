<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * horarioProfesor tiene llave (uid, secuencia, fechaInicio, horaInicio, horaFin, idTipoBloque), sin diaSemana:
 * el mismo bloque (horas, vigencia y tipo) en dos días distintos chocaba, por ejemplo NO DISPONIBLE lunes y martes
 * de 08:00 a 08:50. Se agrega diaSemana a la llave. secuencia sigue siendo la del empleado (FK a empleado).
 * Solo MySQL; si la llave ya incluye diaSemana no hace nada.
 */
return new class extends Migration
{
    private $sinDia = ['uid', 'secuencia', 'fechaInicio', 'horaInicio', 'horaFin', 'idTipoBloque'];
    private $conDia = ['uid', 'secuencia', 'diaSemana', 'fechaInicio', 'horaInicio', 'horaFin', 'idTipoBloque'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' || !Schema::hasTable('horarioProfesor')) {
            return;
        }

        if (in_array('diaSemana', $this->llave(), true)) {
            return;
        }

        DB::statement('ALTER TABLE horarioProfesor DROP PRIMARY KEY, ADD PRIMARY KEY (`'.implode('`, `', $this->conDia).'`)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql' || !Schema::hasTable('horarioProfesor')) {
            return;
        }

        if (!in_array('diaSemana', $this->llave(), true)) {
            return;
        }

        // Falla si ya hay bloques que solo se distinguen por el día; hay que borrarlos antes
        DB::statement('ALTER TABLE horarioProfesor DROP PRIMARY KEY, ADD PRIMARY KEY (`'.implode('`, `', $this->sinDia).'`)');
    }

    private function llave(): array
    {
        return collect(DB::select("SHOW KEYS FROM horarioProfesor WHERE Key_name = 'PRIMARY'"))
            ->sortBy('Seq_in_index')
            ->pluck('Column_name')
            ->all();
    }
};
