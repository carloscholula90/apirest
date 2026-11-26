<?php

namespace App\Http\Controllers\Api\tesoreria;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Orden en que se aplican los pagos a los servicios de cada nivel (tabla ordenCobroServicio).
 * Lo leen EstadoCuentaController, FichasController y ServicioController; los servicios sin
 * fila en la tabla se cobran al final.
 */
class OrdenCobroServicioController extends Controller
{
    /**
     * GET /ordencobroservicio/{idNivel}
     * Servicios del nivel en su orden de cobro.
     */
    public function show($idNivel)
    {
        if (!DB::table('nivel')->where('idNivel', (int) $idNivel)->exists()) {
            return $this->returnEstatus('El nivel no existe', 404, null);
        }

        $servicios = $this->consultar((int) $idNivel);

        return $this->returnData('ordenCobro', $servicios, 200);
    }

    /**
     * PUT /ordencobroservicio/{idNivel}
     * Body: {"servicios": [idServicio, ...]} en el orden deseado; el primero se cobra primero.
     * Reemplaza todo el orden del nivel y lo renumera 1, 2, 3...
     * Una lista vacía quita todos los servicios del orden (el nivel queda sin orden de cobro).
     */
    public function update(Request $request, $idNivel)
    {
        $idNivel = (int) $idNivel;

        $validator = Validator::make($request->all(), [
            'servicios' => 'present|array',
            'servicios.*' => 'required|integer|distinct',
        ], [
            'servicios.present' => 'Indica los servicios en el orden de cobro.',
            'servicios.*.distinct' => 'Un servicio aparece más de una vez.',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        if (!DB::table('nivel')->where('idNivel', $idNivel)->exists()) {
            return $this->returnEstatus('El nivel no existe', 404, null);
        }

        $ids = array_map('intval', $request->input('servicios'));

        $existentes = DB::table('servicio')->whereIn('idServicio', $ids)->pluck('idServicio')->map('intval')->all();
        $faltantes = array_values(array_diff($ids, $existentes));
        if ($faltantes) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, [
                'servicios' => ['No existen los servicios: ' . implode(', ', $faltantes) . '.'],
            ]);
        }

        // Solo los servicios de cobro SECUENCIAL entran al orden; los ESPECIFICO se pagan uno por uno
        $noSecuenciales = DB::table('servicio')
            ->whereIn('idServicio', $ids)
            ->where(function ($q) {
                $q->whereNull('tipoCobro')->orWhereRaw("UPPER(TRIM(tipoCobro)) <> 'SECUENCIAL'");
            })
            ->orderBy('idServicio')
            ->pluck('descripcion')
            ->map(function ($d) { return trim($d); })
            ->all();
        if ($noSecuenciales) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, [
                'servicios' => ['Solo se pueden agregar servicios de cobro SECUENCIAL. No lo son: ' . implode(', ', $noSecuenciales) . '.'],
            ]);
        }

        try {
            DB::transaction(function () use ($idNivel, $ids) {
                // Se borra y se vuelve a insertar: la llave es (idNivel, idServicio) y así no hay choques al renumerar
                DB::table('ordenCobroServicio')->where('idNivel', $idNivel)->delete();

                $filas = [];
                foreach ($ids as $i => $idServicio) {
                    $filas[] = ['idNivel' => $idNivel, 'idServicio' => $idServicio, 'orden' => $i + 1];
                }
                if ($filas) {
                    DB::table('ordenCobroServicio')->insert($filas);
                }
            });
        } catch (QueryException $e) {
            return $this->returnEstatus('No se pudo guardar el orden de cobro', 500, null);
        }

        return $this->returnData('ordenCobro', $this->consultar($idNivel), 200);
    }

    /**
     * GET /ordencobroservicio/{idNivel}/disponibles
     * Servicios SECUENCIAL que todavía no están en el orden del nivel, para agregarlos.
     */
    public function disponibles($idNivel)
    {
        $idNivel = (int) $idNivel;

        if (!DB::table('nivel')->where('idNivel', $idNivel)->exists()) {
            return $this->returnEstatus('El nivel no existe', 404, null);
        }

        $servicios = DB::table('servicio as s')
            ->whereRaw("UPPER(TRIM(s.tipoCobro)) = 'SECUENCIAL'")
            ->whereNotExists(function ($q) use ($idNivel) {
                $q->from('ordenCobroServicio as o')
                    ->whereColumn('o.idServicio', 's.idServicio')
                    ->where('o.idNivel', $idNivel);
            })
            ->orderBy('s.descripcion')
            ->select('s.idServicio as idServicio', 's.descripcion as descripcion')
            ->get()
            ->map(function ($fila) {
                return ['idServicio' => (int) $fila->idServicio, 'descripcion' => trim($fila->descripcion)];
            });

        return $this->returnData('servicios', $servicios, 200);
    }

    private function consultar(int $idNivel)
    {
        return DB::table('ordenCobroServicio as o')
            ->join('servicio as s', 's.idServicio', '=', 'o.idServicio')
            ->where('o.idNivel', $idNivel)
            ->orderBy('o.orden')
            ->select('o.idServicio as idServicio', 's.descripcion as descripcion', 'o.orden as orden')
            ->get()
            ->map(function ($fila) {
                return [
                    'idServicio' => (int) $fila->idServicio,
                    'descripcion' => trim($fila->descripcion),
                    'orden' => (int) $fila->orden,
                ];
            });
    }
}
