# Documentación de SIAWEB para desarrollo

Guías para crear aplicaciones nuevas de SIAWEB con el mismo diseño de backend y frontend que ya se usa.

## Qué leer y en qué orden

| # | Documento | Para qué |
|---|---|---|
| 1 | [guia-backend.md](guia-backend.md) | **Reglas y diseño del backend:** arquitectura, forma de rutas y respuestas, flujo del controlador, reglas B1–B35 y plantillas de modelo, rutas y controlador. |
| 2 | [guia-frontend.md](guia-frontend.md) | **Reglas y diseño del frontend:** arquitectura de la pantalla, colores, tipografía, espacios, componentes, modal, reglas F1–F37 y plantilla completa. |
| 3 | [sistema-de-diseno-siaweb.md](sistema-de-diseno-siaweb.md) | Documento original del sistema de diseño (la guía de frontend ya trae lo esencial). |
| 4 | [checklist-consistencia-modales.md](checklist-consistencia-modales.md) | Inconsistencias encontradas en pantallas actuales y checklist para revisar cada modal. |
| 5 | [esquema-verificado.md](esquema-verificado.md) | Columnas reales de las tablas ya comprobadas en `siaweb_pruebas`. |
| 6 | [operacion.md](operacion.md) | Instalación, pruebas, ambiente local, subida al servidor y entrega. |

Otros documentos del repositorio:

- `entorno-local/LEEME.md`: ambiente local para probar pantallas y API sin tocar el servidor.
- Ejemplos completos y probados: `frontend/oferta-asignaturas/oferta-asignaturas.php` (pantalla) y `tests/Feature/OfertaAsignaturasApiTest.php` (prueba de API).

## Reglas que no se negocian

1. **Nunca se toca `siaweb_produccion`.** Todo el desarrollo es contra `siaweb_pruebas`, y esa base la comparten otras personas.
2. **Contra los servidores reales** (`api.pruebas.siaweb.com.mx`, `siaweb.com.mx`) solo se hacen peticiones GET al probar. Las escrituras se prueban en SQLite o dentro de una transacción con `ROLLBACK`.
3. **Las migraciones en `siaweb_pruebas`** se corren solo con autorización.
4. **Ninguna credencial va en documentos, mensajes ni código nuevo.** Las credenciales y secretos se piden a quien administra el servidor y van en variables de entorno.
5. **La copia local de datos (`entorno-local/datos/`) tiene datos personales:** no se comparte ni se sube.

## Glosario

| Término | Significado |
|---|---|
| apirest | Este repositorio: la API REST en Laravel que consumen las pantallas. |
| Sección / pantalla | Un archivo PHP en `siaweb.com.mx/secciones/<nombre>` que el layout del sitio incluye. |
| Layout | La parte del sitio SIAWEB que pone menú, sesión, jQuery, Bootstrap y Hope UI. No está en este repositorio. |
| Nivel (`idNivel`) | Nivel educativo (por ejemplo, licenciatura o maestría). Casi todo se filtra por nivel. |
| Periodo (`idPeriodo`) | Ciclo escolar dentro de un nivel. La llave es `idNivel` + `idPeriodo`. |
| Turno (`idTurno`) | Matutino, vespertino, etc. `dtlTurno` guarda su horario por día; `0` significa TODOS. |
| Grupo (`grupoSec`) | Una asignatura impartida en un grupo y periodo. `horarios` guarda una fila por sesión de clase. |
| `uid` | Id de una persona (`persona.uid`). Un empleado se identifica con `uid` + `secuencia`. |
| Día de la semana | Número de 1 (domingo) a 7 (sábado). |
| Duración de sesión | Minutos de una clase según nivel y turno (`duracionSesion`). Nunca se escribe fija en el código. |
| Prefijo de pantalla | Abreviatura (por ejemplo `ofa`) que llevan las clases, ids y variables CSS de una pantalla para no chocar con otras. |
