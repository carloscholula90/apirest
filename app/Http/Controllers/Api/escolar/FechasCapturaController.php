<?php

namespace App\Http\Controllers\Api\escolar;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Ventanas de captura de calificaciones por nivel, periodo y parcial (tabla fechasCaptura).
 * La captura de calificaciones solo deja capturar el parcial cuya ventana está abierta hoy (hora de México).
 */
class FechasCapturaController extends Controller
{
    private const ZONA = 'America/Mexico_City';

    /**
     * GET /fechascaptura/{idNivel}/{idPeriodo}
     * Ventanas del nivel y periodo con su estado de hoy: ABIERTO, CERRADO o PROXIMO.
     */
    public function show($idNivel, $idPeriodo)
    {
        if (!$this->periodoExiste((int) $idNivel, (int) $idPeriodo)) {
            return $this->returnEstatus('El periodo no existe para ese nivel', 404, null);
        }

        return $this->returnData('fechasCaptura', $this->consultar((int) $idNivel, (int) $idPeriodo), 200);
    }

    /**
     * PUT /fechascaptura/{idNivel}/{idPeriodo}
     * Body: {"fechas": [{"parcial": 1, "fechaInicio": "2026-09-21", "fechaFin": "2026-09-27"}, ...]}
     * Reemplaza todas las ventanas del nivel y periodo. Cada parcial debe terminar antes de que empiece el siguiente.
     */
    public function update(Request $request, $idNivel, $idPeriodo)
    {
        $idNivel = (int) $idNivel;
        $idPeriodo = (int) $idPeriodo;

        $validator = Validator::make($request->all(), [
            'fechas' => 'present|array|max:3',
            'fechas.*.parcial' => 'required|integer|between:1,3|distinct',
            'fechas.*.fechaInicio' => 'required|date_format:Y-m-d',
            'fechas.*.fechaFin' => 'required|date_format:Y-m-d',
        ], [
            'fechas.*.parcial.between' => 'El parcial va de 1 a 3.',
            'fechas.*.parcial.distinct' => 'Un parcial aparece más de una vez.',
            'fechas.*.fechaInicio.date_format' => 'Las fechas van con el formato AAAA-MM-DD.',
            'fechas.*.fechaFin.date_format' => 'Las fechas van con el formato AAAA-MM-DD.',
        ]);
        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        if (!$this->periodoExiste($idNivel, $idPeriodo)) {
            return $this->returnEstatus('El periodo no existe para ese nivel', 404, null);
        }

        $fechas = collect($request->input('fechas'))->sortBy('parcial')->values();
        $errores = [];
        foreach ($fechas as $i => $f) {
            if ($f['fechaFin'] < $f['fechaInicio']) {
                $errores[] = 'En el parcial ' . $f['parcial'] . ' la fecha final es anterior a la inicial.';
            }
            $siguiente = $fechas[$i + 1] ?? null;
            if ($siguiente && $siguiente['fechaInicio'] <= $f['fechaFin']) {
                $errores[] = 'El parcial ' . $siguiente['parcial'] . ' empieza antes de que termine el parcial ' . $f['parcial'] . '.';
            }
        }
        if ($errores) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, ['fechas' => $errores]);
        }

        DB::transaction(function () use ($idNivel, $idPeriodo, $fechas) {
            DB::table('fechasCaptura')->where('idNivel', $idNivel)->where('idPeriodo', $idPeriodo)->delete();
            $ahora = Carbon::now(self::ZONA);
            foreach ($fechas as $f) {
                DB::table('fechasCaptura')->insert([
                    'idNivel' => $idNivel,
                    'idPeriodo' => $idPeriodo,
                    'parcial' => (int) $f['parcial'],
                    'fechaInicio' => $f['fechaInicio'],
                    'fechaFin' => $f['fechaFin'],
                    'fechaAlta' => $ahora,
                    'fechaModificacion' => $ahora,
                ]);
            }
        });

        return $this->returnData('fechasCaptura', $this->consultar($idNivel, $idPeriodo), 200);
    }

    /**
     * DELETE /fechascaptura/{idNivel}/{idPeriodo}/{parcial}
     * Quita la ventana de un parcial (sin ventana, ese parcial no se puede capturar).
     */
    public function destroy($idNivel, $idPeriodo, $parcial)
    {
        $borrados = DB::table('fechasCaptura')
            ->where('idNivel', (int) $idNivel)
            ->where('idPeriodo', (int) $idPeriodo)
            ->where('parcial', (int) $parcial)
            ->delete();

        if (!$borrados) {
            return $this->returnEstatus('No hay ventana de captura para ese parcial', 404, null);
        }

        return $this->returnEstatus('Ventana de captura eliminada', 200, null);
    }

    private function periodoExiste(int $idNivel, int $idPeriodo): bool
    {
        return DB::table('periodo')->where('idNivel', $idNivel)->where('idPeriodo', $idPeriodo)->exists();
    }

    private function consultar(int $idNivel, int $idPeriodo)
    {
        $hoy = Carbon::now(self::ZONA)->toDateString();

        return DB::table('fechasCaptura')
            ->where('idNivel', $idNivel)
            ->where('idPeriodo', $idPeriodo)
            ->orderBy('parcial')
            ->get()
            ->map(function ($f) use ($hoy) {
                $inicio = substr((string) $f->fechaInicio, 0, 10);
                $fin = substr((string) $f->fechaFin, 0, 10);
                return [
                    'parcial' => (int) $f->parcial,
                    'fechaInicio' => $inicio,
                    'fechaFin' => $fin,
                    'estado' => $hoy < $inicio ? 'PROXIMO' : ($hoy > $fin ? 'CERRADO' : 'ABIERTO'),
                ];
            });
    }
}
