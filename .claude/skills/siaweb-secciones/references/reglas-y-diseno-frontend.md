# Frontend SIAWEB — reglas y diseño

Cómo se diseña una pantalla de SIAWEB y qué reglas debe cumplir. Aplica a toda pantalla nueva de `siaweb.com.mx/secciones/<nombre>`. La API está en la skill `siaweb-api` (`references/reglas-y-diseno-backend.md`); instalación, pruebas y entrega, en las secciones "Probar antes de entregar" y "Entrega" de SKILL.md.

---

## Parte 1. Diseño

### 1.1 Arquitectura

Cada pantalla es **un solo archivo PHP** que el layout del sitio incluye dentro de la página.

```
siaweb.com.mx/secciones/<nombre>
 ├─ Layout del sitio: <html>, <head>, menú, barra superior, sesión,
 │  jQuery, Bootstrap 5, Bootstrap Icons, Hope UI 2.0, fuente Titillium Web
 └─ include <nombre>.php
      ├─ PHP       includes del sitio, $apiUrl, catálogos fijos con cURL
      ├─ <style>   tokens y componentes bajo el prefijo de la pantalla
      ├─ HTML      filtros, tabla, detalle, modales
      └─ <script>  estado, api() con $.ajax, pintado y eventos
                        │ JSON
                        ▼
                  apirest  (https://api.pruebas.siaweb.com.mx/api)
```

| Capa | Hace |
|---|---|
| PHP | Lee la sesión y los catálogos que no cambian (niveles, carreras) |
| HTML | Estructura fija de la pantalla y sus modales |
| CSS | Aplica el sistema de diseño bajo el prefijo de la pantalla |
| JS | Guarda el estado, llama a la API, pinta y responde a eventos |

### 1.2 Orden del archivo

1. Includes del sitio, tal cual:
   ```php
   <?php
   // Llamar al CRUD/UTILS
   include 'crud/utils.php';
   // Llamar al CRUD/GET
   include 'crud/get.php';
   ```
2. `$apiUrl`, en una sola variable que se puede cambiar por entorno:
   ```php
   $apiUrl = rtrim(getenv('SIAWEB_API_URL') ?: 'https://api.pruebas.siaweb.com.mx/api', '/');
   ```
3. Catálogos fijos con cURL; si la API falla, regresan `[]`.
4. `<body>` y, si la pantalla tiene reporte, el botón Excel del sitio (`.list_btn_header`, `.button_reporte`, `<template id="excel">`, `reporte2()`).
5. `<style>`.
6. HTML de la pantalla y de sus modales.
7. `<script>` al final, dentro de una función autoejecutable.

### 1.3 Prefijo

Cada pantalla tiene un prefijo corto (`ofa` = Oferta de asignaturas, `cca` = Captura de calificaciones) que llevan:

- Las clases: `.ofa`, `.ofa-tabla`, `.ofa-modal`.
- Los ids: `#ofa-nivel`, `#ofa-alerta-general`.
- Las variables CSS: `--ofa-accent`, `--ofa-surface`.

Así los estilos de una pantalla no tocan a otras ni chocan con ids del layout (como `#nivel`).

### 1.4 Distribución de la pantalla

El título de la sección lo pone el layout en la banda verde; la pantalla no lo repite ni le agrega descripción (F7).

```
┌──────────────────────────────────────────────────────────┐
│ Filtros en cascada (con etiqueta)            [+ Nuevo]   │
├──────────────────────────────────────────────────────────┤
│ Alerta general (solo si hay error)                       │
├──────────────────────────────────────────────────────────┤
│ Tarjeta                                                  │
│  ENCABEZADOS EN MAYÚSCULAS GRISES                        │
│  ○ fila           dato    dato     tag       ⋮           │
│  ● fila activa (fondo verde suave)           ⋮           │
├──────────────────────────────────────────────────────────┤
│ Pestañas de detalle sobre la fila seleccionada (opcional)│
└──────────────────────────────────────────────────────────┘
```

### 1.5 Color

