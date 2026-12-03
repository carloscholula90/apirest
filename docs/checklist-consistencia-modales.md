# Checklist de consistencia de modales — SIAWEB

Última actualización: 22 de octubre de 2026

## Propósito

Al revisar el Estado de Cuenta se detectó que los modales de SIAWEB no comparten un mismo lenguaje visual: conviven varios sistemas distintos en la misma pantalla. Este documento fija cuál es el patrón de referencia, documenta los patrones inconsistentes encontrados hasta ahora, y da un checklist reutilizable para estandarizar cualquier modal nuevo que se revise.

Guía visual completa (comparativas antes/después, código de cada modal, modo claro y oscuro, y varias propuestas con interacción real): **[Modales Siaweb — artefacto](https://claude.ai/code/artifact/10cb50a5-62fb-4be3-879d-1894ab43f30e)** (página privada: pide acceso a quien la publicó; este documento no depende de ella)

## Modal de referencia

**"Condonar cargo"** (Estado de Cuenta > Condonar) es el modal mejor resuelto del sistema y se toma como estándar a seguir:

- Header blanco con ícono circular (badge) + título en negrita, y una sola X de cierre.
- Datos de solo lectura importantes en una caja con fondo verde claro (no etiquetas grises tipo pill).
- Campo de monto con borde verde, símbolo "$" integrado y texto de ayuda debajo.
- Footer con dos botones alineados a la derecha: uno secundario outline ("Cancelar") y uno primario verde con ícono (acción principal).
- Radio de esquina grande, sombra suave y profunda, sin líneas divisorias marcadas.

## Reglas de interacción establecidas (default para toda pantalla nueva)

Estas reglas se confirmaron primero en Becas (sección 33) y se re-aplicaron textualmente en Planes de estudio (sección 42); a partir de aquí son el comportamiento esperado de cualquier catálogo o pantalla interactiva de esta guía, no una decisión puntual de esas dos pantallas:

1. **Eliminar siempre pide confirmación, nunca borra con un solo clic.** Se reutiliza el mismo modal ya establecido en "Eliminar rediseñado" (sección 48): ícono circular rojo (`.icon-badge.danger`), texto explícito de qué registro se va a eliminar, una caja de resumen (`.info-box.danger-soft.stacked`) indicando qué más se pierde si el registro tiene datos relacionados, y footer Cancelar + `.btn-danger` "🗑 Eliminar".
2. **"Editar" reutiliza el mismo modal que "Nuevo", nunca uno aparte.** Mismos campos y mismo componente (`.modal-overlay` con `.modal` dentro); solo cambia que llega precargado con los datos del registro, el título pasa de "Nuevo X" a "Editar X", y "Guardar" actualiza el registro existente en vez de crear uno nuevo.
3. Ambos patrones viven dentro de `.modal-overlay` (fixed, backdrop semitransparente, oculto por default, clase `.open` lo muestra) — el mismo mecanismo de ventana emergente ya usado para todo lo demás, en vez de modales siempre visibles de forma estática.

## Regla de tipografía establecida (default para toda "Propuesta" nueva, desde el 22 de octubre de 2026)

A partir de esta fecha, **toda pantalla de Propuesta nueva** que se agregue a esta guía debe usar:

- **Tipografía:** Titillium Web
- **Tamaño base:** `font-size: 1.12rem`

Implementación en el artefacto:

- Fuente importada desde Google Fonts (`Titillium+Web:wght@400;600;700`), junto con Sora y Public Sans ya existentes.
- Variable `--font-propuesta:'Titillium Web', -apple-system, BlinkMacSystemFont, sans-serif;` agregada a `:root`.
- Clase utilitaria `.propuesta-type{ font-family:var(--font-propuesta); font-size:1.12rem; }`, aplicada al contenedor raíz de cada pantalla de propuesta (el mismo nivel que lleva `id="...-wrap"`, o la clase `.modal` cuando se muestra a tamaño completo) — **nunca** al texto explicativo de `.notes`/`.col-label`, que sigue usando la tipografía del resto de la guía (Public Sans/Sora). Los elementos con su propio `font-size` explícito dentro de la pantalla (títulos de modal, tags, textos de ayuda) heredan la nueva tipografía pero conservan su tamaño puntual.
- **Ya aplicada retroactivamente a Oferta de asignaturas** (secciones 62, 63 y 64 — los 7 contenedores raíz: los 2 modales standalone de 62/63, el `#ofa64-wrap` y los 4 modales emergentes originales de 64, de los cuales 2 — Acta y Horario — se eliminaron después al pasar a panel integrado; ver patrón de selección compartida más abajo). La sección 61 (Estado actual) queda fuera a propósito: es una réplica fiel del sistema actual y no debe llevar la tipografía nueva. El resto de las propuestas (secciones 1 a 60) sigue sin tocarse; se actualizan solo si se pide explícitamente.

## Regla de datos de ejemplo establecida (default desde el 22 de octubre de 2026)

A partir de esta fecha, **todo dato de ejemplo que representa información real de la base de datos va en MAYÚSCULAS** — igual que ya se observa en el sistema actual (ej. "BACHILLERATO", "MATUTINO", "MERCADOTECNIA INTERNACIONAL" en las pantallas de Estado actual). Aplica a nombres de carrera, asignatura, plan, grupo, clave, y nombre de persona (profesor, secretario, presidente, supervisor escolar, alumno, empleado, etc.) capturados como dato de muestra en cualquier pantalla — tanto Estado actual como Propuesta.

**No aplica** a lo que no es dato de base de datos: etiquetas de campo, texto de ayuda, nombres de botones, mensajes de alerta, ni al texto explicativo de `.notes`/`.col-label` — eso sigue en formato oración normal, como hasta ahora.

**Ya aplicada retroactivamente a Oferta de asignaturas** (secciones 62, 63 y 64): nombre de asignatura, carrera, periodo, nivel y nombres de las 5 personas del catálogo de empleados, todos en mayúsculas en el `info-strip`, los selects del filtro, el catálogo de búsqueda (`datalist`) y los datos de ejemplo (`ofaData`) del script. La sección 61 (Estado actual) ya cumplía desde que se construyó. El resto de las propuestas (secciones 1 a 60) sigue sin tocarse; se actualizan solo si se pide explícitamente.

## Patrón nuevo: selección de grupo compartida entre pestañas (Oferta de asignaturas, sección 64)

A petición explícita ("el grupo que se elige desde General debe ser el que se altera en Acta y Horario"), la vista integrada de la sección 64 dejó de abrir un modal por fila para capturar Acta u Horario: ahora el grupo se selecciona una sola vez y esa misma selección se usa en las tres pestañas.

- Columna de selección (radio, clase `.ofa-radio`) al inicio de cada fila, presente de forma idéntica en General, Acta y Horario; la fila con el grupo activo se resalta con `tr.row-active`.
- El grupo activo se puede elegir desde cualquiera de las tres pestañas, no solo desde "General" — la selección se sincroniza en ambos sentidos al cambiar de pestaña.
- Las pestañas "Acta" y "Horario" ya no tienen columna de Acciones ni abren una ventana emergente por fila: muestran, en un panel fijo debajo de la tabla (`#ofa64-detail`), el mismo formulario de captura que antes vivía en el modal, pero ya referido al grupo actualmente seleccionado. Si todavía no se ha seleccionado ningún grupo, el panel muestra un estado vacío invitando a seleccionarlo.
- Como ya no hay modal que cerrar como señal de éxito, al guardar Acta u Horario aparece un texto "✓ Guardado" junto al botón de Guardar correspondiente.
- Si se elimina el grupo que estaba seleccionado, la selección se limpia (el panel vuelve al estado vacío) en vez de quedar apuntando a un registro que ya no existe.
- La columna "Acciones" (Editar / Cambiar logotipo / Eliminar) sigue existiendo únicamente en la pestaña "General"; ya no aplica a Acta/Horario porque esas dos dependen de la selección compartida, no de una acción por fila.
- Este patrón aplica únicamente a la vista integrada de la sección 64. Las secciones 62 y 63 (demostraciones de página completa de Acta y Horario, cada una mostrando un solo grupo fijo) no se modificaron: siguen siendo vistas independientes y no forman parte de este flujo de selección.
- Por ahora esto es específico de Oferta de asignaturas, no una regla declarada como default para toda la guía; si se confirma que debe aplicarse a otros catálogos con pestañas relacionadas, se promueve a la sección de reglas de interacción establecidas.

## Sistemas inconsistentes encontrados

### 1. Sistema "legacy" (etiquetas pill)
Visto en: **Monto inicial**, **Nota**, **Borrar**.

- Etiquetas de solo lectura en gris tipo "pill" en línea (NOMBRE, CARRERA, MONTO ACTUAL...).
- Header sin ícono, solo texto en peso normal.
- Botón(es) de acción verdes de ancho completo y centrados, sin "Cancelar".
- "Cerrar" duplicado como link en el footer, además de la X del header.
- En Nota además: tabla de conceptos con borde inferior negro grueso, y el campo Importe con fondo azul sin motivo aparente.
- En Borrar además: el botón de una acción destructiva (borrar un cargo financiero) usa el mismo verde que cualquier "Guardar" o "Confirmar" — sin distinción visual de riesgo.

### 2. Sistema de "marco de color"
Visto en: **Nuevo beca por persona**.

- Header sin ícono: en su lugar, un bloque de color sólido verde oscuro con esquinas propias que enmarca toda la tarjeta blanca (un cuarto lenguaje de "cierre" distinto a los otros dos).
- Etiquetas de campo inconsistentes *dentro del mismo modal*: algunas llevan dos puntos ("Matricula:", "Nivel:", "Periodo:") y otras no ("ID", "Beca", "Importe Dscto Colegiaturas").
- Checkbox con acento azul — el único control de toda la app que no usa el verde de marca.
- Un solo botón "Guardar" de ancho completo, sin "Cancelar" ni ícono.

### 3. Pagar
- Los íconos de método de pago (tarjeta / efectivo) no tienen etiqueta ni estado activo claro a simple vista — confirmado por pruebas reales que sí es un selector funcional (con borde azul como estado activo, fuera de la paleta de marca), pero no se comunica visualmente que lo es.
- Al seleccionar "Efectivo" y no haber conceptos configurados para ese tipo de pago, el error se muestra como texto rojo suelto ("No existen conceptos configurados para este tipo de pago"), sin ícono ni contenedor — mismo problema de "mensajes de error sueltos" que en otras pantallas.
- La tabla de conceptos repetía la columna "Método" aunque el método ya se selecciona arriba — dato redundante.

### 4. Borrar (regla de negocio no comunicada)
Más allá del botón verde ya descrito arriba: el borrado de cargos es en realidad una **selección en cascada** (borrar un cargo implica borrar también todos los posteriores en la lista), pero el checkbox independiente por fila sugiere una combinación libre que el sistema no permite. Un cajero puede pensar que seleccionó un subconjunto puntual y terminar borrando algo distinto de lo que creía.

### 5. Imprimir recibo
- Folio, importe y fecha viajan concatenados en una sola línea de texto ("Folio: 19879 - Importe: $2,000.00 - Fecha: ..."), en vez de presentarse en columnas. El importe — el dato que más importa al revisar un recibo — no tiene ningún énfasis visual.
- "Ver PDF" es un link de texto plano sin ícono, sin ninguna señal de que es la acción principal de cada fila.
- Franjas de fondo alternas (estilo hoja de cálculo) en vez del patrón de tarjeta con lista que usa el resto de la app.

### 6. Validar QR (estado vacío/de espera sin comunicar)
- El modal solo existe para leer un QR y decir si es válido, pero el estado de espera es una sola línea de texto gris estático — indistinguible de un mensaje de error o de un modal congelado. No hay ícono, ni señal de actividad, ni comunicación del resultado (válido/inválido) una vez ocurre el escaneo.

### 7. Oferta de asignaturas
- Cuatro selectores de filtro sin etiqueta, mostrando identificadores crudos ("5", "112", "1") en vez de texto descriptivo — un paso más allá de otros filtros sin etiqueta ya documentados, que al menos mostraban el nombre capturado.
- Columna CARRERA siempre en "-" (dato roto/sin resolver) e INSCRITOS siempre en "0" — mismo patrón de valor fijo/sospechoso ya documentado en Kardex.
- Pestaña "Acta" es un link azul suelto sin componente ni contenido real; no existe ninguna captura de "Horario" ni de quién firma cada acta (profesor, secretario, presidente, supervisor escolar) — esa información solo vivía en la tabla `grupoHorarios`, sin pantalla propia.

## Checklist de consistencia (aplicar a cualquier modal nuevo)

| Elemento | Patrón de referencia (Condonar cargo) | Patrón inconsistente a corregir |
|---|---|---|
| Encabezado | Ícono circular + título en negrita, sobre fondo blanco | Solo texto sin ícono, o bloque de color sólido que enmarca toda la tarjeta |
| Datos de solo lectura | Etiqueta gris pequeña arriba, valor legible abajo (o caja resaltada para el dato clave) | Etiquetas grises tipo "pill" en línea (NOMBRE, CARRERA, MONTO ACTUAL...) |
| Etiquetas de campo | Mayúscula inicial, sin dos puntos, mismo peso tipográfico | Formato mixto dentro del mismo modal ("ID" vs "Matricula:") |
| Datos de ejemplo (contenido de BD) | TODO EN MAYÚSCULAS (regla desde el 22-oct-2026): nombre de carrera, asignatura, plan, grupo, clave, persona | Mezcla de mayúsculas/minúsculas en un mismo dato de muestra ("Mercadotecnia Internacional") |
| Campo de monto | Borde verde, prefijo "$" integrado, texto de ayuda | Input genérico, a veces con fondo de color sin motivo (azul, gris) |
| Color de acento | Verde de marca en todos los controles interactivos | Azul u otros colores sueltos en checkboxes o inputs puntuales |
| Tipografía de pantalla (propuestas) | Titillium Web, `font-size: 1.12rem` (regla desde el 22-oct-2026) | Tipografía heredada del resto de la guía (Public Sans) en una propuesta nueva |
| Íconos y controles decorativos | Íconos pequeños, con etiqueta y función clara (ej. selector con estado activo) | Íconos grandes sin etiqueta, de función ambigua, o widgets ilustrados que no siguen la identidad visual (ej. tarjeta bancaria) |
| Cifras relacionadas | Una caja de info explica cómo se relacionan dos montos (ej. "Saldo pendiente después de este pago") | Dos cifras en pantalla sin relación explicada entre ellas |
| Mensajes de error / alerta | Componente de alerta con ícono, fondo y texto (mismo estilo en toda la app) | Texto de color suelto, sin ícono ni contenedor |
| Acciones destructivas | Botón rojo, distinto del verde de confirmar; **siempre pide confirmación en un segundo modal antes de borrar** (nunca un solo clic); resumen de lo seleccionado antes de confirmar | Mismo botón verde que cualquier acción de "Guardar" o "Confirmar" — sin distinción visual de riesgo, o borrado inmediato sin confirmación |
| "Editar" vs "Nuevo" | Mismo modal/componente para ambos, precargado con los datos del registro al editar, título y acción de guardar ajustados | Pantallas o modales distintos para crear y editar el mismo tipo de registro |
| Selección con reglas de negocio | El control refleja lo que el sistema realmente va a hacer (ej. selección en cascada si borrar uno implica borrar los posteriores; selección de grupo compartida entre pestañas relacionadas) | Checkbox independiente por fila que sugiere una combinación libre, aunque el backend no la permita; o cada pestaña exige volver a elegir el mismo registro |
| Datos en lista | Cada dato en su propia columna; el dato clave (importe) con su propio peso tipográfico | Varios datos concatenados en una sola oración de texto ("Folio: X - Importe: Y - Fecha: Z") |
| Acciones secundarias en fila | Botón de ícono redondo (mismo componente en toda la app) | Link de texto plano sin ícono ni tratamiento de botón |
| Estados vacíos / de espera | Ícono (con señal de actividad si aplica) + mensaje principal + texto de apoyo, y comunicación clara del resultado cuando depende de un evento externo (ej. lector físico, o selección pendiente en otra pestaña) | Una sola línea de texto gris, sin ícono ni indicación de si el sistema sigue esperando algo o se quedó congelado |
| Jerarquía de botones | Una acción primaria verde + una secundaria outline, alineadas a la derecha | Uno o más botones verdes (o grises) de ancho completo y centrados, sin distinción primaria/secundaria |
| Cierre del modal | Una sola X en el header | X en el header + link "Cerrar" duplicado en el footer |
| Tablas internas | Filas con separador sutil, header en mayúsculas gris | Bordes gruesos negros, sin alinear con el resto del sistema |
| Separadores y esquinas | Sin línea bajo el header; radio grande; sombra suave y profunda | Líneas marcadas bajo header y sobre footer; radio menor; look plano |

## Componentes nuevos introducidos

- **`.day-picker` / `.day-btn`** (sección 63): selector de varios días de la semana a la vez (Dom–Sáb), para capturar un patrón de horario recurrente. Distinto de `.segmented`, que solo permite una opción activa a la vez — se usan en contextos distintos, no son intercambiables.
- **`.logo-swatch`** (sección 64): galería de opciones seleccionables (una activa a la vez) para elegir qué logotipo institucional está vigente para un registro en particular.
- **`.propuesta-type`** (infraestructura agregada el 22 de octubre de 2026, ver regla de tipografía arriba): ya aplicada a los 7 contenedores raíz de Oferta de asignaturas (secciones 62-64); pendiente en el resto de las propuestas salvo que se pida actualizarlas.
- **`.ofa-radio` / `tr.row-active`** (sección 64, panel de selección compartida): radio de selección por fila presente en las tres pestañas de un mismo catálogo y resaltado de la fila activa, para que un solo registro seleccionado se use en varias vistas relacionadas sin tener que volver a elegirlo en cada una. Ver "Patrón nuevo: selección de grupo compartida entre pestañas" arriba.

## Modales ya revisados

| Modal | Sistema detectado | Propuesta de rediseño |
|---|---|---|
| Condonar cargo | Referencia (sin cambios) | — |
| Monto inicial | Legacy (pill) | Sí — ver artefacto |
| Nota | Legacy (pill) | Sí — ver artefacto |
| Nuevo beca por persona | Marco de color | Sí — ver artefacto |
| Pagar | Íconos ambiguos + alerta sin componente + columna redundante | Sí — ver artefacto (incluye estado Efectivo) |
| Borrar | Legacy (pill) + acción destructiva sin distinción + selección no comunica regla de cascada | Sí — ver artefacto (selección en cascada interactiva) |
| Imprimir recibo | Datos concatenados en texto + link plano + franjas tipo hoja de cálculo | Sí — ver artefacto |
| Validar QR | Estado de espera sin ícono ni señal de actividad | Sí — ver artefacto (incluye estados válido/inválido interactivos) |
| Becas (catálogo) | Sin interacción real (modales estáticos lado a lado) | Sí — ver artefacto (sección 33: "+ Nuevo"/"Editar" abren el mismo modal emergente, "Eliminar" pide confirmación) |
| Planes de estudio (catálogo) | Sin interacción real (modales estáticos lado a lado) | Sí — ver artefacto (sección 42: "+ Nuevo plan"/"Editar" abren el mismo modal emergente de la sección 38, "Eliminar" pide confirmación) |
| Oferta de asignaturas | Filtros con IDs crudos sin etiqueta + columnas con valores fijos/rotos + pestaña "Acta" sin contenido + sin captura de Horario ni de firmantes del acta | Sí — ver artefacto (secciones 61–64: tres pestañas General/Acta/Horario con selección de grupo compartida entre las tres — el grupo elegido en cualquier pestaña es el que se captura en Acta y Horario, sin modal emergente por fila —, captura de acta vía buscador de catálogo de empleados, horario como patrón semanal recurrente con sesiones generadas de solo lectura, y nuevo acceso "Cambiar logotipo" por grupo; 62-64 ya usan Titillium Web 1.12rem y datos de ejemplo en mayúsculas) |

## Siguiente paso

Este checklist se irá ampliando conforme se revisen más pantallas de SIAWEB. Antes de mandar a desarrollo cualquier modal nuevo o rediseñado, contrastarlo contra la tabla de arriba — en particular, cualquier "Eliminar" y cualquier par "Nuevo"/"Editar" debe seguir las reglas de interacción ya fijadas arriba, cualquier "Propuesta" nueva debe llevar Titillium Web a `1.12rem` como tipografía base (clase `.propuesta-type` ya disponible en el artefacto), y todo dato de ejemplo que represente contenido real de la base de datos debe capturarse en MAYÚSCULAS. Las propuestas 1-60 siguen pendientes de actualizarse a estas dos reglas; se harán bajo demanda. El patrón de selección compartida entre pestañas (sección 64) es, por ahora, específico de Oferta de asignaturas; se documenta aquí como referencia para el día que otro catálogo con pestañas relacionadas lo necesite.
