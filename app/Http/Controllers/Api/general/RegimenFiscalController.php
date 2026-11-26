<?php

namespace App\Http\Controllers\Api\general;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo regimenFiscal (RESICO, HONORARIOS…), al que apunta empleado.idRegimenFiscal.
 * Es distinto de /regimenesfiscales, que trabaja con la tabla regimenFiscalNomina.
 */
class RegimenFiscalController extends Controller
{
    /**
     * GET /regimenfiscal
     * Todos los regímenes, activos e inactivos (para mostrar el de un empleado aunque ya no esté activo).
     */
    public function index()
    {
        return $this->returnData('regimenesFiscales', $this->consultar(false), 200);
    }

    /**
     * GET /regimenfiscal/activos
     * Solo los activos, para llenar el select al dar de alta o editar un empleado.
     */
    public function activos()
    {
        return $this->returnData('regimenesFiscales', $this->consultar(true), 200);
    }

    private function consultar(bool $soloActivos)
    {
        $consulta = DB::table('regimenFiscal')
            ->select('idRegimenFiscal as idRegimenFiscal', 'descripcion as descripcion', 'activo as activo')
            ->orderBy('descripcion');

        if ($soloActivos) {
            $consulta->where('activo', 1);
        }

        return $consulta->get()->map(function ($r) {
            return [
                'idRegimenFiscal' => (int) $r->idRegimenFiscal,
                'descripcion' => trim($r->descripcion),
                'activo' => (int) $r->activo,
            ];
        });
    }
}
