<?php

namespace App\Http\Controllers\Api\escolar;

use App\Http\Controllers\Api\escolar\Concerns\ManejaHorarios;
use App\Http\Controllers\Controller;
use App\Models\escolar\HorarioProfesor;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class HorarioProfesorController extends Controller
{
    use ManejaHorarios;

    public function index()
    {
        $horariosProfesor = HorarioProfesor::with('tipoBloque')
            ->orderBy('uid')
            ->orderBy('secuencia')
            ->get();

        return $this->returnData('horariosProfesor', $horariosProfesor, 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'uid' => 'required|integer',
            'fechaInicio' => 'required|date',
            'fechaFin' => 'required|date|after_or_equal:fechaInicio',
            'diaSemana' => 'required|max:255',
            'horaInicio' => 'required|date_format:H:i',
            'horaFin' => 'required|date_format:H:i|after:horaInicio',
            'idTipoBloque' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $diaSemana = $this->diaNombre($request->diaSemana);

        if (!$diaSemana) {
            return $this->returnEstatus('El dia de la semana no es valido', 400, null);
        }

        // secuencia es la del empleado (llave foranea a empleado), no un consecutivo del bloque
        $secuencia = $this->secuenciaEmpleado($request->uid, $request->secuencia);

        if (!$secuencia) {
            return $this->returnEstatus('El profesor no es un empleado activo', 400, null);
        }

        $error = $this->validaTraslape($request->uid, $diaSemana, $request);

        if ($error) {
            return $this->returnEstatus($error, 400, null);
        }

        try {
            $horarioProfesor = HorarioProfesor::create([
                'uid' => $request->uid,
                'secuencia' => $secuencia,
                'fechaInicio' => $request->fechaInicio,
                'fechaFin' => $request->fechaFin,
                'diaSemana' => $diaSemana,
                'horaInicio' => $request->horaInicio,
                'horaFin' => $request->horaFin,
                'idTipoBloque' => $request->idTipoBloque,
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() == '23000') {
                return $this->returnEstatus('El horario del profesor ya existe o algun dato no es valido', 400, null);
            }

            return $this->returnEstatus('Error al insertar el horario del profesor', 400, null);
        }

        if (!$horarioProfesor) {
            return $this->returnEstatus('Error al crear el horario del profesor', 500, null);
        }

        $horarioProfesor->load('tipoBloque');

        return $this->returnData('horarioProfesor', $horarioProfesor, 200);
    }

    // Actividades capturadas del profesor y, de solo consulta, las clases que le asignó la oferta de asignaturas
    public function show($uid)
    {
        $horariosProfesor = HorarioProfesor::with('tipoBloque')
            ->where('uid', $uid)
            ->orderBy('fechaInicio')
            ->orderBy('horaInicio')
            ->get();

        $clases = $this->clasesDelProfesor($uid);

        if ($horariosProfesor->isEmpty() && !$clases) {
            return $this->returnEstatus('Horario del profesor no encontrado', 404, null);
        }

        return response()->json([
            'horariosProfesor' => $horariosProfesor,
            'clases' => $clases,
            'status' => 200,
        ], 200);
    }

    /*
     * La tabla no tiene id por bloque: el bloque a cambiar se identifica con sus datos actuales en la
     * cadena de consulta (?diaSemana=&fechaInicio=&horaInicio=&horaFin=&idTipoBloque=); el cuerpo trae los nuevos.
     */
    public function update(Request $request, $uid, $secuencia)
    {
        $original = $this->bloqueOriginal($request);

        if (!$original) {
            return $this->returnEstatus('Faltan los datos del bloque a modificar', 400, null);
        }

        if (!$this->buscaHorario($uid, $secuencia, $original)->exists()) {
            return $this->returnEstatus('Horario del profesor no encontrado', 404, null);
        }

        $validator = Validator::make($request->all(), [
            'fechaInicio' => 'required|date',
            'fechaFin' => 'required|date|after_or_equal:fechaInicio',
            'diaSemana' => 'required|max:255',
            'horaInicio' => 'required|date_format:H:i',
            'horaFin' => 'required|date_format:H:i|after:horaInicio',
            'idTipoBloque' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $diaSemana = $this->diaNombre($request->diaSemana);

        if (!$diaSemana) {
            return $this->returnEstatus('El dia de la semana no es valido', 400, null);
        }

        $error = $this->validaTraslape($uid, $diaSemana, $request, $original);

        if ($error) {
            return $this->returnEstatus($error, 400, null);
        }

        $nuevo = [
            'fechaInicio' => $request->fechaInicio,
            'fechaFin' => $request->fechaFin,
            'diaSemana' => $diaSemana,
            'horaInicio' => $request->horaInicio,
            'horaFin' => $request->horaFin,
            'idTipoBloque' => $request->idTipoBloque,
        ];

        try {
            // Solo el bloque identificado; nunca los demás bloques del profesor
            $this->buscaHorario($uid, $secuencia, $original)->limit(1)->update($nuevo);
        } catch (QueryException $e) {
            if ($e->getCode() == '23000') {
                return $this->returnEstatus('El horario del profesor ya existe o algun dato no es valido', 400, null);
            }

            return $this->returnEstatus('Error al actualizar el horario del profesor', 400, null);
        }

        $horarioProfesor = $this->buscaHorario($uid, $secuencia, $nuevo)->with('tipoBloque')->first();

        return $this->returnData('horarioProfesor', $horarioProfesor, 200);
    }

    // Igual que update: el bloque se identifica con sus datos en la cadena de consulta
    public function destroy(Request $request, $uid, $secuencia)
    {
        $original = $this->bloqueOriginal($request);

        if (!$original) {
            return $this->returnEstatus('Faltan los datos del bloque a eliminar', 400, null);
        }

        if (!$this->buscaHorario($uid, $secuencia, $original)->exists()) {
            return $this->returnEstatus('Horario del profesor no encontrado', 404, null);
        }

        try {
            $this->buscaHorario($uid, $secuencia, $original)->limit(1)->delete();
            return $this->returnEstatus('Horario del profesor eliminado', 200, null);
        } catch (QueryException $e) {
            if ($e->getCode() == '23000') {
                return $this->returnEstatus('No se puede eliminar el horario del profesor, esta siendo utilizado', 400, null);
            }

            return $this->returnEstatus('Error al eliminar el horario del profesor', 400, null);
        }
    }

    // Un bloque: profesor, secuencia de empleado y sus datos (dia, vigencia de inicio, horas y tipo)
    private function buscaHorario($uid, $secuencia, array $bloque)
    {
        return HorarioProfesor::where('uid', $uid)
            ->where('secuencia', $secuencia)
            ->whereIn('diaSemana', array_unique(array_filter([$bloque['diaSemana'], $this->diaNombre($bloque['diaSemana'])])))
            ->whereDate('fechaInicio', substr($bloque['fechaInicio'], 0, 10))
            ->whereIn('horaInicio', $this->variantesHora($bloque['horaInicio']))
            ->whereIn('horaFin', $this->variantesHora($bloque['horaFin']))
            ->where('idTipoBloque', $bloque['idTipoBloque']);
    }

    // La hora puede venir como H:i o H:i:s
    private function variantesHora($hora)
    {
        $hora = substr((string) $hora, 0, 5);

        return [$hora, $hora.':00'];
    }

    // Datos actuales del bloque, de la cadena de consulta; null si falta alguno
    private function bloqueOriginal(Request $request)
    {
        $bloque = [];

        foreach (['diaSemana', 'fechaInicio', 'horaInicio', 'horaFin', 'idTipoBloque'] as $campo) {
            $valor = $request->query($campo);

            if ($valor === null || $valor === '') {
                return null;
            }

            $bloque[$campo] = $valor;
        }

        return $bloque;
    }

    // Secuencia vigente del profesor en empleado; si se manda una, debe ser suya y estar activa
    private function secuenciaEmpleado($uid, $secuencia = null)
    {
        return DB::table('empleado')
            ->where('uid', $uid)
            ->whereNull('fechabaja')
            ->when($secuencia, function ($query) use ($secuencia) {
                $query->where('secuencia', $secuencia);
            })
            ->orderByDesc('secuencia')
            ->value('secuencia');
    }

    private function mismoBloque($fila, array $bloque)
    {
        return $this->diaNombre($fila->diaSemana) === $this->diaNombre($bloque['diaSemana'])
            && substr($fila->fechaInicio, 0, 10) === substr($bloque['fechaInicio'], 0, 10)
            && substr($fila->horaInicio, 0, 5) === substr($bloque['horaInicio'], 0, 5)
            && substr($fila->horaFin, 0, 5) === substr($bloque['horaFin'], 0, 5)
            && (int) $fila->idTipoBloque === (int) $bloque['idTipoBloque'];
    }

    /*
     * Clases del profesor tomadas de la tabla horarios (una fila por sesión) de los grupos donde es uidProfesor.
     * Se agrupan por grupo, día y horas; la vigencia va de la primera a la última sesión con ese horario.
     */
    private function clasesDelProfesor($uid)
    {
        $sesiones = DB::table('horarios as h')
            ->join('grupos as g', 'g.gruposec', '=', 'h.grupoSec')
            ->leftJoin('asignatura as a', 'a.idAsignatura', '=', 'g.idAsignatura')
            ->where('g.uidProfesor', $uid)
            ->orderBy('h.fechaIni')
            ->get([
                'h.grupoSec', 'h.fechaIni', 'h.fechaFin', 'h.day',
                'g.idNivel', 'g.idPeriodo', 'g.idTurno', 'g.grupo', 'g.idAsignatura', 'a.descripcion as asignatura',
            ]);

        $clases = [];

        foreach ($sesiones as $sesion) {
            $horaInicio = substr($sesion->fechaIni, 11, 5);
            $horaFin = substr($sesion->fechaFin, 11, 5);
            $clave = $sesion->grupoSec.'-'.$sesion->day.'-'.$horaInicio.'-'.$horaFin;
            $fecha = substr($sesion->fechaIni, 0, 10);

            if (!isset($clases[$clave])) {
                $clases[$clave] = [
                    'grupoSec' => (int) $sesion->grupoSec,
                    'idNivel' => (int) $sesion->idNivel,
                    'idPeriodo' => (int) $sesion->idPeriodo,
                    'idTurno' => $sesion->idTurno !== null ? (int) $sesion->idTurno : null,
                    'grupo' => trim((string) $sesion->grupo),
                    'idAsignatura' => trim((string) $sesion->idAsignatura),
                    'asignatura' => trim((string) $sesion->asignatura),
                    'diaSemana' => $this->diaNombre($sesion->day),
                    'horaInicio' => $horaInicio,
                    'horaFin' => $horaFin,
                    'fechaInicio' => $fecha,
                    'fechaFin' => $fecha,
                ];
            }

            $clases[$clave]['fechaFin'] = max($clases[$clave]['fechaFin'], $fecha);
        }

        return array_values($clases);
    }

    // No se permiten dos actividades del mismo profesor, el mismo dia y en vigencias que se cruzan
    private function validaTraslape($uid, $diaSemana, Request $request, ?array $excluir = null)
    {
        // Tampoco pueden caer encima de una clase que la oferta de asignaturas le asignó
        $clase = collect($this->clasesDelProfesor($uid))->first(function ($clase) use ($diaSemana, $request) {
            return $clase['diaSemana'] === $diaSemana
                && $clase['fechaInicio'] <= substr($request->fechaFin, 0, 10)
                && $clase['fechaFin'] >= substr($request->fechaInicio, 0, 10)
                && $this->seEmpalman($request->horaInicio, $request->horaFin, $clase['horaInicio'], $clase['horaFin']);
        });

        if ($clase) {
            return 'Se traslapa con la clase de '.$clase['idAsignatura'].' del grupo '.$clase['grupo'].' el '.$diaSemana
                .' ('.$clase['horaInicio'].' - '.$clase['horaFin'].')';
        }

        $traslape = HorarioProfesor::with('tipoBloque')
            ->where('uid', $uid)
            ->where('fechaInicio', '<=', $request->fechaFin)
            ->where('fechaFin', '>=', $request->fechaInicio)
            ->get()
            ->first(function ($otro) use ($diaSemana, $request, $excluir) {
                return !($excluir && $this->mismoBloque($otro, $excluir))
                    && $this->diaNombre($otro->diaSemana) === $diaSemana
                    && $this->seEmpalman($request->horaInicio, $request->horaFin, $otro->horaInicio, $otro->horaFin);
            });

        if (!$traslape) {
            return null;
        }

        $tipo = $traslape->tipoBloque ? trim($traslape->tipoBloque->descripcion) : 'otra actividad';

        return 'Se traslapa con ' . $tipo . ' del ' . $diaSemana . ' ('
            . substr($traslape->horaInicio, 0, 5) . ' - ' . substr($traslape->horaFin, 0, 5) . ')';
    }
}
