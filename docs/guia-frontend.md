# Guía de frontend — pantallas de /secciones (SIAWEB)

Cómo está armado el front de SIAWEB y cómo crear una pantalla nueva siguiendo el mismo diseño. La guía del backend está en [guia-backend.md](guia-backend.md).

## 1. Panorama

Cada pantalla de `https://siaweb.com.mx/secciones/<nombre>` es **un solo archivo PHP** (`<nombre>.php`) que el layout del sitio incluye dentro de la página.

**El layout ya trae** (no lo repitas en tu archivo):

- `<html>`, `<head>`, menú lateral, barra superior y sesión del usuario (`validar.php`).
- jQuery, Bootstrap 5 (con `bootstrap.Modal`), Bootstrap Icons (`bi bi-...`) y la fuente Titillium Web.
- La plantilla Hope UI 2.0, que pone la clase `.dark` en el `body` en modo oscuro.

**Tu archivo trae:**

- Los catálogos que no cambian, leídos con cURL desde PHP.
- El HTML de la pantalla, desde `<body>`.
- Sus estilos en un `<style>` y su JavaScript en un `<script>`, todo dentro del mismo archivo.

Así se sube **un solo archivo** al servidor.

```
siaweb.com.mx/secciones/<nombre>
 ├─ layout del sitio (menú, sesión, jQuery, Bootstrap, Hope UI)
 └─ include <nombre>.php
      ├─ PHP: includes + $apiUrl + catálogos (cURL)
      ├─ <style>   tokens y componentes bajo .<prefijo>
      ├─ HTML      filtros, tabla, detalle, modales
      └─ <script>  estado, api() con $.ajax, pintado, eventos
                      │
                      ▼
               apirest  (https://api.pruebas.siaweb.com.mx/api)
```

Las pantallas viven en este repositorio en `frontend/<nombre>/<nombre>.php`. **Ejemplo de referencia completo y probado:** `frontend/oferta-asignaturas/oferta-asignaturas.php`. Léelo antes de empezar una pantalla nueva.

## 2. Estructura del archivo

El orden es siempre el mismo:

1. **Includes del sistema**, tal cual están en las páginas reales.
2. **`$apiUrl`**: la dirección de apirest en una sola variable, que se puede cambiar con la variable de entorno `SIAWEB_API_URL` para probar en local.
3. **Catálogos fijos con cURL** (niveles, carreras, formatos…). Si la API falla, la función regresa `[]` para que la página cargue aunque falte un catálogo.
4. **`<body>`** y, si la pantalla tiene reporte, el botón Excel del sitio (`.list_btn_header`, `.button_reporte`, `<template id="excel">` con `reporte2()` y `js/crud/utils.js`).
5. **`<style>`** con todo bajo un prefijo propio.
6. **HTML** de la pantalla y de sus modales.
7. **`<script>`** al final, dentro de una función autoejecutable.

### Prefijo

Elige un prefijo corto para la pantalla (por ejemplo `ofa` en Oferta de asignaturas) y úsalo en:

- **Clases CSS:** `.ofa`, `.ofa-tabla`, `.ofa-modal`… Así tus estilos no tocan otras secciones.
- **Ids:** `#ofa-nivel`, `#ofa-alerta-general`… El layout puede tener ids genéricos como `#nivel`.
- **Variables CSS:** `--ofa-accent`, `--ofa-surface`…

## 3. Plantilla de pantalla

Copia esto a `frontend/<nombre>/<nombre>.php`, cambia el prefijo `ejm` por el tuyo y ajusta las rutas de la API.

