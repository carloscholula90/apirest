# Backend SIAWEB — reglas y diseño

Cómo se diseña una API de SIAWEB y qué reglas debe cumplir. Aplica a cualquier aplicación nueva de apirest (Laravel 11). La parte visual está en la skill `siaweb-secciones` (`references/reglas-y-diseno-frontend.md`); instalación, pruebas y subida, en la sección "Probar" y "Preparar la subida" de SKILL.md.

---

## Parte 1. Diseño

### 1.1 Arquitectura

```
Pantalla /secciones (PHP + jQuery)
        │  JSON por HTTP
        ▼
apirest (Laravel 11)
  routes/api.php ─▶ routes/<modulo>/<recurso>.php ─▶ Controller ─▶ Modelo / Query Builder
        │
        ▼
MySQL (siaweb_pruebas para desarrollo; siaweb_produccion en producción)
```

- La API solo responde JSON; nunca genera HTML.
- No tiene sesión ni token. El sitio SIAWEB maneja la sesión; si una operación depende del usuario, la pantalla manda su `uid`.
- Cada capa tiene una sola responsabilidad:

| Capa | Hace | No hace |
|---|---|---|
| Archivo de rutas | Declara verbos, rutas y restricciones de parámetros | Lógica |
| Controlador | Valida, aplica reglas de negocio, consulta y responde | HTML, estilos |
| Trait (`Concerns/`) | Lógica que comparten varios controladores | Responder HTTP |
| Modelo | Mapea una tabla (`$table`, llave, `$fillable`, relaciones) | Reglas de negocio |

### 1.2 Organización por módulos

Los recursos se agrupan en módulos: `admisiones`, `auditoria`, `escolar`, `general`, `nomina`, `seguridad`, `tesoreria`. Un recurso nuevo crea un archivo por capa, todos en la carpeta de su módulo:

```
routes/<modulo>/<recurso>.php
app/Http/Controllers/Api/<modulo>/<Recurso>Controller.php
app/Http/Controllers/Api/<modulo>/Concerns/<Trait>.php      (si hay lógica compartida)
app/Models/<modulo>/<Recurso>.php
```

Y un bloque en `routes/api.php`, en orden alfabético:

```php
Route::prefix('<recurso>')->group(function () {
    require base_path('routes/<modulo>/<recurso>.php');
});
```

### 1.3 Forma de las rutas

| Operación | Ruta | Respuesta |
|---|---|---|
| Listar | `GET /<recurso>` (filtros opcionales: `?idNivel=1`) | `{"<recursos>": [...], "status": 200}` |
| Consultar uno | `GET /<recurso>/{id}` | `{"<recurso>": {...}, "status": 200}` |
| Consultar por contexto | `GET /<recurso>/{idNivel}/{idPeriodo}` | lista |
| Crear | `POST /<recurso>/create` (o `POST /<recurso>` si el módulo ya lo usa) | el registro creado |
| Cambiar | `PUT /<recurso>/{id}` (todo) o `PATCH /<recurso>/{id}` (solo lo que llega) | el registro |
| Borrar | `DELETE /<recurso>/{id}` | `{"message": "... eliminado", "status": 200}` |
| Acción | `POST /<recurso>/{id}/procesar`, `GET /<recurso>/vista-previa` | según la acción |
| Reportes | `POST /<recurso>/generaReporte` (PDF), `POST /<recurso>/imprimeXls` (Excel) | |

- El nombre del recurso va en minúsculas y plural, sin guiones: `calendariopago`, `regimenesfiscales`, `horarioprofesor`.
- Los datos que identifican el registro van en la ruta; los filtros opcionales, en query string.

### 1.4 Forma de las respuestas

Todas salen de los dos helpers del controlador base:

```php
return $this->returnData('calendariosPago', $lista, 200);
// {"calendariosPago": [...], "status": 200}

return $this->returnEstatus('Calendario de pago no encontrado', 404, null);
// {"message": "Calendario de pago no encontrado", "status": 404}

return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
// {"message": "Error en la validacion de los datos", "error": {"fechaFin": ["..."]}, "status": 400}
```

| Código | Cuándo |
|---|---|
| `200` | Éxito, incluida una lista vacía (`[]`) |
| `400` | Validación, regla de negocio, llave duplicada o registro en uso |
| `404` | El registro pedido no existe |
| `500` | Error inesperado |

### 1.5 Flujo de un controlador

