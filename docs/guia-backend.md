# Guía de backend — apirest (SIAWEB)

Cómo está armado el backend de SIAWEB y cómo crear una aplicación nueva siguiendo el mismo diseño. La guía del front está en [guia-frontend.md](guia-frontend.md).

## 1. Panorama

```
Navegador ──▶ siaweb.com.mx/secciones/<pantalla>   (PHP + jQuery, ver guía de frontend)
                  │  $.ajax / cURL (JSON)
                  ▼
             api.pruebas.siaweb.com.mx/api/...      (este repositorio: Laravel 11)
                  │  Eloquent / Query Builder
                  ▼
             MySQL siaweb_pruebas  (producción: siaweb_produccion, nunca se toca desde aquí)
```

- **apirest** es una API REST en Laravel 11 que solo responde JSON. No genera páginas.
- Las rutas no piden autenticación ni token. La sesión del usuario vive en el sitio de SIAWEB (PHP); si la API necesita saber quién es el usuario, la pantalla le manda el `uid` en la petición.
- CORS usa la configuración por defecto de Laravel 11 (sin `config/cors.php`): acepta llamadas a `api/*` desde cualquier origen.
- No hay `.env`: la conexión por defecto está en `config/database.php` y cacheada en `bootstrap/cache/config.php`. Esa configuración trae credenciales; no las copies a documentos, mensajes ni otros archivos.

## 2. Estructura de carpetas

| Carpeta | Contenido |
|---|---|
| `routes/api.php` | Índice de módulos: un bloque `Route::prefix('<recurso>')` por recurso, en orden alfabético, que hace `require` del archivo de rutas. |
| `routes/<modulo>/<recurso>.php` | Rutas de un recurso. Módulos: `admisiones`, `auditoria`, `escolar`, `general`, `nomina`, `seguridad`, `tesoreria`. |
| `app/Http/Controllers/Api/<modulo>/` | Un controlador por recurso (`XController`). |
| `app/Http/Controllers/Api/<modulo>/Concerns/` | Traits con lógica compartida (ej. `ManejaHorarios`). |
| `app/Http/Controllers/Controller.php` | Controlador base con los helpers de respuesta, PDF y Excel. |
| `app/Models/<modulo>/` | Modelos Eloquent. |
| `database/migrations/` | Migraciones. **No reflejan la base real** (ver sección 5). |
| `tests/Feature/` | Pruebas de cada API sobre SQLite en memoria. |
| `entorno-local/` | Ambiente para probar pantallas + API con una copia local de la base. |
| `frontend/<pantalla>/` | Pantallas de `/secciones` (ver guía de frontend). |

La ruta de cada archivo debe coincidir con su namespace (PSR-4). Si un controlador queda en otra carpeta, no se carga y la ruta falla.

## 3. Convenciones de la API

### Rutas

- Los datos que identifican el recurso van **en la ruta**; los filtros opcionales, en query string.
  ```
  GET    /calendariopago                       lista (filtro opcional: ?pendientes=1)
  GET    /calendariopago/{idCalendarioPago}    uno
  GET    /grupos/oferta/{idNivel}/{idPeriodo}/{idCarrera}
  POST   /calendariopago/create                alta (o POST /recurso; sigue la que use el módulo)
  PUT    /calendariopago/{idCalendarioPago}    cambio
  DELETE /calendariopago/{idCalendarioPago}    baja
  ```
- Llaves compuestas: todas las partes en la ruta (`PUT /horarioprofesor/{uid}/{secuencia}`).
- Declara las rutas fijas (`/siguiente`, `/vista-previa`, `/turno/{id}`) **antes** de las que tienen parámetros (`/{id}`). Usa `->whereNumber()` cuando el parámetro sea numérico.
- Reportes del módulo: `POST /<recurso>/generaReporte` (PDF) y `POST /<recurso>/imprimeXls` (Excel), con los helpers del controlador base.

### Respuestas

Todas pasan por los helpers del controlador base:

```php
return $this->returnData('calendariosPago', $lista, 200);
// {"calendariosPago": [...], "status": 200}

return $this->returnEstatus('Calendario de pago no encontrado', 404, null);
// {"message": "Calendario de pago no encontrado", "status": 404}

return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
// {"message": "...", "error": {"fechaFin": ["..."]}, "status": 400}
```