Se declaran como variables con el prefijo de la pantalla, con su valor oscuro bajo `.dark` (Hope UI pone `.dark` en el `body`).

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `surface` | `#ffffff` | `#1c211e` | Tarjetas, modales, inputs |
| `muted` | `#edf1ed` | `#252b27` | Encabezados de tabla, fondos secundarios, separadores |
| `border` | `#dfe5df` | `#343c36` | Bordes de inputs, tarjetas |
| `text` | `#1b221c` | `#e8ece8` | Texto principal |
| `text-muted` | `#5c665d` | `#9aa79c` | Etiquetas, texto secundario |
| `text-faint` | `#8d968e` | `#6c766d` | Placeholders, íconos decorativos |
| `accent` | `#1c7a3d` | `#3fbf70` | Verde de marca: controles activos, botón primario |
| `accent-strong` | `#146130` | `#57d184` | Texto verde sobre fondo suave |
| `accent-soft` | `#e2f4e9` | `#1c3226` | Fila seleccionada, cajas de información, tags buenos |
| `bad-bg` / `bad-text` | `#fbe7e4` / `#a23b2e` | `#3a221d` / `#f0a08f` | Alertas, errores, tags malos |
| `info-bg` / `info-text` | `#e2eef8` / `#2f6a95` | `#1c2b36` / `#8fc3eb` | Tags y cajas informativas neutras |
| `danger` | `#c0392b` | `#c0392b` | Botón Eliminar |
| `on-accent` | `#ffffff` | `#0f1a12` | Texto sobre verde |
| `shadow` | `rgba(20,30,20,.10)` | `rgba(0,0,0,.45)` | Sombra de tarjetas, modales y menús |

### 1.6 Tipografía

La fuente es **Titillium Web**, que pone el layout; la pantalla no declara otra.

| Elemento | Tamaño | Peso |
|---|---|---|
| Título de modal o panel | 16px | 700 |
| Etiqueta de campo | 13px | 600 |
| Input y texto de tabla | 14px | 400–500 |
| Texto de ayuda | 12px | 400 |
| Encabezado de tabla | 11px | 700, mayúsculas, `letter-spacing: .03em` |
| Tag | 11px | 700, mayúsculas, `letter-spacing: .03em` |

### 1.7 Espacio, radios y sombra

| Elemento | Radio | Otros |
|---|---|---|
| Tarjeta y modal | 14px | Sombra `0 10px 30px var(--shadow)`, borde 1px `border`, padding 18–22px |
| Input, botón, alerta, caja de info, menú | 10px | Input con borde `1.5px`, padding `10px 12px` |
| Tag, botón de ícono, botón de día | 999px (pastilla) | Botón de ícono de 32×32px |

- Sin líneas marcadas bajo el encabezado del modal; el pie lleva una línea sutil (`border-top: 1px solid muted`).
- Separación entre filas de tabla: `1px solid muted`. Nunca bordes gruesos ni negros.

### 1.8 Componentes

| Componente | Cómo es |
|---|---|
| **Filtro** | Etiqueta arriba (13px/600, mayúscula inicial, sin dos puntos) + `select`. Muestra descripciones, nunca ids. |
| **Tabla** | Dentro de una tarjeta; encabezados en mayúsculas grises sobre `muted`; filas con separador sutil. Cada dato en su columna; el dato clave (importe) con más peso. |
| **Estado vacío** | Centrado: título en negrita + texto de ayuda (ej. "Sin registros" / "Agrega el primero con Nuevo"). También para "Cargando…" y "Selecciona un grupo". |
| **Alerta** | Fondo `bad-bg`, texto `bad-text`, ícono `bi-exclamation-circle`, radio 10px. |
| **Tag** | Pastilla 11px en mayúsculas: `.bien` (verde suave), `.mal` (rojo suave), informativo (azul suave). |
| **Caja de info** | Fondo `accent-soft`, texto `accent-strong`; para el dato clave de un modal o para explicar cómo se relacionan dos cifras. Variante roja para el resumen de Eliminar. |
| **Dato de solo lectura** | Etiqueta pequeña en mayúsculas grises arriba y valor legible abajo. |
| **Botón primario** | Fondo `accent`, texto `on-accent`. Uno por zona de acción. |
| **Botón secundario** | Outline: fondo `surface`, borde `border`. |
| **Botón peligro** | Fondo `danger`, texto blanco. Solo para Eliminar. |
| **Botón de ícono** | Redondo 32×32, borde `border`; al pasar el mouse, borde y ícono verdes. Para acciones de fila. |
| **Menú ⋮ de fila** | Flotante con `position: fixed`, radio 10px, sombra; reubicado para que no salga de la pantalla; opción Eliminar en rojo. |
| **Selección compartida** | Radio por fila; la fila activa con fondo `accent-soft`. Las pestañas de detalle trabajan sobre esa fila. |
| **Pestañas** | Texto 14px/600 gris; la activa en verde con línea inferior de 3px. |
| **Segmentado** | Grupo de botones con una sola opción activa (fondo `accent-soft`). |
| **Selector de días** | Botones pastilla Dom–Sáb con varias opciones activas a la vez. No se intercambia con el segmentado. |
| **Campo de monto** | Input con borde `accent` y el `$` dentro del campo, no como placeholder. |
| **Búsqueda en catálogo** | `input` + `datalist` con opciones reales de la base e ícono de lupa a la derecha. |