Cada método sigue el mismo orden:

1. **Buscar** el registro (en `show`, `update`, `destroy`); si no existe, `404`.
2. **Validar formato** con `Validator::make`; si falla, `400` con los errores por campo.
3. **Validar reglas de negocio** (duplicados, empalmes, registros cerrados), cada una con su mensaje.
4. **Normalizar** (`trim`, mayúsculas) y **guardar**, dentro de `try/catch (QueryException)`. Si son varios pasos, dentro de `DB::transaction`.
5. **Responder** con `returnData` o `returnEstatus`.

### 1.6 Datos

- **Texto de la base en MAYÚSCULAS** y sin espacios ni `\r` a los lados: `mb_strtoupper(trim(str_replace("\r", '', $valor)), 'UTF-8')`.
- **Llaves:** autoincrementales en tablas nuevas. En tablas viejas con llave manual, `max + 1`.
- **Fechas** `Y-m-d`, **horas** `H:i` al recibir (la base puede devolver `H:i:s`).
- **Días de la semana:** número de 1 (domingo) a 7 (sábado). Para convertir y comparar horas, usa el trait `Api\escolar\Concerns\ManejaHorarios` (`diaNumero`, `diaNombre`, `seEmpalman`, `horaDentroDe`).
- **Valores históricos:** cuando un cálculo cerrado depende de una configuración que puede cambiar (costo por hora, porcentajes de impuestos), se guarda una copia del valor en el registro al cerrarlo.

---

## Parte 2. Reglas

Obligatorias en todo código nuevo. Si una no se puede cumplir, se explica en la entrega por qué.

### Estructura

- **B1.** Un recurso = un archivo de rutas, un controlador y un modelo, en la carpeta de su módulo. La ruta del archivo coincide con su namespace (PSR-4); si no, la clase no carga y la ruta falla.
- **B2.** Antes de crear un recurso, busca si ya existe en `routes/`, `app/Http/Controllers/Api` y `app/Models`. Si existe y está roto, se corrige en su lugar; no se duplica.
- **B3.** La lógica que usan dos controladores va en un trait de `Concerns/`, no copiada.
- **B4.** Comentarios en español, cortos, explicando el porqué.

### Rutas

- **B5.** Los datos que identifican el registro van en la ruta; los filtros opcionales, en query string.
- **B6.** Las rutas fijas (`/vista-previa`, `/siguiente`, `/turno/{id}`) se declaran antes que las de parámetro (`/{id}`).
- **B7.** Todo parámetro numérico lleva `->whereNumber('param')`.
- **B8.** En llaves compuestas, todas las partes van en la ruta: `PUT /horarioprofesor/{uid}/{secuencia}`.

### Respuestas

- **B9.** Toda respuesta sale de `returnData` o `returnEstatus`; nunca `response()->json` suelto ni texto plano.
- **B10.** La clave de datos va en camelCase: plural en listas (`detallesTurno`), singular en un registro (`detalleTurno`).
- **B11.** Una lista vacía es `200` con `[]`, no `404`.
- **B12.** Los mensajes van en español, dicen qué pasó y, si aplica, contra qué choca: *"Se traslapa con CLASE del MIÉRCOLES (18:00 - 19:40)"*.
- **B13.** Nunca se devuelve el texto de una excepción ni SQL al cliente.

### Validación y reglas de negocio

- **B14.** Primero formato (`Validator`), después reglas de negocio, cada una con su mensaje.
- **B15.** Toda regla que aplica la pantalla también la valida la API: el front ayuda, la API decide.
- **B16.** Los duplicados se comparan normalizados (sin mayúsculas, espacios ni `\r`), excluyendo el registro que se edita.
- **B17.** Los registros cerrados o procesados (pagos procesados, sesiones impartidas) no se editan ni se borran; la API responde `400` con el motivo.
- **B18.** Una operación de varios pasos va completa dentro de `DB::transaction`: o se hace todo o nada.

### Datos y base