```php
<?php
// Llamar al CRUD/UTILS
include 'crud/utils.php';
// Llamar al CRUD/GET
include 'crud/get.php';

// Dirección de apirest; en otro servidor se cambia con la variable de entorno SIAWEB_API_URL
$apiUrl = rtrim(getenv('SIAWEB_API_URL') ?: 'https://api.pruebas.siaweb.com.mx/api', '/');

// Catálogos que no cambian mientras se usa la pantalla; si la API falla regresa un arreglo vacío
function ejmCatalogo($endpoint, $clave)
{
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => $endpoint,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array('Accept: application/json')
    ));
    $data = curl_exec($curl);
    $http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($data === false || $http_code != 200) {
        return [];
    }
    $json = json_decode($data, true);
    return $json[$clave] ?? [];
}

$niveles = ejmCatalogo($apiUrl . '/niveles', 'niveles');
$jsonOpciones = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<body>
  <style>
    /* Sistema de diseño SIAWEB; todo vive bajo .ejm para no tocar otras secciones */
    .ejm, .ejm-modal {
      --ejm-surface: #ffffff; --ejm-muted: #edf1ed; --ejm-border: #dfe5df;
      --ejm-text: #1b221c; --ejm-text-muted: #5c665d;
      --ejm-accent: #1c7a3d; --ejm-accent-strong: #146130; --ejm-accent-soft: #e2f4e9;
      --ejm-bad-bg: #fbe7e4; --ejm-bad-text: #a23b2e; --ejm-danger: #c0392b;
      --ejm-on-accent: #ffffff; --ejm-shadow: rgba(20, 30, 20, .10);
      color: var(--ejm-text);
    }
    .dark .ejm, .dark .ejm-modal {
      --ejm-surface: #1c211e; --ejm-muted: #252b27; --ejm-border: #343c36;
      --ejm-text: #e8ece8; --ejm-text-muted: #9aa79c;
      --ejm-accent: #3fbf70; --ejm-accent-strong: #57d184; --ejm-accent-soft: #1c3226;
      --ejm-bad-bg: #3a221d; --ejm-bad-text: #f0a08f;
      --ejm-on-accent: #0f1a12; --ejm-shadow: rgba(0, 0, 0, .45);
    }
    .ejm .ejm-label, .ejm-modal .ejm-label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
    .ejm .form-select, .ejm .form-control, .ejm-modal .form-control { border: 1.5px solid var(--ejm-border); border-radius: 10px; background-color: var(--ejm-surface); color: var(--ejm-text); }
    .ejm .form-select:focus, .ejm .form-control:focus, .ejm-modal .form-control:focus { border-color: var(--ejm-accent); box-shadow: 0 0 0 3px var(--ejm-accent-soft); }
    .ejm .ejm-card { background: var(--ejm-surface); border: 1px solid var(--ejm-border); border-radius: 14px; box-shadow: 0 10px 30px var(--ejm-shadow); padding: 18px; }
    .ejm .ejm-tabla { width: 100%; font-size: 14px; color: var(--ejm-text); margin: 0; }
    .ejm .ejm-tabla thead th { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--ejm-text-muted); background: var(--ejm-muted); padding: 10px 12px; }
    .ejm .ejm-tabla td { padding: 10px 12px; border-top: 1px solid var(--ejm-muted); vertical-align: middle; background: transparent; color: var(--ejm-text); }
    .ejm .ejm-vacio { text-align: center; padding: 28px 16px; color: var(--ejm-text-muted); font-size: 14px; }
    .ejm .ejm-vacio strong { display: block; color: var(--ejm-text); font-size: 15px; margin-bottom: 4px; }
    .ejm .ejm-alerta, .ejm-modal .ejm-alerta { display: flex; gap: 8px; align-items: flex-start; background: var(--ejm-bad-bg); color: var(--ejm-bad-text); border-radius: 10px; padding: 10px 12px; font-size: 14px; }
    .ejm .ejm-btn, .ejm-modal .ejm-btn { padding: 9px 18px; border-radius: 10px; font-size: 14px; font-weight: 600; border: 1.5px solid transparent; }
    .ejm .ejm-btn.primario, .ejm-modal .ejm-btn.primario { background: var(--ejm-accent); color: var(--ejm-on-accent); }
    .ejm .ejm-btn.secundario, .ejm-modal .ejm-btn.secundario { background: var(--ejm-surface); border-color: var(--ejm-border); color: var(--ejm-text); }
    .ejm .ejm-btn.peligro, .ejm-modal .ejm-btn.peligro { background: var(--ejm-danger); color: #ffffff; }
    .ejm .ejm-btn-icono { width: 32px; height: 32px; border-radius: 999px; border: 1px solid var(--ejm-border); background: transparent; color: var(--ejm-text-muted); }
    .ejm .ejm-btn-icono:hover { border-color: var(--ejm-accent); color: var(--ejm-accent-strong); }
    .ejm-modal .modal-content { background: var(--ejm-surface); color: var(--ejm-text); border: 1px solid var(--ejm-border); border-radius: 14px; box-shadow: 0 10px 30px var(--ejm-shadow); }
    .ejm-modal .modal-header { border-bottom: 0; padding: 18px 22px; }
    .ejm-modal .modal-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 12px; }
    .ejm-modal .modal-body { padding: 4px 22px 22px; display: flex; flex-direction: column; gap: 14px; }
    .ejm-modal .modal-footer { border-top: 1px solid var(--ejm-muted); padding: 14px 22px; gap: 10px; }
    .ejm-modal .ejm-icono { width: 34px; height: 34px; border-radius: 999px; background: var(--ejm-accent-soft); color: var(--ejm-accent-strong); display: inline-flex; align-items: center; justify-content: center; }
    .ejm-modal .ejm-icono.peligro { background: var(--ejm-bad-bg); color: var(--ejm-danger); }
    .ejm-modal .ejm-resumen { background: var(--ejm-bad-bg); color: var(--ejm-bad-text); border-radius: 10px; padding: 12px 14px; font-size: 14px; }
  </style>

  <div class="ejm" id="ejm">
    <div class="row g-3 mb-4 align-items-end">
      <div class="col-md-4">
        <label class="ejm-label" for="ejm-nivel">Nivel</label>
        <select class="form-select" id="ejm-nivel">
          <option value="">Selecciona un nivel</option>
          <?php foreach ($niveles as $nivel): ?>
          <option value="<?= htmlspecialchars($nivel['idNivel']) ?>"><?= htmlspecialchars(trim($nivel['descripcion'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-8 text-md-end">
        <button type="button" class="ejm-btn primario" id="ejm-nuevo"><i class="bi bi-plus-lg"></i> Nuevo</button>
      </div>
    </div>

    <div id="ejm-alerta-general" class="mb-3"></div>

    <div class="ejm-card">
      <div class="table-responsive">
        <table class="ejm-tabla">
          <thead><tr><th>Descripción</th><th>Vigencia</th><th><span class="visually-hidden">Acciones</span></th></tr></thead>
          <tbody id="ejm-filas"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Nuevo / Editar: un solo modal -->
  <div class="modal fade ejm-modal" id="ejm-modal-form" tabindex="-1" aria-labelledby="ejm-titulo-form" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" id="ejm-form" novalidate>
        <div class="modal-header">
          <h2 class="modal-title" id="ejm-titulo-form"><span class="ejm-icono"><i class="bi bi-pencil"></i></span><span id="ejm-form-titulo">Nuevo registro</span></h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <div>
            <label class="ejm-label" for="ejm-descripcion">Descripción</label>
            <input class="form-control" id="ejm-descripcion" type="text" maxlength="255">
          </div>
          <div class="ejm-error"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="ejm-btn secundario" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="ejm-btn primario"><i class="bi bi-check2"></i> Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Confirmación de eliminar -->
  <div class="modal fade ejm-modal" id="ejm-modal-confirmar" tabindex="-1" aria-labelledby="ejm-titulo-confirmar" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title" id="ejm-titulo-confirmar"><span class="ejm-icono peligro"><i class="bi bi-trash"></i></span>Eliminar registro</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <p class="mb-0" id="ejm-confirmar-texto" style="font-size:14px"></p>
          <div class="ejm-resumen">Esta acción no se puede deshacer.</div>
          <div class="ejm-error"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="ejm-btn secundario" data-bs-dismiss="modal">Cancelar</button>
          <button type="button" class="ejm-btn peligro" id="ejm-confirmar-ok"><i class="bi bi-trash"></i> Eliminar</button>
        </div>
      </div>
    </div>
  </div>

  <script>
  (function () {
    'use strict';

    var API = <?= json_encode($apiUrl, $jsonOpciones) ?>;
    var estado = { filas: [], editando: null, borrando: null };

    // Los modales van al body para que el layout no los recorte
    $('#ejm-modal-form, #ejm-modal-confirmar').appendTo('body');
    var modalForm = new bootstrap.Modal('#ejm-modal-form');
    var modalConfirmar = new bootstrap.Modal('#ejm-modal-confirmar');

    // ---------- Utilidades ----------

    function escapar(texto) {
      return String(texto === null || texto === undefined ? '' : texto)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function alerta(mensaje) {
      return '<div class="ejm-alerta" role="alert"><i class="bi bi-exclamation-circle"></i><span>' + escapar(mensaje) + '</span></div>';
    }

    function vacio(titulo, texto) {
      return '<div class="ejm-vacio"><strong>' + escapar(titulo) + '</strong>' + escapar(texto || '') + '</div>';
    }

    // Llamada a apirest; rechaza con un mensaje legible
    function api(metodo, ruta, datos) {
      var diferido = $.Deferred();
      $.ajax({
        url: API + ruta,
        type: metodo,
        dataType: 'json',
        contentType: datos ? 'application/json' : undefined,
        data: datos ? JSON.stringify(datos) : undefined
      }).done(function (r) {
        diferido.resolve(r);
      }).fail(function (xhr) {
        var r = xhr.responseJSON, mensaje = '';
        // apirest manda los errores de validación en "error"; Laravel, en "errors"
        var errores = r && (r.error || r.errors);
        if (errores && typeof errores === 'object') {
          $.each(errores, function (_, lista) { mensaje += [].concat(lista).join(' ') + ' '; });
        }
        mensaje = $.trim(mensaje) || (r && r.message)
          || (xhr.status === 0 ? 'No hay conexión con la API.' : 'Ocurrió un error inesperado (' + xhr.status + ').');
        diferido.reject(mensaje, xhr);
      });
      return diferido.promise();
    }

    // ---------- Carga y pintado ----------

    function cargar() {
      $('#ejm-filas').html('<tr><td colspan="3">' + vacio('Cargando…') + '</td></tr>');
      api('GET', '/ejemplos').done(function (r) {
        estado.filas = r.ejemplos || [];
        pintar();
      }).fail(function (mensaje) {
        $('#ejm-filas').html('<tr><td colspan="3">' + alerta('No se pudo cargar la lista. ' + mensaje) + '</td></tr>');
      });
    }

    function pintar() {
      if (!estado.filas.length) {
        $('#ejm-filas').html('<tr><td colspan="3">' + vacio('Sin registros', 'Agrega el primero con Nuevo.') + '</td></tr>');
        return;
      }
      $('#ejm-filas').html(estado.filas.map(function (f) {
        return '<tr><td class="fw-semibold">' + escapar(f.descripcion) + '</td>'
          + '<td>' + escapar(f.fechaInicio) + ' – ' + escapar(f.fechaFin) + '</td>'
          + '<td class="text-end text-nowrap">'
          + '<button type="button" class="ejm-btn-icono me-1" data-editar="' + escapar(f.idEjemplo) + '" aria-label="Editar ' + escapar(f.descripcion) + '"><i class="bi bi-pencil"></i></button>'
          + '<button type="button" class="ejm-btn-icono" data-eliminar="' + escapar(f.idEjemplo) + '" aria-label="Eliminar ' + escapar(f.descripcion) + '"><i class="bi bi-trash"></i></button>'
          + '</td></tr>';
      }).join(''));
    }

    // ---------- Nuevo / Editar (mismo modal) ----------

    function abrirForm(fila) {
      estado.editando = fila;
      $('#ejm-form-titulo').text(fila ? 'Editar registro' : 'Nuevo registro');
      $('#ejm-descripcion').val(fila ? fila.descripcion : '');
      $('#ejm-form .ejm-error').empty();
      modalForm.show();
    }

    $('#ejm-nuevo').on('click', function () { abrirForm(null); });

    $('#ejm-filas').on('click', '[data-editar]', function () {
      var id = String($(this).data('editar'));
      abrirForm(estado.filas.find(function (f) { return String(f.idEjemplo) === id; }));
    });

    $('#ejm-form').on('submit', function (e) {
      e.preventDefault();
      var $error = $(this).find('.ejm-error');
      var descripcion = $.trim($('#ejm-descripcion').val());
      if (!descripcion) return $error.html(alerta('Escribe la descripción.'));

      var peticion = estado.editando
        ? api('PUT', '/ejemplos/' + encodeURIComponent(estado.editando.idEjemplo), { descripcion: descripcion })
        : api('POST', '/ejemplos/create', { descripcion: descripcion });

      var $boton = $(this).find('[type=submit]').prop('disabled', true);
      peticion.done(function () {
        modalForm.hide();
        cargar();
      }).fail(function (mensaje) {
        $error.html(alerta(mensaje));
      }).always(function () {
        $boton.prop('disabled', false);
      });
    });

    // ---------- Eliminar (siempre con confirmación) ----------

    $('#ejm-filas').on('click', '[data-eliminar]', function () {
      var id = String($(this).data('eliminar'));
      estado.borrando = estado.filas.find(function (f) { return String(f.idEjemplo) === id; });
      $('#ejm-confirmar-texto').text('Se eliminará ' + estado.borrando.descripcion + '.');
      $('#ejm-modal-confirmar .ejm-error').empty();
      modalConfirmar.show();
    });

    $('#ejm-confirmar-ok').on('click', function () {
      var $boton = $(this).prop('disabled', true);
      api('DELETE', '/ejemplos/' + encodeURIComponent(estado.borrando.idEjemplo)).done(function () {
        modalConfirmar.hide();
        cargar();
      }).fail(function (mensaje) {
        $('#ejm-modal-confirmar .ejm-error').html(alerta(mensaje));
      }).always(function () {
        $boton.prop('disabled', false);
      });
    });

    cargar();
  })();
  </script>
</body>
```

