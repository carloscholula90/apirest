<?php

namespace App\Http\Controllers\Api\escolar;

use App\Http\Controllers\Controller;
use App\Models\escolar\Logotipo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Catálogo de logotipos del acta (Oferta de asignaturas).
 * La imagen se guarda en storage/app/logotipos con el nombre de la columna archivo, que es el valor de
 * grupos.logoSep; por eso el nombre no cambia aunque se reemplace la imagen.
 */
class LogotipoController extends Controller
{
    private const CARPETA = 'logotipos';
    // Tamaño máximo de la imagen en KB
    private const MAX_KB = 2048;

    public function index(Request $request)
    {
        $logotipos = Logotipo::query()
            // Grupos que lo tienen en el acta; subconsulta para no duplicar filas (B27)
            ->select('logotipos.*')
            ->selectSub(function ($query) {
                $query->from('grupos')->selectRaw('COUNT(*)')->whereColumn('grupos.logoSep', 'logotipos.archivo');
            }, 'grupos')
            ->when($request->filled('activo'), function ($query) use ($request) {
                $query->where('activo', (int) $request->query('activo') ? 1 : 0);
            })
            ->orderBy('descripcion')
            ->get()
            ->map(function ($logotipo) {
                return $this->formatea($logotipo);
            });

        // Lista vacía = 200 con [] (B11)
        return $this->returnData('logotipos', $logotipos, 200);
    }

    public function show($idLogotipo)
    {
        $logotipo = Logotipo::find($idLogotipo);

        if (!$logotipo) {
            return $this->returnEstatus('Logotipo no encontrado', 404, null);
        }

        $logotipo->grupos = $this->gruposQueLoUsan($logotipo->archivo);

        return $this->returnData('logotipo', $this->formatea($logotipo), 200);
    }

