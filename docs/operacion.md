# Operación — instalar, probar y subir

Pasos prácticos para trabajar en SIAWEB. Las reglas y el diseño están en [guia-backend.md](guia-backend.md) y [guia-frontend.md](guia-frontend.md).

## 1. Requisitos e instalación

| Necesitas | Versión | Nota |
|---|---|---|
| PHP | 8.2 o mayor (se usa 8.4 de XAMPP) | Con las extensiones `pdo_mysql`, `pdo_sqlite`, `mbstring`, `curl`, `zip` y `gd` activas en `php.ini`. |
| Composer | 2.x | Para instalar `vendor/`. |
| Git | cualquiera | El repositorio usa la rama `master` para trabajar. |
| Acceso a MySQL | `siaweb_pruebas` | Solo para verificar columnas y para copiar datos al ambiente local. Pide las credenciales a quien administra el servidor; no vienen en esta guía. |

```bash
git clone <url-del-repositorio> apirest
cd apirest
composer install
php vendor/bin/phpunit tests/Feature        # comprueba que todo arranca
```

- En esta guía los comandos usan `C:/xampp/php/php.exe`, que es donde está PHP en la máquina original. Si `php` está en tu `PATH`, usa solo `php`.
- Para levantar la API sola: `php artisan serve` (queda en `http://127.0.0.1:8000/api`). Para API + pantallas con datos, usa `entorno-local/` (sección 4).

## 2. Ver las columnas reales de una tabla

Script de solo lectura (regla B24). Guárdalo fuera del repositorio y córrelo con `php columnas.php <tabla>` desde la carpeta de apirest:

```php
<?php
// Solo lectura: muestra las columnas reales de una tabla de siaweb_pruebas
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db;
if ($db !== 'siaweb_pruebas') exit("La conexión apunta a $db, no a siaweb_pruebas\n");
foreach (Illuminate\Support\Facades\DB::select('SHOW COLUMNS FROM `' . str_replace('`', '', $argv[1]) . '`') as $c) {
    echo "$c->Field\t$c->Type\t" . ($c->Null === 'NO' ? 'NOT NULL' : '') . "\t$c->Key\n";
}
```

## 3. Prueba de feature (API)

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

### Cómo correr las pruebas

1. **Sintaxis:** `C:/xampp/php/php.exe -l <archivo>`.
2. **Pruebas de feature:**
   ```bash
   C:/xampp/php/php.exe vendor/bin/phpunit tests/Feature/EjemploApiTest.php
   ```
   `ExampleTest` falla por falta de `APP_KEY`; no tiene que ver con tu cambio.
3. **API + pantalla con datos reales, sin tocar el servidor:** `entorno-local/iniciar.bat` levanta la API en `http://127.0.0.1:8000/api` contra una copia SQLite de `siaweb_pruebas`. Si tu aplicación usa tablas nuevas, agrégalas a `$tablas` en `entorno-local/copiar-datos.php` y corre `actualizar-datos.bat`. Detalles en `entorno-local/LEEME.md`.
4. **Escrituras contra `siaweb_pruebas`:** solo dentro de `DB::beginTransaction()` … `DB::rollBack()`, comprobando antes que `SELECT DATABASE()` sea `siaweb_pruebas`.
5. **Servidores reales** (`api.pruebas.siaweb.com.mx`): solo GET. Un POST, PUT o DELETE cambia datos compartidos y no se puede deshacer.

## 4. Probar pantallas en local

### Ambiente local (recomendado)

`entorno-local/` sirve las pantallas con el código de apirest de este repositorio y una copia SQLite de `siaweb_pruebas`. Lo que guardes ahí no llega a ningún servidor.

1. Doble clic en `entorno-local/iniciar.bat`.
2. Abre `http://127.0.0.1:8001/secciones/<nombre>`. La API queda en `http://127.0.0.1:8000/api`.
3. Si tu pantalla usa tablas nuevas, agrégalas a `$tablas` en `entorno-local/copiar-datos.php` y corre `actualizar-datos.bat`.
4. Cada petición queda en `entorno-local/datos/peticiones.log`, útil para ver qué hizo la pantalla.

### Qué revisar

Filtros y cascada, búsqueda, selección, cada pestaña, validaciones (incluidas las que rechaza la API), guardar, editar, eliminar con confirmación, estados vacíos y modo oscuro.

### Limitaciones del ambiente local

El layout es simulado: no hay menú, sesión, Hope UI ni `crud/utils.php` reales, y el botón Excel no funciona. Esas partes se revisan en el servidor de pruebas.

## 5. Subir la API al servidor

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

## 6. Entregar una pantalla

- El archivo final queda en `frontend/<nombre>/<nombre>.php` y se sube a `/secciones/` del sitio.
- El código del sitio (layout, menú, `crud/utils.php`, `crud/get.php`, permisos por perfil) **no está en este repositorio**. Dar de alta la pantalla en el menú y en los perfiles se hace del lado del sitio; confírmalo con quien lo administra.
- Acompáñalo con:
  - Las rutas de la API que usa y cuáles faltan en `api.pruebas`.
  - Los ids o comportamientos que cambiaron respecto a la versión anterior, si reemplaza una pantalla existente.
  - Lo que no se pudo probar (layout real, Excel, sesión).

### Prototipos

Para validar un diseño con usuarios antes de conectarlo, `frontend/esquema-pago/` tiene una versión en HTML con una API simulada (`js/esquema-pago-demo.js`, se activa con `?demo=1`). `generar-secciones.php` convierte esas pantallas al formato de `/secciones`:

```bash
C:/xampp/php/php.exe frontend/esquema-pago/generar-secciones.php
```