## 4. Sistema de diseño

La guía completa está en `C:\Users\hdzpi\Downloads\sistema-de-diseno-siaweb.md` y su checklist de modales en `checklist-consistencia-modales.md`, en la misma carpeta. Lo esencial:

### Color

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `surface` | `#ffffff` | `#1c211e` | Tarjetas, modales, inputs |
| `muted` | `#edf1ed` | `#252b27` | Encabezados de tabla, fondos secundarios |
| `border` | `#dfe5df` | `#343c36` | Bordes |
| `text` / `text-muted` | `#1b221c` / `#5c665d` | `#e8ece8` / `#9aa79c` | Texto principal y secundario |
| `accent` | `#1c7a3d` | `#3fbf70` | **Único** color de controles activos y botones primarios |
| `accent-soft` | `#e2f4e9` | `#1c3226` | Fila seleccionada, cajas de información |
| `bad-bg` / `bad-text` | `#fbe7e4` / `#a23b2e` | `#3a221d` / `#f0a08f` | Alertas y errores |
| `danger` | `#c0392b` | `#c0392b` | Botón Eliminar |

- Nada azul en controles: el verde de marca es el único color activo.
- Lo destructivo siempre en rojo, distinto del verde de Guardar.

### Componentes y reglas

- **Filtros:** cada uno con etiqueta visible (mayúscula inicial, sin dos puntos), en cascada (nivel → periodo → carrera…), mostrando descripciones y nunca IDs crudos.
- **Tabla:** encabezados en mayúsculas grises, sin columnas que repitan lo que ya dice un filtro, y un estado vacío con título y texto de ayuda.
- **Selección compartida:** cuando hay pestañas de detalle (acta, horario…), un radio por fila y la fila activa resaltada; todas las pestañas trabajan sobre esa selección.
- **Acciones por fila:** botones de ícono o un menú ⋮ propio (posición fija, que no se salga de la pantalla) con Editar y Eliminar.
- **Modales:** ícono circular + título, una sola X, botón secundario outline y uno primario a la derecha. Se mueven al `body` con `appendTo('body')`.
- **Editar reutiliza el modal de Nuevo:** mismos campos; solo cambian el título y que llega precargado.
- **Eliminar siempre confirma** en un modal que explica qué se pierde.
- **Errores** dentro de la pantalla con el componente de alerta, nunca con `alert()`.
- **Formulario integrado en la página:** el éxito se indica con "✓ Guardado" junto al botón.
- **Datos de ejemplo:** en MAYÚSCULAS cuando representan datos de la base.

