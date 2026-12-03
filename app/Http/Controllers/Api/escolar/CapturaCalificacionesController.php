<?php

namespace App\Http\Controllers\Api\escolar;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Captura de calificaciones por el profesor.
 *
 * - Cada alumno del grupo ya tiene su renglón en `calificaciones` (lo crea GeneraCargaAcad al inscribir);
 *   aquí solo se actualizan Parcial1..3 y CF de los renglones ordinarios (idExamen = 0).
 * - El número de parciales sale de turno.parciales del grupo. Con 0 parciales (EJECUTIVO) se captura CF directo.
 * - Solo se captura el parcial cuya ventana de `fechasCaptura` (nivel, periodo, parcial) está abierta hoy,
 *   en hora de México. La final directa (0 parciales) usa la ventana del parcial 1.
 * - Al capturar el último parcial se calcula CF = promedio de los parciales (un decimal).
 * - Guardar exige un folio de firma aprobado en `bitacoraFirmaCalificaciones` (WebAuthn, ver LlaveAccesoController).
 *   El folio es de un solo uso: al guardar se llena `fechaUso` y ya no sirve para otro guardado.
 */
class CapturaCalificacionesController extends Controller
{
    private const ZONA = 'America/Mexico_City';
    private const MINUTOS_FOLIO = 15;

    // ---------------------------------------------------------------- consultas

    /**
     * GET /capturacalificaciones/{uid}/asignaturas
     * Grupos del periodo activo donde el uid es el profesor, con el estatus del parcial abierto.
     */
    public function asignaturas($uid)
    {
        $uid = (int) $uid;
        if (!$this->esProfesorActivo($uid)) {
            return $this->returnEstatus('Sesión no válida: el ID no corresponde a una persona registrada.', 403, null);
        }

        $grupos = $this->consultaGrupos()
            ->where('g.uidProfesor', $uid)
            ->orderBy('a.descripcion')
            ->orderBy('g.grupo')
            ->get();

        $fechasPorPeriodo = [];
        $asignaturas = $grupos->map(function ($g) use (&$fechasPorPeriodo) {
            $clave = $g->idNivel . '-' . $g->idPeriodo;
            if (!isset($fechasPorPeriodo[$clave])) {
                $fechasPorPeriodo[$clave] = $this->fechas((int) $g->idNivel, (int) $g->idPeriodo);
            }
            $fechas = $fechasPorPeriodo[$clave];
            $p = (int) $g->parciales;
            $k = $this->parcialEnCaptura($p, $fechas);
            $columna = $k ? $this->columna($p, $k) : null;
            $capturadas = $columna ? (int) $g->{'con' . $columna} : 0;

            return [
                'grupoSec' => (int) $g->grupoSec,
                'idNivel' => (int) $g->idNivel,
                'nivel' => trim($g->nivel),
                'idPeriodo' => (int) $g->idPeriodo,
                'periodo' => trim($g->periodo),
                'idAsignatura' => trim($g->idAsignatura),
                'asignatura' => trim($g->asignatura),
                'grupo' => trim($g->grupo),
                'turno' => trim((string) $g->turno),
                'parciales' => $p,
                'alumnos' => (int) $g->alumnos,
                'parcialEnCaptura' => $k,
                'capturadas' => $capturadas,
                'estatus' => $this->estatus($g, $fechas, $k, $capturadas),
            ];
        });

        return $this->returnData('asignaturas', $asignaturas->values(), 200);
    }