- **B19.** El texto se guarda en MAYÚSCULAS y sin espacios ni `\r` a los lados.
- **B20.** Se captura `QueryException`; el código `23000` significa llave duplicada o registro en uso por otra tabla. Sin `use Illuminate\Database\QueryException;` el `catch` no atrapa nada.
- **B21.** Con llave compuesta, editar y borrar se hace con el query builder y todas las partes de la llave; nunca `$modelo->save()` ni `$modelo->delete()`, que afectan a todas las filas que comparten la primera parte.
- **B22.** Todo campo que se guarda está en `$fillable`; si no, `create()` y `update()` lo ignoran sin avisar.
- **B23.** En una actualización no se sobrescriben con `null` los campos que no llegaron (`$request->only([...])` o `$request->has('campo')`).
- **B24.** El modelo se escribe a partir de las columnas reales de la tabla (`SHOW COLUMNS`), no de las migraciones ni modelos viejos del repositorio, que no coinciden con la base. Lo ya comprobado está en [esquema-verificado.md](esquema-verificado.md) (en esta misma carpeta).
- **B25.** Los nombres de tabla respetan mayúsculas: `duracionSesion`, `diasFestivos`, `dtlTurno`, `horarioProfesor`.
- **B26.** Los nombres de persona se arman en PHP o con `CONCAT_WS`; `CONCAT` devuelve `NULL` si un apellido es nulo.
- **B27.** Para contar o saber si algo existe en una tabla con varias filas por registro (como `horarios`), se usa `selectSub`, no `leftJoin`, que duplica filas.
- **B28.** Una ruta `GET` nunca escribe en la base.
- **B29.** Una migración solo se crea si la tabla o columna no existe; es idempotente (`Schema::hasTable`, `Schema::hasColumn`) y su `down()` revierte el cambio.

### Reglas de dominio ya decididas

- **B30.** La duración de una clase sale de `duracionSesion` por `idNivel` e `idTurno`; nunca se escribe fija.
- **B31.** Firmantes del acta: el presidente es por defecto el profesor de la materia; secretario y supervisor salen de `configuracionActas` por nivel; los tres son personas distintas.
- **B32.** Los cálculos de nómina guardan una copia del costo por hora y de los porcentajes al procesar.

### Seguridad

- **B33.** Ninguna credencial, contraseña ni secreto va en el código, en documentos ni en respuestas: van en variables de entorno.
- **B34.** Si una operación sensible depende del usuario (firmar, registrar una llave), la API no confía solo en el `uid` que llega: la pantalla firma un permiso con un secreto compartido y la API lo verifica. Ejemplo: `frontend/captura-calificaciones/captura-calificaciones.php` firma con `hash_hmac` y `app/Http/Controllers/Api/escolar/LlaveAccesoController.php` lo verifica.
- **B35.** Nunca se toca `siaweb_produccion` desde desarrollo.

---

## Parte 3. Plantillas

Recurso de ejemplo `ejemplos` en el módulo `nomina`. Cambia nombres, tabla y campos.

### Modelo — `app/Models/nomina/Ejemplo.php`

```php
<?php

namespace App\Models\nomina;

use Illuminate\Database\Eloquent\Model;

class Ejemplo extends Model
{
    protected $table = 'ejemplo';
    protected $primaryKey = 'idEjemplo';
    public $incrementing = true;
    public $timestamps = false;

    protected $fillable = ['descripcion', 'fechaInicio', 'fechaFin'];
}
```

### Rutas — `routes/nomina/ejemplos.php`

```php
<?php

use App\Http\Controllers\Api\nomina\EjemploController;
use Illuminate\Support\Facades\Route;

// Rutas fijas antes de las de parámetro (B6)
Route::get('/', [EjemploController::class, 'index']);
Route::post('/create', [EjemploController::class, 'store']);
Route::get('/{idEjemplo}', [EjemploController::class, 'show'])->whereNumber('idEjemplo');
Route::put('/{idEjemplo}', [EjemploController::class, 'update'])->whereNumber('idEjemplo');
Route::delete('/{idEjemplo}', [EjemploController::class, 'destroy'])->whereNumber('idEjemplo');
```

Bloque en `routes/api.php`, en orden alfabético:

```php
Route::prefix('ejemplos')->group(function () {
    require base_path('routes/nomina/ejemplos.php');
});
```

### Controlador — `app/Http/Controllers/Api/nomina/EjemploController.php`

