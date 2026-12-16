<?php

namespace App\Http\Controllers\Api\escolar;

use App\Http\Controllers\Controller;
use App\Models\escolar\DuracionSesion;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DuracionSesionController extends Controller
{
    // Límite de captura para evitar errores de dedo (minutos por sesión)
    private const MINIMO = 1;
    private const MAXIMO = 300;

    public function index(Request $request)
    {
        $duraciones = $this->conDescripciones()
            ->when($request->filled('idNivel'), function ($query) use ($request) {
                $query->where('ds.idNivel', $request->query('idNivel'));
            })
            ->orderBy('ds.idNivel')
            ->orderBy('ds.idTurno')
            ->get()
            ->map(function ($fila) {
                return $this->formatea($fila);
            });

        // Lista vacía = 200 con [] (B11)
        return $this->returnData('duraciones', $duraciones, 200);
    }

    public function show($idNivel, $idTurno)
    {
        $duracion = DuracionSesion::minutos($idNivel, $idTurno);

        if ($duracion === null) {
            return $this->returnEstatus('No hay duracion de sesion configurada para el nivel y turno', 404, null);
        }

        return $this->returnData('duracion', $duracion, 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'idNivel' => 'required|integer',
            'idTurno' => 'required|integer',
            'duracion' => $this->reglaDuracion(),
        ], $this->mensajes());

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $idNivel = (int) $request->idNivel;
        $idTurno = (int) $request->idTurno;

        $nivel = DB::table('nivel')->where('idNivel', $idNivel)->value('descripcion');
        if ($nivel === null) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, ['idNivel' => ['El nivel no existe.']]);
        }

        $turno = DB::table('turno')->where('idTurno', $idTurno)->value('descripcion');
        // TODOS (0) no es un turno de grupo; la duración se busca por el turno exacto del grupo
        if ($turno === null || $idTurno === 0) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, ['idTurno' => ['Selecciona un turno válido.']]);
        }

        // La tabla no tiene llave única: la API evita la combinación repetida
        if ($this->consulta($idNivel, $idTurno)->exists()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, [
                'idTurno' => ['Ya hay una duración para ' . $this->limpia($nivel) . ' en el turno ' . $this->limpia($turno) . '; edítala en lugar de agregar otra.'],
            ]);
        }

        try {
            DB::table('duracionSesion')->insert([
                'idNivel' => $idNivel,
                'idTurno' => $idTurno,
                'duracion' => (int) $request->duracion,
            ]);
        } catch (QueryException $e) {
            return $this->returnEstatus('Error al guardar la duracion de sesion', 400, null);
        }

        return $this->returnData('duracionSesion', $this->busca($idNivel, $idTurno), 200);
    }

    public function update(Request $request, $idNivel, $idTurno)
    {
        // Se revisa antes: update() regresa 0 también cuando el valor no cambió
        if (!$this->consulta($idNivel, $idTurno)->exists()) {
            return $this->returnEstatus('Duracion de sesion no encontrada', 404, null);
        }

        // Nivel y turno son la llave: solo cambia la duración
        $validator = Validator::make($request->all(), [
            'duracion' => $this->reglaDuracion(),
        ], $this->mensajes());

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        try {
            // Llave compuesta: query builder con las dos partes (B21)
            $this->consulta($idNivel, $idTurno)->update(['duracion' => (int) $request->duracion]);
        } catch (QueryException $e) {
            return $this->returnEstatus('Error al guardar la duracion de sesion', 400, null);
        }

        return $this->returnData('duracionSesion', $this->busca($idNivel, $idTurno), 200);
    }

    public function destroy($idNivel, $idTurno)
    {
        if (!$this->consulta($idNivel, $idTurno)->exists()) {
            return $this->returnEstatus('Duracion de sesion no encontrada', 404, null);
        }

        try {
            $this->consulta($idNivel, $idTurno)->delete();
        } catch (QueryException $e) {
            if ($e->getCode() == '23000') {
                return $this->returnEstatus('No se puede eliminar, la duracion de sesion esta siendo utilizada', 400, null);
            }

            return $this->returnEstatus('Error al eliminar la duracion de sesion', 400, null);
        }

        return $this->returnEstatus('Duracion de sesion eliminada', 200, null);
    }

    private function consulta($idNivel, $idTurno)
    {
        return DB::table('duracionSesion')->where('idNivel', $idNivel)->where('idTurno', $idTurno);
    }

    // Registro con descripciones, como lo regresa index
    private function busca($idNivel, $idTurno)
    {
        $fila = $this->conDescripciones()
            ->where('ds.idNivel', $idNivel)
            ->where('ds.idTurno', $idTurno)
            ->first();

        return $fila ? $this->formatea($fila) : null;
    }

    // duracionSesion con las descripciones de nivel y turno
    private function conDescripciones()
    {
        return DB::table('duracionSesion as ds')
            ->select('ds.idNivel', 'ds.idTurno', 'ds.duracion', 'n.descripcion as nivel', 't.descripcion as turno')
            // Grupos que toman su duración de esta combinación; la pantalla avisa a cuántos afecta un cambio
            ->selectSub(function ($query) {
                $query->from('grupos as g')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('g.idNivel', 'ds.idNivel')
                    ->whereColumn('g.idTurno', 'ds.idTurno');
            }, 'grupos')
            ->leftJoin('nivel as n', 'n.idNivel', '=', 'ds.idNivel')
            ->leftJoin('turno as t', 't.idTurno', '=', 'ds.idTurno');
    }

    private function formatea($fila)
    {
        return [
            'idNivel' => (int) $fila->idNivel,
            'idTurno' => (int) $fila->idTurno,
            'duracion' => $fila->duracion !== null ? (int) $fila->duracion : null,
            'nivel' => $this->limpia($fila->nivel),
            'turno' => $this->limpia($fila->turno),
            'grupos' => (int) $fila->grupos,
        ];
    }

    private function reglaDuracion()
    {
        return 'required|integer|min:' . self::MINIMO . '|max:' . self::MAXIMO;
    }

    private function mensajes()
    {
        return [
            'idNivel.required' => 'Selecciona el nivel.',
            'idNivel.integer' => 'Selecciona el nivel.',
            'idTurno.required' => 'Selecciona el turno.',
            'idTurno.integer' => 'Selecciona el turno.',
            'duracion.required' => 'Captura la duración en minutos.',
            'duracion.integer' => 'La duración debe ser un número entero de minutos.',
            'duracion.min' => 'La duración debe ser de al menos ' . self::MINIMO . ' minuto.',
            'duracion.max' => 'La duración no puede pasar de ' . self::MAXIMO . ' minutos.',
        ];
    }

    // nivel y turno traen \r al final
    private function limpia($valor)
    {
        return mb_strtoupper(trim(str_replace("\r", '', (string) $valor)), 'UTF-8');
    }
}