    /**
     * GET /capturacalificaciones/grupo/{grupoSec}?uid=
     * Alumnos del grupo con sus calificaciones y la ventana de captura de cada parcial.
     */
    public function grupo(Request $request, $grupoSec)
    {
        $g = $this->grupoDelProfesor((int) $grupoSec, (int) $request->query('uid'));
        if ($g instanceof \Illuminate\Http\JsonResponse) {
            return $g;
        }

        $fechas = $this->fechas((int) $g->idNivel, (int) $g->idPeriodo);
        $p = (int) $g->parciales;
        $k = $this->parcialEnCaptura($p, $fechas);
        $hoy = $this->hoy();
        $ultimo = $p === 0 ? 1 : $p;
        $estadoUltimo = $this->estado($fechas[$ultimo] ?? null, $hoy);

        $ventanas = [];
        for ($n = 1; $n <= max($p, 1); $n++) {
            $ventanas[] = [
                'parcial' => $n,
                'inicio' => $fechas[$n]['inicio'] ?? null,
                'fin' => $fechas[$n]['fin'] ?? null,
                'estado' => $this->estado($fechas[$n] ?? null, $hoy),
            ];
        }

        return $this->returnData('captura', [
            'hoy' => $hoy,
            'grupo' => [
                'grupoSec' => (int) $g->grupoSec,
                'nivel' => trim($g->nivel),
                'periodo' => trim($g->periodo),
                'idAsignatura' => trim($g->idAsignatura),
                'asignatura' => trim($g->asignatura),
                'grupo' => trim($g->grupo),
                'turno' => trim((string) $g->turno),
                'parciales' => $p,
                'cerrado' => (bool) $g->cerrado,
                'parcialEnCaptura' => $g->cerrado ? 0 : $k,
                'parcialAbierto' => $this->parcialAbierto($fechas),
                'finalHabilitada' => in_array($estadoUltimo, ['ABIERTO', 'CERRADO'], true),
            ],
            'ventanas' => $ventanas,
            'alumnos' => $this->alumnos((int) $g->grupoSec),
        ], 200);
    }

    // ---------------------------------------------------------------- guardar

    /**
     * PUT /capturacalificaciones/grupo/{grupoSec}
     * Body: {uid, folio, calificaciones: [{indexCiclo, secPlan, valor}]}
     * Guarda el parcial abierto (o la final directa). Valor vacío borra la calificación.
     */
    public function guardar(Request $request, $grupoSec)
    {
        $validator = Validator::make($request->all(), [
            'uid' => 'required|integer',
            'folio' => 'required|string|max:40',
            'calificaciones' => 'required|array|min:1',
            'calificaciones.*.indexCiclo' => 'required|integer',
            'calificaciones.*.secPlan' => 'required|integer',
            'calificaciones.*.valor' => 'nullable|numeric|between:0,10',
        ], [
            'calificaciones.*.valor.between' => 'Cada calificación va de 0 a 10.',
            'calificaciones.*.valor.numeric' => 'Cada calificación va de 0 a 10.',
            'folio.required' => 'Falta firmar con tu llave de acceso.',
        ]);
        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $uid = (int) $request->uid;
        $g = $this->grupoDelProfesor((int) $grupoSec, $uid);
        if ($g instanceof \Illuminate\Http\JsonResponse) {
            return $g;
        }
        if ($g->cerrado) {
            return $this->returnEstatus('El periodo está cerrado; ya no se pueden modificar calificaciones.', 409, null);
        }

        $p = (int) $g->parciales;
        $k = $this->parcialEnCaptura($p, $this->fechas((int) $g->idNivel, (int) $g->idPeriodo));
        if (!$k) {
            return $this->returnEstatus('Hoy no hay una ventana de captura abierta para este grupo.', 409, null);
        }
        $parcialFirma = $p === 0 ? 0 : $k;

        // La firma debe ser de este profesor, este grupo y este parcial, aprobada en los últimos minutos
        $firma = DB::table('bitacoraFirmaCalificaciones')
            ->where('folio', $request->folio)
            ->where('uid', $uid)
            ->where('grupoSec', (int) $g->grupoSec)
            ->where('parcial', $parcialFirma)
            ->where('resultado', 'APROBADA')
            ->where('fechaFirma', '>=', Carbon::now(self::ZONA)->subMinutes(self::MINUTOS_FOLIO)->format('Y-m-d H:i:s'))
            ->first();
        if (!$firma) {
            return $this->returnEstatus('La firma no es válida o ya venció; vuelve a firmar con tu llave de acceso.', 403, null);
        }
        // Folio de un solo uso: cada firma ampara un solo guardado, sea de una nota o de todas
        if ($firma->fechaUso !== null) {
            return $this->returnEstatus('Esta firma ya se usó para guardar; vuelve a firmar con tu llave de acceso.', 403, null);
        }

        // Solo renglones de este grupo
        $validos = DB::table('calificaciones')
            ->where('grupoSec', (int) $g->grupoSec)
            ->where('idExamen', 0)
            ->get(['indexCiclo', 'secPlan'])
            ->map(function ($r) { return $r->indexCiclo . '-' . $r->secPlan; })
            ->flip();
        foreach ($request->calificaciones as $c) {
            if (!isset($validos[$c['indexCiclo'] . '-' . $c['secPlan']])) {
                return $this->returnEstatus('Error en la validacion de los datos', 400, [
                    'calificaciones' => ['Hay alumnos que no pertenecen a este grupo.'],
                ]);
            }
        }

        $columna = $this->columna($p, $k);
        $finales = 0;

        $usado = DB::transaction(function () use ($request, $g, $columna, $p, $k, $firma, &$finales) {
            // Se marca dentro de la transacción y solo si sigue sin usar: dos envíos simultáneos no pasan los dos
            $marcado = DB::table('bitacoraFirmaCalificaciones')
                ->where('idFirma', $firma->idFirma)
                ->whereNull('fechaUso')
                ->update(['fechaUso' => Carbon::now(self::ZONA)->format('Y-m-d H:i:s')]);
            if ($marcado !== 1) {
                return false;
            }

            foreach ($request->calificaciones as $c) {
                $valor = ($c['valor'] === null || $c['valor'] === '') ? null : round((float) $c['valor'], 1);
                DB::table('calificaciones')
                    ->where('indexCiclo', (int) $c['indexCiclo'])
                    ->where('grupoSec', (int) $g->grupoSec)
                    ->where('secPlan', (int) $c['secPlan'])
                    ->update([$columna => $valor, 'fechaModificacion' => Carbon::now(self::ZONA)]);
            }

            // En el último parcial la final es el promedio de los parciales del turno
            if ($p > 0 && $k === $p) {
                $finales = $this->recalcularFinales((int) $g->grupoSec, $p);
            }
            return true;
        });
        if (!$usado) {
            return $this->returnEstatus('Esta firma ya se usó para guardar; vuelve a firmar con tu llave de acceso.', 403, null);
        }

        return $this->returnData('guardado', [
            'grupoSec' => (int) $g->grupoSec,
            'parcial' => $parcialFirma,
            'columna' => $columna,
            'guardadas' => count($request->calificaciones),
            'finalesCalculadas' => $finales,
            'folio' => $request->folio,
            'alumnos' => $this->alumnos((int) $g->grupoSec),
        ], 200);
    }