- La clave de los datos va en camelCase: plural para listas (`detallesTurno`) y singular para un registro (`detalleTurno`).
- Códigos: `200` éxito, `400` validación o regla de negocio, `404` no existe, `500` error inesperado.
- **Lista vacía:** en recursos nuevos responde `200` con `[]`. Algunos recursos viejos responden `404` cuando no hay registros (`GET /defaultturno/{id}`, `GET /horarioprofesor/{uid}`); las pantallas lo tratan como lista vacía.
- Los mensajes van en español y deben decir qué pasó y, si aplica, contra qué choca: *"Se traslapa con CLASE del MIÉRCOLES (18:00 - 19:40)"*.

### Validación y reglas de negocio

1. Formato con `Validator::make(...)`; si falla, `returnEstatus('Error en la validacion de los datos', 400, $validator->errors())`.
2. Reglas de negocio después, con su propio mensaje (empalmes, registros procesados que ya no se editan, existencia de llaves).
3. Toda regla que aplica la pantalla también se valida en la API: el front ayuda, la API decide.
4. Operaciones de varios pasos (procesar un pago, cerrar una vigencia y abrir otra) van dentro de `DB::transaction(...)`.

### Errores de base de datos

```php
} catch (QueryException $e) {
    if ($e->getCode() == '23000') {
        // Llave duplicada o registro en uso por otra tabla
        return $this->returnEstatus('No se puede eliminar, esta siendo utilizado', 400, null);
    }
    return $this->returnEstatus('Error al guardar', 400, null);
}
```

No olvides `use Illuminate\Database\QueryException;`: sin él, el `catch` no atrapa nada y la API responde 500.

### Llaves y modelos

- Los registros nuevos usan llave autoincremental (`increments`). En tablas viejas con llave manual se calcula `max + 1`, como hacen los controladores existentes.
- **Llaves compuestas:** Eloquent solo maneja llaves simples. Para editar o borrar por llave compuesta usa el query builder con todas las partes, nunca `$modelo->save()` ni `$modelo->delete()`, porque afectan todas las filas que comparten la primera parte:
  ```php
  HorarioProfesor::where('uid', $uid)->where('secuencia', $secuencia)->update([...]);
  ```
- Si un campo no está en `$fillable`, `create()` y `update()` lo ignoran sin avisar.
- En una actualización, no sobrescribas con `null` los campos que no llegaron: usa `$request->only([...])` o revisa `$request->has('campo')`.

### Lógica compartida

Antes de escribir una utilería, revisa los traits de `Concerns/`. Por ejemplo, `Api\escolar\Concerns\ManejaHorarios`:

- `diaNumero($dia)` y `diaNombre($dia)`: aceptan `2` o `LUNES`, con o sin acento (1 = domingo … 7 = sábado).
- `seEmpalman($iniA, $finA, $iniB, $finB)` y `horaDentroDe(...)`: comparan horas `H:i` o `H:i:s`.

### Reglas de dominio que ya están decididas

- **Duración de sesión:** los minutos de una clase salen de la tabla `duracionSesion` por `idNivel` e `idTurno`. Nunca los escribas fijos en el código.
- **Firmantes del acta:** el presidente es por defecto el profesor de la materia; secretario y supervisor salen de `configuracionActas` por nivel. Los tres deben ser personas distintas.
- **Datos de nómina:** el pago guarda una copia del costo por hora y de los porcentajes al momento de procesar, para que un cambio posterior en la configuración no altere pagos cerrados.

## 4. Crear una aplicación nueva (paso a paso)

1. **Busca si ya existe.** Revisa `routes/`, `app/Http/Controllers/Api` y `app/Models`. Si existe y está roto, corrígelo en su lugar y avisa si el cambio afecta a otras pantallas.
2. **Verifica el esquema real** de las tablas (sección 5).
3. **Modelo** en `app/Models/<modulo>/`, con `$table`, `$primaryKey`, `$incrementing` y `$fillable` iguales a la tabla real.
4. **Migración**, solo si la tabla o la columna no existe. Hazla idempotente (`Schema::hasTable`, `Schema::hasColumn`) y con un `down()` que revierta.
5. **Controlador** en `app/Http/Controllers/Api/<modulo>/` (plantilla abajo).
6. **Archivo de rutas** `routes/<modulo>/<recurso>.php` y su bloque en `routes/api.php`, en orden alfabético.
7. **Prueba de feature** en `tests/Feature/<Recurso>ApiTest.php`.
8. **Prueba manual** en `entorno-local/` junto con su pantalla.
9. **Lista de subida** (sección 7).