    // Sirve la imagen; es la única respuesta que no es JSON porque el navegador la usa en un <img>
    public function imagen($archivo)
    {
        // Solo archivos del catálogo: el nombre nunca se usa como ruta sin buscarlo antes
        $logotipo = Logotipo::where('archivo', $archivo)->first();

        if (!$logotipo || !Storage::disk('local')->exists($this->ruta($logotipo->archivo))) {
            return $this->returnEstatus('Imagen no encontrada', 404, null);
        }

        $ruta = Storage::disk('local')->path($this->ruta($logotipo->archivo));
        // El tipo sale del contenido, no de la extensión: al reemplazar, un .png puede guardar un JPG
        $tipo = (new \finfo(FILEINFO_MIME_TYPE))->file($ruta) ?: 'application/octet-stream';

        return response()->file($ruta, [
            'Content-Type' => $tipo,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'descripcion' => 'required|string|max:100',
            'activo' => 'nullable|in:0,1',
            'imagen' => $this->reglaImagen(),
        ], $this->mensajes());

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $descripcion = $this->normaliza($request->descripcion);
        if ($this->repetido($descripcion, null)) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, [
                'descripcion' => ['Ya existe un logotipo con el nombre ' . $descripcion . '.'],
            ]);
        }

        // Nombre único y corto: cabe en grupos.logoSep (varchar 60)
        $extension = $request->file('imagen')->guessExtension() === 'png' ? 'png' : 'jpg';
        $archivo = 'logo-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.' . $extension;

        if (!Storage::disk('local')->putFileAs(self::CARPETA, $request->file('imagen'), $archivo)) {
            return $this->returnEstatus('No se pudo guardar la imagen', 500, null);
        }

        try {
            $logotipo = Logotipo::create([
                'descripcion' => $descripcion,
                'archivo' => $archivo,
                'activo' => $request->has('activo') ? (int) $request->activo : 1,
                'fechaAlta' => now(),
            ]);
        } catch (QueryException $e) {
            // Sin registro no debe quedar la imagen suelta
            Storage::disk('local')->delete($this->ruta($archivo));

            if ($e->getCode() == '23000') {
                return $this->returnEstatus('El logotipo ya existe', 400, null);
            }

            return $this->returnEstatus('Error al guardar el logotipo', 400, null);
        }

        $logotipo->grupos = 0;

        return $this->returnData('logotipo', $this->formatea($logotipo), 200);
    }

    // Cambia nombre y/o activo; lo que no llega se conserva (B23)
    public function update(Request $request, $idLogotipo)
    {
        $logotipo = Logotipo::find($idLogotipo);

        if (!$logotipo) {
            return $this->returnEstatus('Logotipo no encontrado', 404, null);
        }

        $validator = Validator::make($request->all(), [
            'descripcion' => 'sometimes|required|string|max:100',
            'activo' => 'sometimes|required|in:0,1',
        ], $this->mensajes());

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $cambios = [];

        if ($request->has('descripcion')) {
            $cambios['descripcion'] = $this->normaliza($request->descripcion);
            if ($this->repetido($cambios['descripcion'], $logotipo->idLogotipo)) {
                return $this->returnEstatus('Error en la validacion de los datos', 400, [
                    'descripcion' => ['Ya existe un logotipo con el nombre ' . $cambios['descripcion'] . '.'],
                ]);
            }
        }

        if ($request->has('activo')) {
            $cambios['activo'] = (int) $request->activo;
        }

        if ($cambios) {
            $cambios['fechaModificacion'] = now();
            $logotipo->update($cambios);
        }

        $logotipo->grupos = $this->gruposQueLoUsan($logotipo->archivo);

        return $this->returnData('logotipo', $this->formatea($logotipo), 200);
    }

    // Reemplaza la imagen conservando el nombre del archivo, así los grupos que lo usan ven la nueva
    public function cambiarImagen(Request $request, $idLogotipo)
    {
        $logotipo = Logotipo::find($idLogotipo);

        if (!$logotipo) {
            return $this->returnEstatus('Logotipo no encontrado', 404, null);
        }

        $validator = Validator::make($request->all(), [
            'imagen' => $this->reglaImagen(),
        ], $this->mensajes());

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        if (!Storage::disk('local')->putFileAs(self::CARPETA, $request->file('imagen'), $logotipo->archivo)) {
            return $this->returnEstatus('No se pudo guardar la imagen', 500, null);
        }

        $logotipo->update(['fechaModificacion' => now()]);
        $logotipo->grupos = $this->gruposQueLoUsan($logotipo->archivo);

        return $this->returnData('logotipo', $this->formatea($logotipo), 200);
    }

    public function destroy($idLogotipo)
    {
        $logotipo = Logotipo::find($idLogotipo);

        if (!$logotipo) {
            return $this->returnEstatus('Logotipo no encontrado', 404, null);
        }

        // grupos.logoSep no tiene llave foránea: la API protege las actas que ya lo usan
        $grupos = $this->gruposQueLoUsan($logotipo->archivo);
        if ($grupos > 0) {
            return $this->returnEstatus(
                'No se puede eliminar: ' . $grupos . ($grupos === 1 ? ' grupo lo usa' : ' grupos lo usan') . ' en el acta. Desactívalo para que ya no se pueda elegir.',
                400,
                null
            );
        }

        try {
            $logotipo->delete();
        } catch (QueryException $e) {
            if ($e->getCode() == '23000') {
                return $this->returnEstatus('No se puede eliminar, el logotipo esta siendo utilizado', 400, null);
            }

            return $this->returnEstatus('Error al eliminar el logotipo', 400, null);
        }

        Storage::disk('local')->delete($this->ruta($logotipo->archivo));

        return $this->returnEstatus('Logotipo eliminado', 200, null);
    }

    // ---------- Apoyo ----------

    private function formatea($logotipo)
    {
        return [
            'idLogotipo' => (int) $logotipo->idLogotipo,
            'descripcion' => trim(str_replace("\r", '', (string) $logotipo->descripcion)),
            'archivo' => $logotipo->archivo,
            'activo' => (int) $logotipo->activo,
            'grupos' => (int) ($logotipo->grupos ?? 0),
            // Sin imagen en la API: la pantalla la toma de /secciones/img/logos (logotipos anteriores al catálogo)
            'tieneImagen' => Storage::disk('local')->exists($this->ruta($logotipo->archivo)),
            'fechaAlta' => $logotipo->fechaAlta ? substr((string) $logotipo->fechaAlta, 0, 19) : null,
            'fechaModificacion' => $logotipo->fechaModificacion ? substr((string) $logotipo->fechaModificacion, 0, 19) : null,
        ];
    }

    private function gruposQueLoUsan($archivo)
    {
        return (int) DB::table('grupos')->where('logoSep', $archivo)->count();
    }

    // Duplicado comparado normalizado y sin contar el que se edita (B16)
    private function repetido($descripcion, $idLogotipo)
    {
        return Logotipo::whereRaw("UPPER(TRIM(REPLACE(descripcion, CHAR(13), ''))) = ?", [$descripcion])
            ->when($idLogotipo, function ($query) use ($idLogotipo) {
                $query->where('idLogotipo', '<>', $idLogotipo);
            })
            ->exists();
    }

    private function ruta($archivo)
    {
        return self::CARPETA . '/' . basename((string) $archivo);
    }

    // PNG o JPG; sin SVG, que puede traer código
    private function reglaImagen()
    {
        return 'required|file|mimes:png,jpg,jpeg|max:' . self::MAX_KB;
    }

    private function mensajes()
    {
        return [
            'descripcion.required' => 'Escribe el nombre del logotipo.',
            'descripcion.max' => 'El nombre admite hasta 100 caracteres.',
            'activo.in' => 'El estado debe ser activo o inactivo.',
            'imagen.required' => 'Elige la imagen del logotipo.',
            'imagen.file' => 'La imagen no se recibió completa; vuelve a elegirla.',
            'imagen.uploaded' => 'La imagen no se pudo subir; revisa que pese menos de 2 MB.',
            'imagen.mimes' => 'La imagen debe ser PNG o JPG.',
            'imagen.max' => 'La imagen debe pesar menos de 2 MB.',
        ];
    }

    // Como se guarda: sin espacios ni \r a los lados y en mayúsculas (B19)
    private function normaliza($valor)
    {
        return mb_strtoupper(trim(str_replace("\r", '', (string) $valor)), 'UTF-8');
    }
}