## 5. Consumo de la API

- **Catálogos que no cambian** (niveles, carreras, formatos): con cURL en PHP al cargar la página, pasados a JS con `json_encode($datos, $jsonOpciones)`.
- **Todo lo demás:** con la función `api(metodo, ruta, datos)`, que manda JSON y convierte los errores de apirest (`{message, error, status}`) en un mensaje legible.
- Arma las rutas como las define el backend: los ids en la ruta y cada parte con `encodeURIComponent`.
- **Particularidades conocidas de apirest:**
  - `GET /periodos/{idNivel}` responde con la clave `$periodos`.
  - Las descripciones de `nivel` y `turno` traen `\r` al final: usa `trim`.
  - Algunos recursos viejos responden 404 cuando la lista está vacía: trátalo como lista vacía.
- **Si falta un endpoint**, créalo en apirest (ver guía de backend) en lugar de rodearlo desde el front. Si no se puede en ese momento, diseña la llamada con la forma de rutas de apirest y anota la ruta exacta que falta.
- **Antes de entregar**, comprueba con `curl` qué rutas tiene hoy `api.pruebas.siaweb.com.mx`, porque suele tener una versión distinta a la del repositorio. Contra ese servidor solo haz GET.

## 6. Estado y robustez

Defectos reales que ya aparecieron al probar; evítalos desde el inicio:

- **Guarda en el estado de JS cada valor capturado** (en el evento `input`), no solo al guardar. La pantalla se repinta al cambiar de pestaña o filtrar, y lo capturado se perdía.
- **Las respuestas asíncronas no deben depender de lo que se ve en pantalla.** Valida contra el registro que se cargó y usa un contador de petición para descartar respuestas viejas cuando el usuario cambia rápido de selección.
- **Repintar la tabla no debe repintar el detalle** si la selección no cambió.
- **Escapa todo texto que venga de la API** antes de insertarlo como HTML (`escapar()`).
- Si un catálogo llega vacío, la pantalla debe seguir funcionando y decir qué falta.

## 7. Probar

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

## 8. Entregar

- El archivo final queda en `frontend/<nombre>/<nombre>.php` y se sube a `/secciones/` del sitio.
- Acompáñalo con:
  - Las rutas de la API que usa y cuáles faltan en `api.pruebas`.
  - Los ids o comportamientos que cambiaron respecto a la versión anterior, si reemplaza una pantalla existente.
  - Lo que no se pudo probar (layout real, Excel, sesión).

### Prototipos

Para validar un diseño con usuarios antes de conectarlo, `frontend/esquema-pago/` tiene una versión en HTML con una API simulada (`js/esquema-pago-demo.js`, se activa con `?demo=1`). `generar-secciones.php` convierte esas pantallas al formato de `/secciones`:

```bash
C:/xampp/php/php.exe frontend/esquema-pago/generar-secciones.php
```