```php
<?php

namespace App\Http\Controllers\Api\nomina;

use App\Http\Controllers\Controller;
use App\Models\nomina\Ejemplo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class EjemploController extends Controller
{
    public function index()
    {
        $ejemplos = Ejemplo::orderBy('descripcion')->get();

        // Lista vacía = 200 con [] (B11)
        return $this->returnData('ejemplos', $ejemplos, 200);
    }

    public function show($idEjemplo)
    {
        $ejemplo = Ejemplo::find($idEjemplo);

        if (!$ejemplo) {
            return $this->returnEstatus('Registro no encontrado', 404, null);
        }

        return $this->returnData('ejemplo', $ejemplo, 200);
    }

    public function store(Request $request)
    {
        $errores = $this->valida($request, null);

        if ($errores) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $errores);
        }

        try {
            $ejemplo = Ejemplo::create([
                'descripcion' => $this->normaliza($request->descripcion),
                'fechaInicio' => $request->fechaInicio,
                'fechaFin' => $request->fechaFin,
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() == '23000') {
                return $this->returnEstatus('El registro ya existe', 400, null);
            }

            return $this->returnEstatus('Error al guardar el registro', 400, null);
        }

        return $this->returnData('ejemplo', $ejemplo, 200);
    }

    public function update(Request $request, $idEjemplo)
    {
        $ejemplo = Ejemplo::find($idEjemplo);

        if (!$ejemplo) {
            return $this->returnEstatus('Registro no encontrado', 404, null);
        }

        $errores = $this->valida($request, $ejemplo);

        if ($errores) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $errores);
        }

        $ejemplo->descripcion = $this->normaliza($request->descripcion);
        $ejemplo->fechaInicio = $request->fechaInicio;
        $ejemplo->fechaFin = $request->fechaFin;
        $ejemplo->save();

        return $this->returnData('ejemplo', $ejemplo, 200);
    }

    public function destroy($idEjemplo)
    {
        $ejemplo = Ejemplo::find($idEjemplo);

        if (!$ejemplo) {
            return $this->returnEstatus('Registro no encontrado', 404, null);
        }

        try {
            $ejemplo->delete();
        } catch (QueryException $e) {
            if ($e->getCode() == '23000') {
                return $this->returnEstatus('No se puede eliminar, el registro esta siendo utilizado', 400, null);
            }

            return $this->returnEstatus('Error al eliminar el registro', 400, null);
        }

        return $this->returnEstatus('Registro eliminado', 200, null);
    }

    // Formato primero y reglas de negocio después (B14); $actual es el registro que se edita
    private function valida(Request $request, $actual)
    {
        $validator = Validator::make($request->all(), [
            'descripcion' => 'required|string|max:255',
            'fechaInicio' => 'required|date_format:Y-m-d',
            'fechaFin' => 'required|date_format:Y-m-d|after:fechaInicio',
        ], [
            'descripcion.required' => 'La descripción es obligatoria.',
            'fechaFin.after' => 'La fecha de fin debe ser posterior a la de inicio.',
        ]);

        if ($validator->fails()) {
            return $validator->errors()->toArray();
        }

        // Duplicado comparado normalizado y sin contar el registro que se edita (B16)
        $repetido = Ejemplo::whereRaw("UPPER(TRIM(REPLACE(descripcion, CHAR(13), ''))) = ?", [$this->normaliza($request->descripcion)])
            ->when($actual, function ($query) use ($actual) {
                $query->where('idEjemplo', '<>', $actual->idEjemplo);
            })
            ->exists();

        if ($repetido) {
            return ['descripcion' => ['Ya existe un registro con la descripción ' . $this->normaliza($request->descripcion) . '.']];
        }

        return [];
    }

    // Como se guarda: sin espacios ni \r a los lados y en mayúsculas (B19)
    private function normaliza($valor)
    {
        return mb_strtoupper(trim(str_replace("\r", '', (string) $valor)), 'UTF-8');
    }
}
```

### Llave compuesta (B21)

```php
// Editar y borrar con todas las partes de la llave, nunca $modelo->save() / delete()
$consulta = HorarioProfesor::where('uid', $uid)->where('secuencia', $secuencia);

// Se revisa antes: update() regresa 0 también cuando los datos no cambiaron
if (!(clone $consulta)->exists()) {
    return $this->returnEstatus('Registro no encontrado', 404, null);
}

$consulta->update([...]);
```

### Operación de varios pasos (B18)

```php
try {
    DB::transaction(function () use ($calendario, $pagos) {
        foreach ($pagos as $pago) {
            Pago::create($pago);
        }
        CalendarioPago::where('idCalendarioPago', $calendario->idCalendarioPago)->update(['procesado' => 1]);
    });
} catch (QueryException $e) {
    return $this->returnEstatus('No se pudo procesar el calendario, no se guardó nada', 400, null);
}
```