### 1.9 Modal

```
┌────────────────────────────────────────────┐
│ (ícono)  Título del modal               ✕  │  encabezado sin línea inferior
│                                            │
│  Etiqueta                                  │
│  [ campo                               ]   │
│  ┌ caja de info / alerta ──────────────┐   │
│  └──────────────────────────────────────┘  │
├────────────────────────────────────────────┤  línea sutil
│                    [Cancelar] [✓ Guardar]  │  secundario + primario a la derecha
└────────────────────────────────────────────┘
```

- Ícono en círculo de 34×34px, fondo `accent-soft` y color `accent-strong`; en Eliminar, fondo `bad-bg` e ícono `danger`.
- Una sola X de cierre, en el encabezado.
- Se mueve al `body` con `appendTo('body')` para que el layout no lo recorte.

---

## Parte 2. Reglas

Obligatorias en toda pantalla nueva. Si una no se puede cumplir, se explica en la entrega por qué.

### Estructura

- **F1.** La pantalla es un solo archivo `<nombre>.php`, con el orden de la sección 1.2.
- **F2.** No lleva `<html>`, `<head>`, menú, ni otra copia de jQuery, Bootstrap o fuentes: los pone el layout.
- **F3.** Estilos en un `<style>` y JavaScript en un `<script>` dentro del mismo archivo; el JS dentro de una función autoejecutable con `'use strict'`.
- **F4.** Toda clase, id y variable CSS lleva el prefijo de la pantalla.
- **F5.** La dirección de la API está solo en `$apiUrl`; nunca escrita en otro lugar.
- **F6.** Si la pantalla reemplaza una existente que tiene botón Excel (`reporte2()`), se conserva igual.
- **F7.** La pantalla no repite el nombre de la sección ni agrega un párrafo que la describa: el layout ya muestra el título en la banda verde. El contenido empieza directo con los filtros. Los textos de ayuda solo van junto a un campo o en un estado vacío, cuando hacen falta.

### Diseño visual

- **F8.** El verde (`accent`) es el único color de controles activos: botones primarios, checkboxes, radios, pestañas, foco. Nada azul en controles.
- **F9.** Lo destructivo usa rojo (`danger`), nunca el verde de Guardar.
- **F10.** Todo color sale de los tokens y tiene su valor oscuro bajo `.dark`. No hay colores escritos sueltos en un componente.
- **F11.** Una acción primaria y una secundaria outline, alineadas a la derecha. Nunca botones de ancho completo centrados.
- **F12.** Las etiquetas de campo llevan mayúscula inicial y no llevan dos puntos, iguales en toda la pantalla.
- **F13.** Los datos que vienen de la base se muestran en MAYÚSCULAS (carrera, asignatura, grupo, persona). Etiquetas, botones y mensajes, en redacción normal.
- **F14.** Las acciones de fila son botones de ícono o un menú ⋮; nunca links de texto sueltos.
- **F15.** Cada dato va en su propia columna; nunca varios concatenados en una oración ("Folio: X - Importe: Y").
- **F16.** La tabla no repite en columnas lo que ya dice un filtro.
- **F17.** Los encabezados y tablas internas siguen la sección 1.7: sin bordes gruesos, radios grandes, sombra suave.

### Interacción