    // ---------------------------------------------------------------- Excel

    /**
     * GET /capturacalificaciones/grupo/{grupoSec}/excel?uid=
     * Lista del grupo para el parcial abierto. Hoja protegida: solo la columna Calificación se edita.
     */
    public function descargarExcel(Request $request, $grupoSec)
    {
        $g = $this->grupoDelProfesor((int) $grupoSec, (int) $request->query('uid'));
        if ($g instanceof \Illuminate\Http\JsonResponse) {
            return $g;
        }
        $fechas = $this->fechas((int) $g->idNivel, (int) $g->idPeriodo);
        $p = (int) $g->parciales;
        $k = $this->parcialEnCaptura($p, $fechas);
        if (!$k || $g->cerrado) {
            return $this->returnEstatus('Hoy no hay una ventana de captura abierta para este grupo.', 409, null);
        }
        $columna = $this->columna($p, $k);
        $etiqueta = $p === 0 ? 'CALIFICACIÓN FINAL' : 'PARCIAL ' . $k;
        $ventana = $fechas[$k];
        $alumnos = $this->alumnos((int) $g->grupoSec);

        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Calificaciones');

        $hoja->fromArray([
            ['ASIGNATURA', trim($g->idAsignatura), trim($g->asignatura)],
            ['GRUPO', trim($g->grupo), 'TURNO ' . trim((string) $g->turno) . ' · ' . trim($g->nivel) . ' · ' . trim($g->periodo)],
            ['CAPTURA', $etiqueta, 'Abierta del ' . $this->fechaCorta($ventana['inicio']) . ' al ' . $this->fechaCorta($ventana['fin'])],
            [],
            ['ID', 'MATRÍCULA', 'NOMBRE', 'CALIFICACIÓN (0 A 10)'],
        ], null, 'A1');

        $fila = 6;
        foreach ($alumnos as $al) {
            $hoja->setCellValueExplicit('A' . $fila, (string) $al['uid'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $hoja->setCellValueExplicit('B' . $fila, (string) $al['matricula'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $hoja->setCellValue('C' . $fila, $al['nombre']);
            $actual = $al[$columna];
            if ($actual !== null) {
                $hoja->setCellValue('D' . $fila, (float) $actual);
            }
            $fila++;
        }
        $ultima = max(6, $fila - 1);

        // Formato
        $hoja->getStyle('A1:A3')->getFont()->setBold(true);
        $hoja->getStyle('A5:D5')->getFont()->setBold(true);
        $hoja->getStyle('A5:C5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DFE5DF');
        $hoja->getStyle('D5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1C7A3D');
        $hoja->getStyle('D5')->getFont()->getColor()->setRGB('FFFFFF');
        $hoja->getStyle('A6:C' . $ultima)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F5F3');
        $hoja->getColumnDimension('A')->setWidth(12);
        $hoja->getColumnDimension('B')->setWidth(14);
        $hoja->getColumnDimension('C')->setWidth(46);
        $hoja->getColumnDimension('D')->setWidth(24);
        $hoja->getStyle('D6:D' . $ultima)->getNumberFormat()->setFormatCode('0.0');

        // Solo la columna de calificación queda desbloqueada, con validación 0 a 10
        $hoja->getStyle('D6:D' . $ultima)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $validacion = $hoja->getCell('D6')->getDataValidation();
        $validacion->setType(DataValidation::TYPE_DECIMAL)
            ->setOperator(DataValidation::OPERATOR_BETWEEN)
            ->setFormula1('0')->setFormula2('10')
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Calificación no válida')
            ->setError('La calificación va de 0 a 10.');
        $validacion->setSqref('D6:D' . $ultima);

        $protegida = $hoja->getProtection();
        $protegida->setPassword(bin2hex(random_bytes(8)));
        $protegida->setSheet(true);
        $protegida->setInsertRows(true);
        $protegida->setDeleteRows(true);
        $protegida->setInsertColumns(true);
        $protegida->setDeleteColumns(true);
        $protegida->setFormatCells(true);
        $protegida->setSort(true);

        // Hoja oculta de control: al subir se compara con el grupo y el parcial abierto
        $control = new Worksheet($libro, 'control');
        $libro->addSheet($control);
        $control->fromArray([
            ['grupoSec', (int) $g->grupoSec],
            ['parcial', $p === 0 ? 0 : $k],
            ['columna', $columna],
        ], null, 'A1');
        $control->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
        $control->getProtection()->setPassword(bin2hex(random_bytes(8)));
        $control->getProtection()->setSheet(true);
        $libro->setActiveSheetIndex(0);
        $libro->getSecurity()->setLockStructure(true)->setWorkbookPassword(bin2hex(random_bytes(8)));

        $nombre = 'calificaciones_' . preg_replace('/[^A-Za-z0-9_.-]/', '', trim($g->idAsignatura)) . '_'
            . preg_replace('/[^A-Za-z0-9_.-]/', '', trim($g->grupo)) . '_' . ($p === 0 ? 'FINAL' : 'P' . $k) . '.xlsx';

        return response()->streamDownload(function () use ($libro) {
            IOFactory::createWriter($libro, 'Xlsx')->save('php://output');
        }, $nombre, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }

    /**
     * POST /capturacalificaciones/grupo/{grupoSec}/excel  (multipart: archivo, uid)
     * Lee el Excel y regresa qué se aplicaría. No guarda nada: el profesor revisa y guarda con su firma.
     */
    public function leerExcel(Request $request, $grupoSec)
    {
        $validator = Validator::make($request->all(), [
            'uid' => 'required|integer',
            'archivo' => 'required|file|max:2048',
        ], [
            'archivo.required' => 'Selecciona el archivo de Excel.',
            'archivo.max' => 'El archivo no puede pesar más de 2 MB.',
        ]);
        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }
        $archivo = $request->file('archivo');
        if (strtolower($archivo->getClientOriginalExtension()) !== 'xlsx') {
            return $this->returnEstatus('Error en la validacion de los datos', 400, ['archivo' => ['Sube el archivo .xlsx que descargaste de esta pantalla.']]);
        }

        $g = $this->grupoDelProfesor((int) $grupoSec, (int) $request->uid);
        if ($g instanceof \Illuminate\Http\JsonResponse) {
            return $g;
        }
        $p = (int) $g->parciales;
        $k = $this->parcialEnCaptura($p, $this->fechas((int) $g->idNivel, (int) $g->idPeriodo));
        if (!$k || $g->cerrado) {
            return $this->returnEstatus('Hoy no hay una ventana de captura abierta para este grupo.', 409, null);
        }
        $parcial = $p === 0 ? 0 : $k;

        try {
            $lector = IOFactory::createReader('Xlsx');
            $lector->setReadDataOnly(true);
            $libro = $lector->load($archivo->getRealPath());
        } catch (\Throwable $e) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, ['archivo' => ['No se pudo leer el archivo; descárgalo de nuevo desde esta pantalla.']]);
        }

        $control = $libro->getSheetByName('control');
        if (!$control || (int) $control->getCell('B1')->getValue() !== (int) $g->grupoSec) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, ['archivo' => ['El archivo no corresponde a este grupo.']]);
        }
        if ((int) $control->getCell('B2')->getValue() !== $parcial) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, ['archivo' => ['El archivo es de otro parcial; descarga el del parcial abierto.']]);
        }

        $porUid = [];
        foreach ($this->alumnos((int) $g->grupoSec) as $al) {
            $porUid[(string) $al['uid']] = $al;
        }

        $hoja = $libro->getSheetByName('Calificaciones') ?? $libro->getSheet(0);
        $aplicar = [];
        $errores = [];
        $vacias = 0;
        $filas = 0;
        $vistos = [];
        for ($fila = 6, $max = $hoja->getHighestDataRow(); $fila <= $max; $fila++) {
            $id = trim((string) $hoja->getCell('A' . $fila)->getValue());
            $valor = $hoja->getCell('D' . $fila)->getValue();
            if ($id === '' && ($valor === null || $valor === '')) {
                continue;
            }
            $filas++;
            if (!isset($porUid[$id])) {
                $errores[] = ['fila' => $fila, 'texto' => 'El ID ' . $id . ' no pertenece a este grupo.'];
                continue;
            }
            if (isset($vistos[$id])) {
                $errores[] = ['fila' => $fila, 'texto' => 'El ID ' . $id . ' está repetido.'];
                continue;
            }
            $vistos[$id] = true;
            $al = $porUid[$id];
            if ($valor === null || trim((string) $valor) === '') {
                $vacias++;
                continue;
            }
            $texto = str_replace(',', '.', trim((string) $valor));
            if (!is_numeric($texto) || (float) $texto < 0 || (float) $texto > 10) {
                $errores[] = ['fila' => $fila, 'texto' => $al['nombre'] . ': la calificación ' . $valor . ' no es válida (0 a 10).'];
                continue;
            }
            $aplicar[] = [
                'indexCiclo' => $al['indexCiclo'],
                'secPlan' => $al['secPlan'],
                'uid' => $al['uid'],
                'valor' => round((float) $texto, 1),
            ];
        }

        return $this->returnData('lectura', [
            'archivo' => $archivo->getClientOriginalName(),
            'parcial' => $parcial,
            'filas' => $filas,
            'aplicar' => $aplicar,
            'errores' => $errores,
            'vacias' => $vacias,
        ], 200);
    }

    // ---------------------------------------------------------------- apoyo

    private function hoy(): string
    {
        return Carbon::now(self::ZONA)->toDateString();
    }

    /*
     * El ID de la sesión debe ser una persona registrada. No se exige `empleado`: en siaweb_pruebas solo
     * 2 de 83 profesores con grupos están ahí. Qué puede capturar lo decide grupos.uidProfesor.
     */
    private function esProfesorActivo(int $uid): bool
    {
        return $uid > 0 && DB::table('persona')->where('uid', $uid)->exists();
    }

    private function consultaGrupos()
    {
        return DB::table('grupos as g')
            ->join('periodo as p', function ($j) {
                $j->on('p.idNivel', '=', 'g.idNivel')->on('p.idPeriodo', '=', 'g.idPeriodo');
            })
            ->join('asignatura as a', 'a.idAsignatura', '=', 'g.idAsignatura')
            ->join('nivel as n', 'n.idNivel', '=', 'g.idNivel')
            ->leftJoin('turno as t', 't.idTurno', '=', 'g.idTurno')
            ->where('p.activo', 1)
            ->select([
                'g.gruposec as grupoSec', 'g.idNivel as idNivel', 'g.idPeriodo as idPeriodo', 'g.idAsignatura as idAsignatura',
                'g.grupo as grupo', 'g.uidProfesor as uidProfesor', 'n.descripcion as nivel', 'p.descripcion as periodo',
                'p.cerrado as cerrado', 'a.descripcion as asignatura', 't.descripcion as turno',
                DB::raw('COALESCE(t.parciales, 0) as parciales'),
            ])
            ->selectSub($this->cuenta(null), 'alumnos')
            ->selectSub($this->cuenta('Parcial1'), 'conParcial1')
            ->selectSub($this->cuenta('Parcial2'), 'conParcial2')
            ->selectSub($this->cuenta('Parcial3'), 'conParcial3')
            ->selectSub($this->cuenta('CF'), 'conCF');
    }

    private function cuenta(?string $columna)
    {
        return function ($q) use ($columna) {
            $q->from('calificaciones as c')->selectRaw('COUNT(*)')
                ->whereColumn('c.grupoSec', 'g.gruposec')->where('c.idExamen', 0);
            if ($columna) {
                $q->whereNotNull('c.' . $columna);
            }
        };
    }

    /** El grupo si es del profesor y del periodo activo; si no, la respuesta de error. */
    private function grupoDelProfesor(int $grupoSec, int $uid)
    {
        if (!$this->esProfesorActivo($uid)) {
            return $this->returnEstatus('Sesión no válida: el ID no corresponde a una persona registrada.', 403, null);
        }
        $g = $this->consultaGrupos()->where('g.gruposec', $grupoSec)->first();
        if (!$g) {
            return $this->returnEstatus('El grupo no existe o no es del periodo activo.', 404, null);
        }
        if ((int) $g->uidProfesor !== $uid) {
            return $this->returnEstatus('El grupo no está asignado a este profesor.', 403, null);
        }
        return $g;
    }

    /** Ventanas de fechasCaptura del nivel y periodo: [parcial => [inicio, fin]] */
    private function fechas(int $idNivel, int $idPeriodo): array
    {
        $fechas = [];
        foreach (DB::table('fechasCaptura')->where('idNivel', $idNivel)->where('idPeriodo', $idPeriodo)->get() as $f) {
            $fechas[(int) $f->parcial] = [
                'inicio' => substr((string) $f->fechaInicio, 0, 10),
                'fin' => substr((string) $f->fechaFin, 0, 10),
            ];
        }
        return $fechas;
    }

    private function estado(?array $f, string $hoy): string
    {
        if (!$f) {
            return 'SIN FECHA';
        }
        if ($hoy < $f['inicio']) {
            return 'PROXIMO';
        }
        return $hoy > $f['fin'] ? 'CERRADO' : 'ABIERTO';
    }

    private function parcialAbierto(array $fechas): int
    {
        $hoy = $this->hoy();
        for ($k = 1; $k <= 3; $k++) {
            if ($this->estado($fechas[$k] ?? null, $hoy) === 'ABIERTO') {
                return $k;
            }
        }
        return 0;
    }

    /** Parcial que se captura hoy en una materia de $p parciales (0 si nada); sin parciales usa la ventana del 1. */
    private function parcialEnCaptura(int $p, array $fechas): int
    {
        $k = $this->parcialAbierto($fechas);
        if (!$k) {
            return 0;
        }
        if ($p === 0) {
            return $k === 1 ? 1 : 0;
        }
        return $k <= $p ? $k : 0;
    }

    private function columna(int $p, int $k): string
    {
        return $p === 0 ? 'CF' : 'Parcial' . $k;
    }

    private function estatus($g, array $fechas, int $k, int $capturadas): array
    {
        if ($g->cerrado) {
            return ['clave' => 'CERRADO', 'texto' => 'PERIODO CERRADO', 'pendiente' => false];
        }
        if (!$this->parcialAbierto($fechas)) {
            return ['clave' => 'FUERA_DE_FECHAS', 'texto' => 'FUERA DE FECHAS', 'pendiente' => false];
        }
        if (!$k) {
            return ['clave' => 'SIN_CAPTURA_ABIERTA', 'texto' => 'SIN CAPTURA ABIERTA', 'pendiente' => false];
        }
        $et = (int) $g->parciales === 0 ? 'FINAL' : 'P' . $k;
        $total = (int) $g->alumnos;
        if ($total === 0) {
            return ['clave' => 'SIN_ALUMNOS', 'texto' => 'SIN ALUMNOS', 'pendiente' => false];
        }
        if ($capturadas >= $total) {
            return ['clave' => 'COMPLETO', 'texto' => $et . ' COMPLETO', 'pendiente' => false];
        }
        if ($capturadas === 0) {
            return ['clave' => 'SIN_CAPTURA', 'texto' => $et . ' SIN CAPTURA', 'pendiente' => true];
        }
        return ['clave' => 'INCOMPLETO', 'texto' => $et . ' INCOMPLETO ' . $capturadas . '/' . $total, 'pendiente' => true];
    }

    private function alumnos(int $grupoSec): array
    {
        return DB::table('calificaciones as c')
            ->join('ciclos as cl', 'cl.indexCiclo', '=', 'c.indexCiclo')
            ->leftJoin('alumno as al', function ($j) {
                $j->on('al.uid', '=', 'cl.uid')->on('al.secuencia', '=', 'cl.secuencia');
            })
            ->leftJoin('persona as pe', 'pe.uid', '=', 'cl.uid')
            ->where('c.grupoSec', $grupoSec)
            ->where('c.idExamen', 0)
            ->select([
                'c.indexCiclo as indexCiclo', 'c.secPlan as secPlan', 'cl.uid as uid', 'al.matricula as matricula',
                'pe.nombre as nombre', 'pe.primerApellido as primerApellido', 'pe.segundoApellido as segundoApellido',
                'c.Parcial1 as Parcial1', 'c.Parcial2 as Parcial2', 'c.Parcial3 as Parcial3', 'c.CF as CF',
            ])
            ->get()
            ->map(function ($r) {
                // Los apellidos pueden venir nulos: el nombre se arma en PHP
                $nombre = trim(implode(' ', array_filter([
                    trim((string) $r->primerApellido), trim((string) $r->segundoApellido), trim((string) $r->nombre),
                ], 'strlen')));
                $num = function ($v) { return $v === null ? null : round((float) $v, 1); };
                return [
                    'indexCiclo' => (int) $r->indexCiclo,
                    'secPlan' => (int) $r->secPlan,
                    'uid' => (int) $r->uid,
                    'matricula' => $r->matricula === null ? '' : (string) $r->matricula,
                    'nombre' => $nombre !== '' ? $nombre : 'SIN NOMBRE',
                    'Parcial1' => $num($r->Parcial1),
                    'Parcial2' => $num($r->Parcial2),
                    'Parcial3' => $num($r->Parcial3),
                    'CF' => $num($r->CF),
                ];
            })
            ->sortBy('nombre')
            ->values()
            ->all();
    }

    /** CF = promedio de Parcial1..p cuando el alumno tiene todos; si le falta alguno, CF queda vacío. */
    private function recalcularFinales(int $grupoSec, int $p): int
    {
        $n = 0;
        $filas = DB::table('calificaciones')->where('grupoSec', $grupoSec)->where('idExamen', 0)
            ->get(['indexCiclo', 'secPlan', 'Parcial1', 'Parcial2', 'Parcial3']);
        foreach ($filas as $f) {
            $valores = [];
            for ($i = 1; $i <= $p; $i++) {
                $valores[] = $f->{'Parcial' . $i};
            }
            $completo = !in_array(null, $valores, true);
            $cf = $completo ? round(array_sum(array_map('floatval', $valores)) / $p, 1) : null;
            DB::table('calificaciones')
                ->where('indexCiclo', $f->indexCiclo)->where('grupoSec', $grupoSec)->where('secPlan', $f->secPlan)
                ->update(['CF' => $cf]);
            if ($completo) {
                $n++;
            }
        }
        return $n;
    }

    private function fechaCorta(string $iso): string
    {
        [$a, $m, $d] = explode('-', $iso);
        return $d . '/' . $m . '/' . $a;
    }
}