### Plantilla de rutas — `routes/<modulo>/<recurso>.php`

```php
<?php

use App\Http\Controllers\Api\nomina\EjemploController;
use Illuminate\Support\Facades\Route;

Route::get('/', [EjemploController::class, 'index']);
Route::post('/create', [EjemploController::class, 'store']);
Route::get('/{idEjemplo}', [EjemploController::class, 'show'])->whereNumber('idEjemplo');
Route::put('/{idEjemplo}', [EjemploController::class, 'update'])->whereNumber('idEjemplo');
Route::delete('/{idEjemplo}', [EjemploController::class, 'destroy'])->whereNumber('idEjemplo');
```

Bloque en `routes/api.php`:

```php
Route::prefix('ejemplos')->group(function () {
    require base_path('routes/nomina/ejemplos.php');
});
```

### Plantilla de controlador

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

        return $this->returnData('ejemplos', $ejemplos, 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'descripcion' => 'required|max:255',
            'fechaInicio' => 'required|date',
            'fechaFin' => 'required|date|after:fechaInicio',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        // Reglas de negocio después del formato, con su propio mensaje
        if (Ejemplo::where('descripcion', mb_strtoupper(trim($request->descripcion), 'UTF-8'))->exists()) {
            return $this->returnEstatus('Ya existe un registro con esa descripcion', 400, null);
        }

        try {
            $ejemplo = Ejemplo::create([
                'descripcion' => mb_strtoupper(trim($request->descripcion), 'UTF-8'),
                'fechaInicio' => $request->fechaInicio,
                'fechaFin' => $request->fechaFin,
            ]);
        } catch (QueryException $e) {
            return $this->returnEstatus('Error al guardar el registro', 400, null);
        }

        return $this->returnData('ejemplo', $ejemplo, 200);
    }

    public function show($idEjemplo)
    {
        $ejemplo = Ejemplo::find($idEjemplo);

        if (!$ejemplo) {
            return $this->returnEstatus('Registro no encontrado', 404, null);
        }

        return $this->returnData('ejemplo', $ejemplo, 200);
    }

    public function update(Request $request, $idEjemplo)
    {
        $ejemplo = Ejemplo::find($idEjemplo);

        if (!$ejemplo) {
            return $this->returnEstatus('Registro no encontrado', 404, null);
        }

        $validator = Validator::make($request->all(), [
            'descripcion' => 'required|max:255',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $ejemplo->descripcion = mb_strtoupper(trim($request->descripcion), 'UTF-8');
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
                return $this->returnEstatus('No se puede eliminar, esta siendo utilizado', 400, null);
            }

            return $this->returnEstatus('Error al eliminar el registro', 400, null);
        }

        return $this->returnEstatus('Registro eliminado', 200, null);
    }
}
```

### Plantilla de prueba — `tests/Feature/EjemploApiTest.php`

Cada prueba crea en SQLite en memoria **solo** las tablas que usa el endpoint, con las columnas reales. Ejemplo completo: `tests/Feature/OfertaAsignaturasApiTest.php`.

```php
<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EjemploApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'ejemplo_test',
            'database.connections.ejemplo_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('ejemplo_test');

        Schema::create('ejemplo', function (Blueprint $table) {
            $table->increments('idEjemplo');
            $table->string('descripcion');
            $table->date('fechaInicio');
            $table->date('fechaFin');
        });
    }

    public function test_rechaza_fecha_fin_antes_de_inicio(): void
    {
        $this->postJson('/api/ejemplos/create', [
            'descripcion' => 'prueba',
            'fechaInicio' => '2026-12-10',
            'fechaFin' => '2026-12-01',
        ])->assertStatus(400)->assertJsonPath('message', 'Error en la validacion de los datos');
    }

    public function test_crea_y_regresa_en_mayusculas(): void
    {
        $this->postJson('/api/ejemplos/create', [
            'descripcion' => 'prueba',
            'fechaInicio' => '2026-12-01',
            'fechaFin' => '2026-12-10',
        ])->assertOk()->assertJsonPath('ejemplo.descripcion', 'PRUEBA');
    }
}
```

## 5. La base de datos real manda

Los modelos y migraciones del repositorio **no coinciden** con la base real. Hay modelos con columnas que no existen y tablas que guardan los datos de otra forma (por ejemplo, `horarios` tiene una fila por sesión, no por día).

- Antes de diseñar, consulta las columnas reales de `siaweb_pruebas` con `SHOW COLUMNS FROM <tabla>`, usando un script de solo lectura.
- Lo ya comprobado está en `.claude/skills/siaweb-api/references/esquema-verificado.md`.
- MySQL distingue mayúsculas en los nombres de tabla: `duracionSesion`, `diasFestivos`, `dtlTurno`, `horarioProfesor`.
- `siaweb_pruebas` la comparten otras personas y a veces se restaura. Correr una migración ahí cambia el servidor de pruebas para todos: hazlo solo con autorización, una por una, revisando el resultado.
- Nunca toques `siaweb_produccion`.

## 6. Trampas conocidas

| Trampa | Qué hacer |
|---|---|
| `turno.descripcion` y `nivel.descripcion` traen `\r` al final | `trim()` antes de responder o comparar. |
| `CONCAT` en MySQL devuelve `NULL` si un apellido es nulo | Arma nombres en PHP o con `CONCAT_WS`. |
| `grupos`: el modelo declara `grupoSec` y el código consulta `gruposec` | Usa `Grupo::where('gruposec', $id)->update([...])` o `DB::table('grupos')`, no `$grupo->update()`. |
| `leftJoin` con `horarios` duplica filas | Usa `selectSub` cuando solo necesitas contar o saber si existe. |
| Catálogos con formato raro | `GET /periodos/{idNivel}` responde con la clave `$periodos`; `GET /carreras` solo trae carreras con plan. |
| `GET /diasfestivos/{year}` inserta festivos en cada llamada | No la llames para probar. |
| Carbon 3 devuelve `diffInDays` como `float` | Conviértelo a entero antes de usar `intdiv`. |
| `php artisan route:list` falla por un controlador inexistente (`RolSegController`) | Comprueba tus rutas con las pruebas de feature. |

## 7. Probar

1. **Sintaxis:** `C:/xampp/php/php.exe -l <archivo>`.
2. **Pruebas de feature:**
   ```bash
   C:/xampp/php/php.exe vendor/bin/phpunit tests/Feature/EjemploApiTest.php
   ```
   `ExampleTest` falla por falta de `APP_KEY`; no tiene que ver con tu cambio.
3. **API + pantalla con datos reales, sin tocar el servidor:** `entorno-local/iniciar.bat` levanta la API en `http://127.0.0.1:8000/api` contra una copia SQLite de `siaweb_pruebas`. Si tu aplicación usa tablas nuevas, agrégalas a `$tablas` en `entorno-local/copiar-datos.php` y corre `actualizar-datos.bat`. Detalles en `entorno-local/LEEME.md`.
4. **Escrituras contra `siaweb_pruebas`:** solo dentro de `DB::beginTransaction()` … `DB::rollBack()`, comprobando antes que `SELECT DATABASE()` sea `siaweb_pruebas`.
5. **Servidores reales** (`api.pruebas.siaweb.com.mx`): solo GET. Un POST, PUT o DELETE cambia datos compartidos y no se puede deshacer.

## 8. Subir al servidor

La subida la hace una persona; prepara una lista en este orden:

1. Modelos.
2. Traits (`Concerns/`).
3. Controladores.
4. Archivos de rutas del módulo (`routes/<modulo>/<recurso>.php`).
5. **Solo los bloques nuevos** de `routes/api.php`, no el archivo completo: la copia local puede traer rutas a archivos que no existen en el servidor, y eso tumba toda la API.
6. Migraciones, si las hay, y quién las corre (con autorización).
7. `php artisan route:clear` en el servidor.
8. Un `curl` de verificación por endpoint nuevo, con la respuesta esperada:
   ```bash
   curl -s https://api.pruebas.siaweb.com.mx/api/ejemplos
   ```

Antes de armar la lista, revisa `git status` y `git diff`: si un archivo trae cambios de otra persona, se subirán juntos. No incluyas `tests/`, `.claude/`, `entorno-local/` ni `frontend/`.