- **F18.** Los filtros van en cascada (nivel → periodo → carrera…) y cada uno tiene etiqueta visible. Un filtro dependiente se limpia y deshabilita mientras falta el anterior.
- **F19.** Editar usa el mismo modal que Nuevo: mismos campos, llega precargado y cambia el título ("Nuevo X" / "Editar X").
- **F20.** Eliminar siempre pide confirmación en un modal que dice qué se elimina y qué más se pierde. Nunca se borra con un clic.
- **F21.** Los errores se muestran dentro de la pantalla con el componente de alerta, junto a donde ocurrieron (en el modal si fue en el modal). Nunca `alert()`, `confirm()` ni texto rojo suelto.
- **F22.** Si el formulario está integrado en la página (no en modal), el éxito se indica con "✓ Guardado" junto al botón.
- **F23.** Si una acción aplica una regla no evidente (borrado en cascada, registro compartido entre pestañas), el control la comunica; no sugiere más libertad de la que la API permite.
- **F24.** Cuando hay pestañas de detalle, se selecciona un registro una vez (radio por fila) y todas las pestañas trabajan sobre él.
- **F25.** Todo estado vacío, de carga o de espera usa el componente de estado vacío con título y texto de ayuda.
- **F26.** El botón que dispara una petición se deshabilita hasta que la petición termina.

### Datos y API

- **F27.** Los catálogos que no cambian mientras se usa la pantalla se leen con cURL en PHP y pasan a JS con `json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)`.
- **F28.** Todo lo demás pasa por una sola función `api(metodo, ruta, datos)` que manda JSON y convierte los errores de apirest (`{message, error, status}`) en un mensaje legible.
- **F29.** Los ids van en la ruta, cada parte con `encodeURIComponent`, igual que los define la API.
- **F30.** Las descripciones que vienen de la API se limpian con `trim` (las de `nivel` y `turno` traen `\r`).
- **F31.** Un `404` de una lista se trata como lista vacía (algunos recursos viejos lo responden así).
- **F32.** Si falta un endpoint, se crea en la API; no se rodea desde el front.
- **F33.** El usuario que inició sesión se lee en PHP de `$_SESSION['id']`. Si decide algo sensible, la API lo verifica (regla B34 del backend).

### Estado y robustez

- **F34.** Todo texto de la API se escapa (`escapar()`) antes de insertarlo como HTML.
- **F35.** Cada valor que el usuario captura se guarda en el estado de JS en el evento `input`, no solo al guardar: la pantalla se repinta al cambiar de pestaña o filtro.
- **F36.** Una respuesta asíncrona se valida contra el registro que la pidió, no contra lo que se ve en pantalla; un contador de petición descarta respuestas viejas cuando el usuario cambia rápido de selección.
- **F37.** Repintar la tabla no repinta el detalle si la selección no cambió.
- **F38.** Si un catálogo llega vacío, la pantalla sigue funcionando y dice qué falta.

---

## Parte 3. Plantilla

Pantalla completa que cumple las reglas. Copia a `frontend/<nombre>/<nombre>.php`, cambia el prefijo `ejm` por el tuyo y ajusta las rutas de la API (`/ejemplos` es el recurso de ejemplo de la guía de backend).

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

// Catálogo fijo (F27); el filtro manda ?idNivel= a la API en cargar()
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
          <div class="row g-3">
            <div class="col-6">
              <label class="ejm-label" for="ejm-inicio">Fecha de inicio</label>
              <input class="form-control" id="ejm-inicio" type="date">
            </div>
            <div class="col-6">
              <label class="ejm-label" for="ejm-fin">Fecha de fin</label>
              <input class="form-control" id="ejm-fin" type="date">
            </div>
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
      var nivel = $('#ejm-nivel').val();
      api('GET', '/ejemplos' + (nivel ? '?idNivel=' + encodeURIComponent(nivel) : '')).done(function (r) {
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
      $('#ejm-inicio').val(fila ? String(fila.fechaInicio).slice(0, 10) : '');
      $('#ejm-fin').val(fila ? String(fila.fechaFin).slice(0, 10) : '');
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
      var datos = {
        descripcion: $.trim($('#ejm-descripcion').val()),
        fechaInicio: $('#ejm-inicio').val(),
        fechaFin: $('#ejm-fin').val()
      };
      // El front ayuda con lo obvio; la API valida todo (B15)
      if (!datos.descripcion) return $error.html(alerta('Escribe la descripción.'));
      if (!datos.fechaInicio || !datos.fechaFin) return $error.html(alerta('Captura las dos fechas.'));
      if (datos.fechaFin <= datos.fechaInicio) return $error.html(alerta('La fecha de fin debe ser posterior a la de inicio.'));

      var peticion = estado.editando
        ? api('PUT', '/ejemplos/' + encodeURIComponent(estado.editando.idEjemplo), datos)
        : api('POST', '/ejemplos/create', datos);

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

    $('#ejm-nivel').on('change', cargar);
    cargar();
  })();
  </script>
</body>
```
