# Sistema de diseño — Propuestas SIAWEB

Última actualización: 29 de octubre de 2026

Este documento reúne, en un solo lugar, el lenguaje visual que se fue estableciendo a lo largo de la auditoría de modales de SIAWEB: tokens de color, tipografía, espaciados y los componentes reutilizables que ya tienen implementación de referencia en el artefacto interactivo.

Guía visual completa (código real, comparativas antes/después, modo claro y oscuro): **[Modales Siaweb — artefacto](https://claude.ai/code/artifact/10cb50a5-62fb-4be3-879d-1894ab43f30e)** (página privada: pide acceso a quien la publicó; este documento no depende de ella)

Este documento describe el diseño ya construido; las reglas de negocio, inconsistencias encontradas y el checklist de revisión viven en el documento complementario [checklist-consistencia-modales.md](checklist-consistencia-modales.md).

## 1. Color

Todos los colores están definidos como variables CSS en `:root`, con un segundo juego de valores para modo oscuro (vía `prefers-color-scheme` y un `data-theme="dark"` explícito).

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `--bg` | `#f1f4f1` | `#14181a` | Fondo general de la página |
| `--surface` | `#ffffff` | `#1c211e` | Fondo de tarjetas, modales, inputs |
| `--surface-muted` | `#edf1ed` | `#252b27` | Fondos secundarios (filas de tabla, cajas de apoyo) |
| `--border` | `#dfe5df` | `#343c36` | Bordes de inputs, tarjetas, separadores |
| `--text` | `#1b221c` | `#e8ece8` | Texto principal |
| `--text-muted` | `#5c665d` | `#9aa79c` | Texto secundario, etiquetas |
| `--text-faint` | `#8d968e` | `#6c766d` | Texto terciario, placeholders, iconos decorativos |
| `--accent` | `#1c7a3d` | `#3fbf70` | Verde de marca — controles activos, acciones primarias |
| `--accent-strong` | `#146130` | `#57d184` | Variante más saturada del acento (texto sobre fondo suave) |
| `--accent-soft-bg` | `#e2f4e9` | `#1c3226` | Fondo suave verde (cajas de info, fila activa, badges) |
| `--accent-soft-text` | `#1f7a41` | `#7fe3a5` | Texto sobre `--accent-soft-bg` |
| `--bad-bg` / `--bad-text` | `#fbe7e4` / `#a23b2e` | `#3a221d` / `#f0a08f` | Alertas y estados "malo" (no necesariamente destructivos) |
| `--info-bg` / `--info-text` | `#e2eef8` / `#2f6a95` | `#1c2b36` / `#8fc3eb` | Tags y cajas informativas neutras |
| `--danger` | `#c0392b` | (igual) | Acciones destructivas (botón Eliminar) |
| `--on-accent` / `--on-danger` | `#ffffff` | `#0f1a12` / `#ffffff` | Texto sobre fondos de acento o peligro |
| `--muted-btn-bg` | `#64748b` | `#525b68` | Botones secundarios neutros (`.btn-muted`) |
| `--frame-bg` | `#146130` | `#12331f` | Fondo del "marco de color" legacy (sistema a evitar, ver checklist) |
| `--shadow-1` / `--shadow-2` | `rgba(20,30,20,.10)` / `.06` | `rgba(0,0,0,.45)` / `.3` | Sombra de modales y menús flotantes |

**Regla de acento:** el verde de marca (`--accent`) es el único color permitido en controles interactivos activos (checkboxes, radios, pestañas, botones primarios). Azul u otros colores sueltos en un control puntual son, por definición, una inconsistencia a corregir (ver checklist).

**Regla de riesgo:** cualquier acción destructiva (Eliminar) usa `--danger`/`.btn-danger`, nunca el verde de `--accent`, para que el nivel de riesgo se distinga a simple vista de un "Guardar" o "Confirmar".

## 2. Tipografía

Tres familias conviven, cada una con un rol fijo:

| Familia | Variable | Uso |
|---|---|---|
| Sora | `--font-display` | Encabezados de sección (`h1`) |
| Public Sans | `--font-body` | Tipografía base de toda la guía: texto de modales, `.notes`, tablas, formularios |
| Titillium Web | `--font-propuesta` | **Solo** en el contenedor raíz de cada pantalla de "Propuesta" nueva (regla vigente desde el 22 de octubre de 2026) |

**Regla de tipografía de propuestas:** toda pantalla de Propuesta nueva debe envolver su contenedor raíz (el mismo nivel que lleva `id="...-wrap"`, o la clase `.modal` cuando se muestra a tamaño completo) con la clase utilitaria:

```css
.propuesta-type{
  font-family:var(--font-propuesta);
  font-size:1.12rem;
}
```

Esto **no** se aplica a `.notes`/`.col-label` (el texto explicativo de la guía siempre queda en Public Sans/Sora), ni a pantallas de "Estado actual" (que son réplica fiel del sistema vigente). Los elementos con `font-size` propio (títulos de modal, tags, textos de ayuda) heredan la familia pero conservan su tamaño puntual.

Ya aplicada en: Oferta de asignaturas, secciones 62–64 (los 7 contenedores raíz de esas pantallas). Pendiente en las propuestas 1–60; se actualizan solo bajo demanda.

**Tamaños de referencia** (Public Sans, escala actual del sistema):

| Elemento | Tamaño | Peso |
|---|---|---|
| `h1` (título de sección) | `23px` | 700 |
| Título de modal | `16px` | 700 |
| Etiqueta de campo | `13px` | 600 |
| Valor de input / texto de tabla | `14px` | 400–500 |
| Texto de ayuda (`.help`) | `12px` | 400 |
| Tag / badge | `11px` | 700, mayúsculas, `letter-spacing:.03em` |

## 3. Espaciado, radios y sombra

- **Radio de esquina estándar:** `--radius:14px` para modales y tarjetas; `10px` para inputs, botones, cajas de info y menús flotantes; `999px` (pastilla) para badges, tags y botones de día/estado.
- **Sombra estándar** (modales y menús contextuales): `0 10px 30px var(--shadow-1), 0 2px 6px var(--shadow-2)` — sombra suave y profunda, nunca bordes duros entre secciones.
- **Separadores:** el modal de referencia evita líneas marcadas bajo el header; el footer sí lleva una línea sutil (`border-top:1px solid var(--surface-muted)`), más discreta que el borde completo del sistema legacy.

## 4. Datos de ejemplo

**Regla vigente desde el 22 de octubre de 2026:** todo dato de ejemplo que representa información real de la base de datos (carrera, asignatura, plan, grupo, clave, nombre de persona) se escribe en MAYÚSCULAS, igual que ya ocurre en el sistema actual (`BACHILLERATO`, `MATUTINO`, `MERCADOTECNIA INTERNACIONAL`). No aplica a etiquetas de campo, texto de ayuda, botones, alertas ni a `.notes`/`.col-label`.

Ya aplicada en Oferta de asignaturas (62–64); pendiente en el resto, bajo demanda.

## 5. Componentes

### 5.1 Modal (`.modal-overlay` + `.modal`)

Patrón de referencia tomado de "Condonar cargo". Estructura:

```
.modal-overlay            → fixed, backdrop semitransparente, oculto por default; .open lo muestra
  .modal                  → superficie (--surface), radius 14px, sombra estándar, borde 1px
    .modal-header          → flex, space-between, padding 18px 22px
      .title-group          → .icon-badge + .modal-title
      .close-x              → única X de cierre (nunca duplicada como link en el footer)
    .modal-body             → padding 4px 22px 22px; contiene .field, .info-box, .readonly-row, .alert
    .modal-footer           → flex, alineado a la derecha, borde superior sutil
      .btn-outline            → acción secundaria ("Cancelar")
      .btn-primary / .btn-danger → acción principal, según si la acción es normal o destructiva
```

- `.icon-badge`: círculo de 34×34px, fondo `--accent-soft-bg`, texto `--accent-strong`; variante `.danger` para eliminar (fondo `--bad-bg`, texto `--danger`).
- "Editar" reutiliza siempre el mismo `.modal` que "Nuevo" (mismos campos, mismo componente); solo cambia el título y que llega precargado.
- Eliminar usa el mismo componente de modal con `.icon-badge.danger` + `.info-box.danger-soft.stacked` (resumen de qué se pierde) + footer con `.btn-danger` "🗑 Eliminar" — nunca borra con un clic directo en la tabla.

### 5.2 Campos de formulario (`.field`)

```css
.field select, .field input, .field textarea{
  border:1.5px solid var(--border);
  border-radius:10px;
  padding:10px 12px;
}
```

- Etiqueta (`.field label`) siempre con mayúscula inicial, sin dos puntos, `13px`/600.
- Campo de monto (`.amount-input`): mismo input pero con borde `--accent` y el símbolo "$" integrado dentro del contenedor, no como placeholder.
- `.search-input` + `<datalist>`: patrón de catálogo con búsqueda de texto libre (input) que sugiere opciones reales de la base (ej. buscar profesor/secretario/presidente por nombre), con un ícono de lupa no interactivo superpuesto a la derecha.

### 5.3 Datos de solo lectura

- `.info-box`: caja con fondo `--accent-soft-bg`, texto `--accent-strong`, usada para el dato clave de un modal (ej. "Saldo pendiente después de este pago"); variante `.stacked` para mostrar varias líneas en vez de una fila horizontal.
- `.readonly-row`: fila con etiqueta pequeña en mayúsculas sobre fondo `--surface-muted` (`.rlabel`) + valor legible (`.rvalue`) — reemplaza el patrón legacy de "pills" grises en línea.

### 5.4 Botones

| Clase | Uso |
|---|---|
| `.btn-outline` | Acción secundaria ("Cancelar", "Cerrar" en modales de consulta) |
| `.btn-primary` | Acción principal normal (verde) |
| `.btn-danger` | Acción destructiva (rojo) — nunca comparte color con `.btn-primary` |
| `.btn-muted` | Acción secundaria neutra sin ser de cancelar (fondo gris `--muted-btn-bg`) |

Jerarquía siempre: una acción primaria + una secundaria outline, alineadas a la derecha del footer — nunca botones de ancho completo y centrados sin distinción.

### 5.5 Tags y estados

- `.tag`: pastilla `11px`/700, mayúsculas, `letter-spacing:.03em`; variantes `.good` (verde), `.bad` (rojo), `.new`/`.descuento` (azul informativo).
- `.tag.pill-status`: variante con punto de estado (`.dot`) + texto, para indicar un estado activo/vigente en línea (ej. ciclo escolar).
- `.alert`: fondo `--bad-bg`, texto `--bad-text`, ícono + texto, `10px` de radio — reemplaza cualquier mensaje de error en texto suelto sin contenedor.
- `.table-empty`: ícono + título + texto de apoyo, centrado, para estados vacíos o de espera (reemplaza una sola línea de texto gris sin señal de actividad).

### 5.6 Selección y navegación

- `.segmented`: grupo de botones donde solo una opción puede estar activa a la vez (fondo `--accent-soft-bg` en la opción activa).
- `.day-picker` / `.day-btn`: selector de **varios** días de la semana a la vez (Dom–Sáb) para patrones de horario recurrente — distinto de `.segmented`, no intercambiables.
- `.logo-swatch`: galería de opciones seleccionables (una activa a la vez, borde + fondo `--accent-soft-bg` en la activa) para elegir, por ejemplo, el logotipo institucional vigente de un grupo.
- `.row-menu-wrap` / `.row-menu-trigger` / `.row-menu`: menú contextual tipo "kebab" por fila de tabla (Editar / Cambiar logotipo / Eliminar), con la misma sombra y radio que un modal pequeño.
- `.ofa-radio` + `tr.row-active`: patrón de **selección compartida** introducido en Oferta de asignaturas (sección 64) — un radio por fila, presente de forma idéntica en varias vistas/pestañas relacionadas, para que un solo registro seleccionado sea el que se usa en todas ellas sin tener que volver a elegirlo en cada una; la fila seleccionada se resalta con fondo `--accent-soft-bg`.

## 6. Reglas de interacción (comportamiento, no solo visual)

1. **Eliminar siempre pide confirmación** en un modal/paso aparte — nunca un borrado de un solo clic.
2. **"Editar" reutiliza el modal de "Nuevo"** — mismo componente, precargado con los datos del registro.
3. **Selección con reglas de negocio visibles**: si el sistema va a aplicar una regla no evidente (ej. borrado en cascada, o un registro compartido entre varias vistas), el control debe comunicarla — no un checkbox/acción que sugiera más libertad de la que el backend realmente permite.
4. **Confirmación de guardado sin modal que cerrar** (patrón nuevo de la sección 64): cuando un formulario vive integrado en la página en vez de en un popup, el "éxito" se comunica con un texto corto junto al botón (ej. "✓ Guardado"), no con el cierre de una ventana.

## 7. Qué falta por cubrir

- Las propuestas 1–60 todavía no llevan `.propuesta-type` (Titillium Web 1.12rem) ni datos de ejemplo en mayúsculas; se actualizan solo si se pide explícitamente.
- El patrón de selección compartida (`.ofa-radio`/`tr.row-active`) hoy es específico de Oferta de asignaturas; si se confirma su uso en otro catálogo con pestañas relacionadas, debería promoverse a la sección 6 como regla general.
- El detalle de cada inconsistencia encontrada (legacy, marco de color, etc.) y el checklist de revisión modal por modal viven en [checklist-consistencia-modales.md](checklist-consistencia-modales.md), no en este documento.
