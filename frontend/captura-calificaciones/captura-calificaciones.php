<?php
// Llamar al CRUD/UTILS
include 'crud/utils.php';
// Llamar al CRUD/GET
include 'crud/get.php';

// Dirección de apirest; en otro servidor se cambia con la variable de entorno SIAWEB_API_URL
$apiUrl = rtrim(getenv('SIAWEB_API_URL') ?: 'https://api.pruebas.siaweb.com.mx/api', '/');

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

/*
 * ID de quien inició sesión. El layout de SIAWEB lo guarda en $_SESSION['id'] (confirmado en pruebas el 02/12/2026);
 * las otras claves quedan como respaldo.
 * Solo en el entorno local (SIAWEB_ENTORNO_LOCAL=1, lo pone entorno-local/router-pagina.php) se acepta ?uid=
 * para probar como un profesor. No depende de SIAWEB_API_URL porque esa también se usa en servidores reales.
 */
function ccaUidSesion()
{
    foreach (['id', 'uid', 'UID', 'idUsuario', 'usuario_uid', 'id_usuario'] as $clave) {
        if (isset($_SESSION[$clave]) && ctype_digit((string) $_SESSION[$clave])) {
            return (int) $_SESSION[$clave];
        }
    }
    if (getenv('SIAWEB_ENTORNO_LOCAL') === '1' && isset($_GET['uid']) && ctype_digit((string) $_GET['uid'])) {
        return (int) $_GET['uid'];
    }
    return 0;
}

$uidSesion = ccaUidSesion();

/*
 * Permiso para registrar una llave de acceso: lo firma este servidor (que sí conoce la sesión) con un secreto
 * que comparte con apirest, para que nadie pueda registrar una llave a nombre de otro profesor.
 * El secreto se toma de la variable de entorno SIAWEB_SECRETO_LLAVES o de la constante del mismo nombre.
 */
function ccaPermisoRegistroLlave($uid)
{
    $secreto = getenv('SIAWEB_SECRETO_LLAVES') ?: (defined('SIAWEB_SECRETO_LLAVES') ? constant('SIAWEB_SECRETO_LLAVES') : '');
    if (!$uid || strlen($secreto) < 32) {
        return '';
    }
    $b64 = function ($b) { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); };
    $datos = 'registro-llave|' . (int) $uid . '|' . (time() + 8 * 3600); // vale una jornada
    return $b64($datos) . '.' . $b64(hash_hmac('sha256', $datos, $secreto, true));
}
$permisoLlave = ccaPermisoRegistroLlave($uidSesion);
// Diagnóstico: si no se encontró el ID, solo los NOMBRES de las claves de sesión (nunca sus valores) van a la consola
$clavesSesion = $uidSesion ? [] : array_keys(isset($_SESSION) && is_array($_SESSION) ? $_SESSION : []);
$jsonOpciones = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<body>
  <style>
    /* Sistema de diseño SIAWEB; todo vive bajo .cca para no tocar otras secciones */
    .cca, .cca-modal {
      --cca-surface: #ffffff; --cca-muted: #edf1ed; --cca-border: #dfe5df;
      --cca-text: #1b221c; --cca-text-muted: #5c665d; --cca-text-faint: #8d968e;
      --cca-accent: #1c7a3d; --cca-accent-strong: #146130; --cca-accent-soft: #e2f4e9; --cca-accent-soft-text: #1f7a41;
      --cca-bad-bg: #fbe7e4; --cca-bad-text: #a23b2e; --cca-danger: #c0392b; --cca-info-bg: #e2eef8; --cca-info-text: #2f6a95;
      --cca-on-accent: #ffffff; --cca-shadow: rgba(20, 30, 20, .10); --cca-final-bg: #f6faf6;
      color: var(--cca-text);
    }
    .dark .cca, .dark .cca-modal {
      --cca-surface: #1c211e; --cca-muted: #252b27; --cca-border: #343c36;
      --cca-text: #e8ece8; --cca-text-muted: #9aa79c; --cca-text-faint: #6c766d;
      --cca-accent: #3fbf70; --cca-accent-strong: #57d184; --cca-accent-soft: #1c3226; --cca-accent-soft-text: #7fe3a5;
      --cca-bad-bg: #3a221d; --cca-bad-text: #f0a08f; --cca-info-bg: #1c2b36; --cca-info-text: #8fc3eb;
      --cca-on-accent: #0f1a12; --cca-shadow: rgba(0, 0, 0, .45); --cca-final-bg: #1f2622;
    }
    .cca { display: flex; flex-direction: column; gap: 32px; max-width: 1180px; }
    .cca h2 { font-size: 16px; font-weight: 700; margin: 0; }
    .cca .cca-sub { font-size: 12.5px; color: var(--cca-text-muted); }
    .cca .cca-cab { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
    .cca .tag, .cca-modal .tag { display: inline-block; font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 999px; letter-spacing: .03em; white-space: nowrap; }
    .cca .tag.verde, .cca-modal .tag.verde { background: var(--cca-accent-soft); color: var(--cca-accent-strong); }
    .cca .tag.rojo { background: var(--cca-bad-bg); color: var(--cca-bad-text); }
    .cca .tag.gris { background: var(--cca-muted); color: var(--cca-text-muted); }
    .cca .tag.azul { background: var(--cca-info-bg); color: var(--cca-info-text); }
    .cca .tag.borde { background: var(--cca-surface); color: var(--cca-text-muted); border: 1px solid var(--cca-border); }
    .cca .cca-lista { display: flex; flex-direction: column; gap: 6px; min-width: 860px; }
    .cca .cca-fila-asig, .cca .cca-enc-asig { display: grid; grid-template-columns: 28px 110px 100px minmax(0, 1fr) 80px 100px 70px 180px; gap: 10px; align-items: center; padding: 8px 12px; border-radius: 10px; }
    .cca .cca-enc-asig { background: var(--cca-muted); font-size: 11px; font-weight: 700; letter-spacing: .03em; color: var(--cca-text-muted); text-transform: uppercase; }
    .cca .cca-fila-asig { min-height: 48px; border: 1.5px solid var(--cca-border); background: var(--cca-surface); color: var(--cca-text); text-align: left; width: 100%; }
    .cca .cca-fila-asig:hover { border-color: var(--cca-accent); }
    .cca .cca-fila-asig.activa { border-color: var(--cca-accent); background: var(--cca-accent-soft); }
    .cca .cca-radio { width: 16px; height: 16px; border-radius: 999px; border: 2px solid var(--cca-text-faint); background: var(--cca-surface); }
    .cca .activa .cca-radio { border: 5px solid var(--cca-accent); }
    .cca .cca-nombre-asig { font-size: 15px; font-weight: 600; }
    .cca .cca-num { text-align: right; font-weight: 700; }
    .cca .cca-pag { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding-top: 8px; }
    .cca .cca-pag button { min-width: 40px; height: 40px; border-radius: 10px; border: 1px solid var(--cca-border); background: var(--cca-surface); color: var(--cca-text); font-weight: 700; }
    .cca .cca-pag button.actual { background: var(--cca-accent); border-color: var(--cca-accent); color: var(--cca-on-accent); }
    .cca .cca-pag button:disabled { color: var(--cca-text-faint); }
    .cca .cca-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px; }
    .cca .cca-avance { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; min-width: 240px; font-size: 13px; font-weight: 600; color: var(--cca-text-muted); }
    .cca .cca-barra { width: 240px; height: 8px; border-radius: 999px; background: var(--cca-muted); overflow: hidden; }
    .cca .cca-barra > div { height: 8px; background: var(--cca-accent); border-radius: 999px; }
    .cca .cca-aviso { display: flex; gap: 10px; align-items: flex-start; border-radius: 10px; padding: 12px 14px; font-size: 14px; line-height: 1.45; margin-bottom: 14px; }
    .cca .cca-aviso.ok { background: var(--cca-accent-soft); color: var(--cca-accent-strong); }
    .cca .cca-aviso.gris { background: var(--cca-muted); color: var(--cca-text-muted); }
    .cca .cca-excel { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 12px; border: 1px dashed var(--cca-border); border-radius: 10px; margin-bottom: 14px; }
    .cca .cca-tabla-caja { overflow: auto; max-height: 560px; border: 1px solid var(--cca-border); border-radius: 10px; }
    .cca .cca-tabla { width: 100%; min-width: 860px; border-collapse: collapse; font-size: 14px; color: var(--cca-text); }
    .cca .cca-tabla th { position: sticky; top: 0; z-index: 1; background: var(--cca-muted); padding: 8px 10px; font-size: 11px; font-weight: 700; letter-spacing: .03em; color: var(--cca-text-muted); text-transform: uppercase; white-space: nowrap; }
    .cca .cca-tabla th.final { background: var(--cca-accent-soft); color: var(--cca-accent-strong); }
    .cca .cca-tabla th .fechas { display: block; text-transform: none; font-weight: 500; letter-spacing: 0; margin: 2px 0 3px; }
    .cca .cca-tabla td { padding: 6px 10px; border-top: 1px solid var(--cca-muted); vertical-align: middle; }
    .cca .cca-tabla td.c { text-align: center; }
    .cca .cca-tabla td.final { background: var(--cca-final-bg); text-align: center; font-weight: 700; color: var(--cca-accent-strong); }
    .cca .cca-tabla td.final.vacia { color: var(--cca-text-faint); font-size: 12px; }
    .cca .cca-calif { width: 72px; height: 38px; text-align: center; border-radius: 8px; border: 1.5px solid var(--cca-accent); background: var(--cca-surface); color: var(--cca-text); font-weight: 700; font-size: 15px; }
    .cca .cca-calif:focus { outline: none; box-shadow: 0 0 0 3px var(--cca-accent-soft); }
    .cca .cca-calif.malo { border-color: var(--cca-danger); background: var(--cca-bad-bg); }
    .cca .cca-calif.cambio { background: var(--cca-accent-soft); }
    .cca .cca-ro { font-weight: 600; }
    .cca .cca-ro.vacio { color: var(--cca-text-faint); }
    .cca .cca-notas { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
    .cca .cca-notas > div { flex: 1 1 320px; border-radius: 10px; padding: 12px 14px; font-size: 14px; line-height: 1.45; }
    .cca .cca-nota-final { background: var(--cca-accent-soft); color: var(--cca-accent-soft-text); }
    .cca .cca-alerta, .cca-modal .cca-alerta { display: flex; gap: 8px; align-items: flex-start; background: var(--cca-bad-bg); color: var(--cca-bad-text); border-radius: 10px; padding: 10px 12px; font-size: 14px; }
    .cca .cca-acciones { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 10px; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--cca-muted); }
    .cca .cca-estado { margin-right: auto; font-size: 14px; font-weight: 600; color: var(--cca-text-muted); }
    .cca .cca-estado.ok { color: var(--cca-accent-strong); }
    .cca .cca-btn, .cca-modal .cca-btn { height: 44px; padding: 0 18px; border-radius: 10px; font-size: 15px; font-weight: 700; border: 1.5px solid transparent; display: inline-flex; align-items: center; gap: 6px; }
    .cca .cca-btn:disabled, .cca-modal .cca-btn:disabled { opacity: .5; cursor: not-allowed; }
    .cca .cca-btn.primario, .cca-modal .cca-btn.primario { background: var(--cca-accent); color: var(--cca-on-accent); }
    .cca .cca-btn.secundario, .cca-modal .cca-btn.secundario { background: var(--cca-surface); border-color: var(--cca-border); color: var(--cca-text); font-weight: 600; }
    .cca .cca-btn.contorno { height: 40px; background: var(--cca-surface); border-color: var(--cca-accent); color: var(--cca-accent-strong); font-size: 14px; }
    .cca .cca-vacio { text-align: center; padding: 28px 16px; color: var(--cca-text-muted); font-size: 14px; border: 1px dashed var(--cca-border); border-radius: 10px; }
    .cca .cca-vacio strong { display: block; color: var(--cca-text); font-size: 15px; margin-bottom: 4px; }
    .cca-modal .modal-content { background: var(--cca-surface); color: var(--cca-text); border: 1px solid var(--cca-border); border-radius: 14px; box-shadow: 0 10px 30px var(--cca-shadow); }
    .cca-modal .modal-header { border-bottom: 0; padding: 18px 22px; }
    .cca-modal .modal-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 12px; }
    .cca-modal .modal-body { padding: 4px 22px 20px; display: flex; flex-direction: column; gap: 14px; font-size: 14px; line-height: 1.45; }
    .cca-modal .modal-footer { border-top: 1px solid var(--cca-muted); padding: 14px 22px; gap: 10px; }
    .cca-modal .cca-icono { width: 34px; height: 34px; border-radius: 999px; background: var(--cca-accent-soft); color: var(--cca-accent-strong); display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .cca-modal .cca-icono.peligro { background: var(--cca-bad-bg); color: var(--cca-bad-text); }
    .cca-modal .cca-resumen { display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: 6px 12px; padding: 12px 14px; border-radius: 10px; background: var(--cca-muted); }
    .cca-modal .cca-resumen span:nth-child(odd) { color: var(--cca-text-muted); font-size: 13px; }
    .cca-modal .cca-resumen span:nth-child(even) { font-weight: 600; }
    .cca-modal .cca-cifras { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
    .cca-modal .cca-cifras > div { border-radius: 10px; padding: 10px 12px; display: flex; flex-direction: column; }
    .cca-modal .cca-cifras small { font-size: 11px; font-weight: 700; letter-spacing: .03em; }
    .cca-modal .cca-cifras b { font-size: 22px; }
    .cca-modal .cca-esperando { display: flex; gap: 14px; align-items: center; padding: 16px; border-radius: 10px; border: 1.5px solid var(--cca-accent); background: var(--cca-final-bg); }
    .cca-modal .cca-ok { display: flex; flex-direction: column; gap: 8px; padding: 14px; border-radius: 10px; background: var(--cca-accent-soft); color: var(--cca-accent-strong); }
  </style>

  <div class="cca" id="cca">
    <div id="cca-alerta-general"></div>

    <section id="cca-sec-asignaturas">
      <div class="cca-cab">
        <div>
          <h2 id="cca-lb-titulo">1 · Tus asignaturas</h2>
          <span class="cca-sub">Solo aparecen los grupos del periodo activo donde eres el profesor. El estatus es del parcial que está abierto hoy; las incompletas aparecen primero, en rojo.</span>
        </div>
        <span class="tag gris" id="cca-hoy"></span>
      </div>
      <div style="overflow-x:auto">
        <div class="cca-lista" role="listbox" aria-labelledby="cca-lb-titulo" id="cca-lista">
          <div class="cca-enc-asig"><span></span><span>Nivel</span><span>ID asignatura</span><span>Nombre</span><span>Grupo</span><span>Turno</span><span style="text-align:right">Alumnos</span><span>Estatus</span></div>
        </div>
      </div>
      <nav class="cca-pag" aria-label="Paginación de asignaturas" id="cca-pag"></nav>
    </section>

    <section id="cca-sec-captura" hidden>
      <div class="cca-cab">
        <div>
          <h2 id="cca-titulo-captura"></h2>
          <div class="cca-chips" id="cca-chips"></div>
        </div>
        <div class="cca-avance"><span id="cca-avance-texto"></span><div class="cca-barra"><div id="cca-avance-barra" style="width:0"></div></div></div>
      </div>

      <div class="cca-aviso" id="cca-ventana" role="status"><i class="bi bi-calendar3"></i><span></span></div>

      <div class="cca-excel">
        <div>
          <div style="font-size:14px;font-weight:700">Captura por Excel</div>
          <span class="cca-sub" id="cca-excel-ayuda"></span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
          <button type="button" class="cca-btn contorno" id="cca-descargar"><i class="bi bi-download"></i> Descargar Excel</button>
          <button type="button" class="cca-btn contorno" id="cca-subir"><i class="bi bi-upload"></i> Subir Excel</button>
          <input type="file" id="cca-archivo" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" hidden>
        </div>
      </div>

      <div id="cca-tabla-zona"></div>

      <div class="cca-notas">
        <div class="cca-nota-final" id="cca-nota-final"></div>
        <div id="cca-alerta-rango" class="cca-alerta" role="alert" hidden><i class="bi bi-exclamation-circle"></i><span>Hay calificaciones fuera de rango. Cada calificación va de 0 a 10.</span></div>
      </div>
      <div id="cca-alerta-captura" style="margin-top:14px"></div>

      <div class="cca-acciones">
        <span class="cca-estado" id="cca-estado" role="status"></span>
        <button type="button" class="cca-btn secundario" id="cca-borrador">Guardar borrador</button>
        <button type="button" class="cca-btn primario" id="cca-guardar">Guardar calificaciones</button>
      </div>
    </section>
  </div>

  <!-- Resultado de subir el Excel -->
  <div class="modal fade cca-modal" id="cca-modal-excel" tabindex="-1" aria-labelledby="cca-titulo-excel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title" id="cca-titulo-excel"><span class="cca-icono"><i class="bi bi-upload"></i></span><span id="cca-excel-titulo"></span></h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body" id="cca-excel-cuerpo"></div>
        <div class="modal-footer">
          <button type="button" class="cca-btn secundario" data-bs-dismiss="modal">Cancelar</button>
          <button type="button" class="cca-btn primario" id="cca-excel-aplicar"></button>
        </div>
      </div>
    </div>
  </div>

  <!-- Firma con llave de acceso (WebAuthn) -->
  <div class="modal fade cca-modal" id="cca-modal-firma" tabindex="-1" aria-labelledby="cca-titulo-firma" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title" id="cca-titulo-firma"><span class="cca-icono" id="cca-firma-icono"><i class="bi bi-key"></i></span><span id="cca-firma-titulo"></span></h2>
          <button type="button" class="btn-close" id="cca-firma-x" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body" id="cca-firma-cuerpo"></div>
        <div class="modal-footer" id="cca-firma-pie"></div>
      </div>
    </div>
  </div>

  <script>
  (function () {
    'use strict';

    var API = <?= json_encode($apiUrl, $jsonOpciones) ?>;
    var UID = <?= (int) $uidSesion ?>;
    var PERMISO_LLAVE = <?= json_encode($permisoLlave, $jsonOpciones) ?>;
    var POR_PAGINA = 5;
    var MIN_FOLIO = 15;

    var estado = {
      asignaturas: [], pagina: 0, sel: null, pedido: 0,
      captura: null,      // respuesta de GET grupo
      valores: {},        // clave indexCiclo-secPlan -> texto capturado en la columna abierta
      lectura: null,      // resultado de leer el Excel
      llaves: null, firmando: false
    };

    $('#cca-modal-excel, #cca-modal-firma').appendTo('body');
    var modalExcel = new bootstrap.Modal('#cca-modal-excel');
    var modalFirma = new bootstrap.Modal('#cca-modal-firma');

    // ---------- Utilidades ----------

    function escapar(t) {
      return String(t === null || t === undefined ? '' : t)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function limpio(t) { return $.trim(String(t === null || t === undefined ? '' : t)); }
    function alerta(m) { return '<div class="cca-alerta" role="alert"><i class="bi bi-exclamation-circle"></i><span>' + escapar(m) + '</span></div>'; }
    function vacio(titulo, texto) { return '<div class="cca-vacio"><strong>' + escapar(titulo) + '</strong>' + escapar(texto || '') + '</div>'; }
    function fecha(iso) { var p = String(iso || '').substr(0, 10).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : '—'; }
    function fechaCorta(iso) { var p = String(iso || '').substr(0, 10).split('-'); return p.length === 3 ? p[2] + '/' + p[1] : '—'; }
    function clave(a) { return a.indexCiclo + '-' + a.secPlan; }
    function num(v) { v = limpio(v).replace(',', '.'); if (v === '') return null; var n = Number(v); return isNaN(n) ? NaN : n; }
    function valida(v) { var n = num(v); return n !== null && !isNaN(n) && n >= 0 && n <= 10; }
    function uno(n) { return (Math.round(Number(n) * 10) / 10).toFixed(1); }

    function mensajeServidor(status, mensaje) {
      mensaje = limpio(mensaje || '');
      if (status >= 500 || /^Server Error$/i.test(mensaje)) return 'Ocurrió un error en el servidor (' + status + '). Intenta de nuevo; si continúa, avisa a sistemas.';
      if (/^The route .* could not be found\.?$/i.test(mensaje) || /method is not supported/i.test(mensaje)) return 'La API no tiene esta función en el servidor; puede faltar subir la versión más reciente (' + status + ').';
      if (status === 429) return 'Se hicieron demasiadas peticiones seguidas; espera un momento e intenta de nuevo.';
      return mensaje;
    }
    function errorDe(xhr) {
      var r = xhr.responseJSON, m = '';
      var errores = r && (r.error || r.errors);
      if (errores && typeof errores === 'object') $.each(errores, function (_, l) { m += [].concat(l).join(' ') + ' '; });
      return limpio(m) || mensajeServidor(xhr.status, r && r.message) || (xhr.status === 0 ? 'No hay conexión con la API.' : 'Ocurrió un error inesperado (' + xhr.status + ').');
    }
    function api(metodo, ruta, datos) {
      var d = $.Deferred();
      $.ajax({ url: API + ruta, type: metodo, dataType: 'json', contentType: datos ? 'application/json' : undefined, data: datos ? JSON.stringify(datos) : undefined })
        .done(function (r) { d.resolve(r); })
        .fail(function (xhr) { d.reject(errorDe(xhr), xhr); });
      return d.promise();
    }

    // ---------- Lista de asignaturas ----------

    function claseEstatus(e) {
      if (e.clave === 'COMPLETO') return 'verde';
      if (e.pendiente) return 'rojo';
      return 'gris';
    }

    function ordenadas() {
      // Incompletas primero (menor avance arriba); el resto en el orden de la API
      return estado.asignaturas.map(function (a, i) { return { a: a, i: i }; }).sort(function (x, y) {
        var px = x.a.estatus.pendiente ? 0 : 1, py = y.a.estatus.pendiente ? 0 : 1;
        if (px !== py) return px - py;
        if (px === 0) {
          var ax = x.a.alumnos ? x.a.capturadas / x.a.alumnos : 0, ay = y.a.alumnos ? y.a.capturadas / y.a.alumnos : 0;
          if (ax !== ay) return ax - ay;
        }
        return x.i - y.i;
      }).map(function (x) { return x.a; });
    }

    function pintarLista() {
      var $l = $('#cca-lista');
      $l.children('.cca-fila-asig, .cca-vacio').remove();
      var lista = ordenadas();
      if (!lista.length) {
        $l.append(vacio('No tienes asignaturas en el periodo activo', 'Si debería haberlas, pide a control escolar que revise la oferta de asignaturas.'));
        $('#cca-pag').empty();
        return;
      }
      var total = Math.ceil(lista.length / POR_PAGINA);
      estado.pagina = Math.min(estado.pagina, total - 1);
      var desde = estado.pagina * POR_PAGINA, hasta = Math.min(desde + POR_PAGINA, lista.length);
      $.each(lista.slice(desde, hasta), function (_, a) {
        var activa = estado.sel === a.grupoSec;
        $l.append(
          '<button type="button" role="option" class="cca-fila-asig' + (activa ? ' activa' : '') + '" aria-selected="' + activa + '" data-grupo="' + a.grupoSec + '">' +
            '<span class="cca-radio"></span>' +
            '<span style="font-size:13px;font-weight:600;color:var(--cca-text-muted)">' + escapar(a.nivel) + '</span>' +
            '<span style="font-size:13px;font-weight:600">' + escapar(a.idAsignatura) + '</span>' +
            '<span class="cca-nombre-asig">' + escapar(a.asignatura) + '</span>' +
            '<span>' + escapar(a.grupo) + '</span>' +
            '<span style="color:var(--cca-text-muted)">' + escapar(a.turno) + '</span>' +
            '<span class="cca-num">' + a.alumnos + '</span>' +
            '<span><span class="tag ' + claseEstatus(a.estatus) + '">' + escapar(a.estatus.texto) + '</span></span>' +
          '</button>'
        );
      });
      var $p = $('#cca-pag').empty();
      $p.append('<span class="cca-sub">Mostrando ' + (desde + 1) + '–' + hasta + ' de ' + lista.length + ' asignaturas</span>');
      var $b = $('<div style="display:flex;gap:6px"></div>');
      $b.append('<button type="button" data-pag="' + (estado.pagina - 1) + '" aria-label="Página anterior"' + (estado.pagina === 0 ? ' disabled' : '') + '><i class="bi bi-chevron-left"></i></button>');
      for (var i = 0; i < total; i++) {
        $b.append('<button type="button" data-pag="' + i + '" class="' + (i === estado.pagina ? 'actual' : '') + '" aria-label="Página ' + (i + 1) + '"' + (i === estado.pagina ? ' aria-current="page"' : '') + '>' + (i + 1) + '</button>');
      }
      $b.append('<button type="button" data-pag="' + (estado.pagina + 1) + '" aria-label="Página siguiente"' + (estado.pagina >= total - 1 ? ' disabled' : '') + '><i class="bi bi-chevron-right"></i></button>');
      $p.append($b);
    }

    function cargarAsignaturas(seleccionar) {
      return api('GET', '/capturacalificaciones/' + UID + '/asignaturas').done(function (r) {
        estado.asignaturas = r.asignaturas || [];
        pintarLista();
        if (seleccionar && estado.asignaturas.length && !estado.sel) seleccionarGrupo(ordenadas()[0].grupoSec);
      }).fail(function (m, xhr) {
        $('#cca-sec-asignaturas, #cca-sec-captura').prop('hidden', true);
        $('#cca-alerta-general').html(xhr && xhr.status === 403
          ? vacio('No pudimos validar tu sesión', 'El ID con el que entraste no corresponde a un profesor registrado, o tu sesión terminó. Vuelve a iniciar sesión.')
          : alerta(m));
      });
    }

    // ---------- Captura del grupo ----------

    function seleccionarGrupo(grupoSec) {
      if (estado.firmando) return;
      estado.sel = grupoSec;
      pintarLista();
      var pedido = ++estado.pedido;
      $('#cca-sec-captura').prop('hidden', false);
      $('#cca-tabla-zona').html(vacio('Cargando alumnos…'));
      $('#cca-alerta-captura').empty();
      api('GET', '/capturacalificaciones/grupo/' + grupoSec + '?uid=' + UID).done(function (r) {
        if (pedido !== estado.pedido) return;
        estado.captura = r.captura;
        estado.valores = {};
        recuperarBorrador();
        pintarCaptura();
      }).fail(function (m) {
        if (pedido !== estado.pedido) return;
        estado.captura = null;
        $('#cca-tabla-zona').empty();
        $('#cca-alerta-captura').html(alerta(m));
      });
    }

    // Columna que se captura hoy: Parcial1..3 o CF (sin parciales)
    function columnaAbierta() {
      var g = estado.captura && estado.captura.grupo;
      if (!g || !g.parcialEnCaptura) return null;
      return g.parciales === 0 ? 'CF' : 'Parcial' + g.parcialEnCaptura;
    }

    function valorDe(al, col) {
      var k = clave(al);
      if (col === columnaAbierta() && estado.valores.hasOwnProperty(k)) return estado.valores[k];
      return al[col] === null || al[col] === undefined ? '' : uno(al[col]);
    }

    function finalDe(al) {
      var g = estado.captura.grupo;
      if (g.parciales === 0) { var v = valorDe(al, 'CF'); return valida(v) ? uno(num(v)) : null; }
      if (!g.finalHabilitada) return undefined;
      var suma = 0;
      for (var i = 1; i <= g.parciales; i++) { var p = valorDe(al, 'Parcial' + i); if (!valida(p)) return null; suma += num(p); }
      return uno(suma / g.parciales);
    }

    function pintarCaptura() {
      var c = estado.captura, g = c.grupo, col = columnaAbierta();
      $('#cca-titulo-captura').text('2 · Captura — ' + g.asignatura);
      $('#cca-chips').html(
        '<span class="tag azul">' + escapar(g.idAsignatura) + '</span>' +
        '<span class="tag azul">GRUPO ' + escapar(g.grupo) + '</span>' +
        '<span class="tag azul">TURNO ' + escapar(g.turno) + '</span>' +
        '<span class="tag verde">' + (g.parciales === 0 ? 'SIN PARCIALES · FINAL DIRECTA' : g.parciales === 1 ? '1 PARCIAL' : g.parciales + ' PARCIALES') + '</span>'
      );

      // Aviso de la ventana de hoy
      var $v = $('#cca-ventana').removeClass('ok gris'), texto;
      if (g.cerrado) { texto = 'El periodo está cerrado: puedes consultar las calificaciones, pero no modificarlas.'; $v.addClass('gris'); }
      else if (col) {
        var w = c.ventanas[(g.parciales === 0 ? 1 : g.parcialEnCaptura) - 1];
        texto = 'Captura abierta: ' + (g.parciales === 0 ? 'calificación final' : 'parcial ' + g.parcialEnCaptura) + ', del ' + fecha(w.inicio) + ' al ' + fecha(w.fin) + '.' +
          (g.parciales > 0 && g.parcialEnCaptura === g.parciales ? ' Es el último parcial: la calificación final ya se calcula.' : '');
        $v.addClass('ok');
      } else {
        var prox = null;
        $.each(c.ventanas, function (_, w) { if (!prox && w.estado === 'PROXIMO') prox = w; });
        texto = g.parcialAbierto
          ? 'Hoy está abierto el parcial ' + g.parcialAbierto + ', pero esta materia (' + g.turno + ') ' + (g.parciales === 0 ? 'captura su final en la ventana del parcial 1.' : 'solo tiene ' + g.parciales + (g.parciales === 1 ? ' parcial.' : ' parciales.'))
          : 'Hoy ' + fecha(c.hoy) + ' no hay captura abierta.' + (prox ? ' Próxima: parcial ' + prox.parcial + ', del ' + fecha(prox.inicio) + ' al ' + fecha(prox.fin) + '.' : '');
        $v.addClass('gris');
      }
      $v.find('span').text(texto);

      var etiqueta = g.parciales === 0 ? 'a la calificación final' : 'al parcial ' + g.parcialEnCaptura;
      $('#cca-excel-ayuda').text(col ? 'Descarga la lista del grupo, llena la columna Calificación (0 a 10) y súbela: se aplica ' + etiqueta + '.' : 'Disponible cuando haya una ventana de captura abierta para esta materia.');
      $('#cca-descargar, #cca-subir').prop('disabled', !col);

      $('#cca-nota-final').text(g.parciales === 0
        ? 'El turno ' + g.turno + ' no tiene parciales: la calificación final se captura directamente, en la ventana del parcial 1.'
        : g.parciales === 1
          ? 'El turno ' + g.turno + ' tiene 1 parcial: la calificación final es la de ese parcial.'
          : 'El turno ' + g.turno + ' tiene ' + g.parciales + ' parciales: la calificación final es su promedio, con un decimal, y se calcula al llegar a la ventana del parcial ' + g.parciales + '.');

      pintarTabla();
    }

    function pintarTabla() {
      var c = estado.captura, g = c.grupo, col = columnaAbierta();
      if (!c.alumnos.length) {
        $('#cca-tabla-zona').html(vacio('Este grupo aún no tiene alumnos inscritos', 'Cuando se inscriban aparecerán aquí para capturar sus calificaciones.'));
        actualizarResumen();
        return;
      }
      var etiquetaEstado = { ABIERTO: ['ABIERTO', 'verde'], CERRADO: ['CERRADO', 'gris'], PROXIMO: ['PRÓXIMO', 'borde'], 'SIN FECHA': ['SIN FECHA', 'rojo'] };
      var h = '<div class="cca-tabla-caja"><table class="cca-tabla"><thead><tr><th>#</th><th>ID</th><th>Matrícula</th><th>Nombre</th>';
      for (var i = 1; i <= g.parciales; i++) {
        var w = c.ventanas[i - 1], e = etiquetaEstado[w.estado];
        h += '<th style="text-align:center">P' + i + '<span class="fechas">' + (w.inicio ? fechaCorta(w.inicio) + ' – ' + fechaCorta(w.fin) : 'Sin fecha') + '</span><span class="tag ' + e[1] + '">' + e[0] + '</span></th>';
      }
      var subFinal = g.parciales === 0 ? 'Captura directa' : g.parciales === 1 ? '= P1' : 'Promedio P1–P' + g.parciales;
      h += '<th class="final" style="text-align:center">Final<span class="fechas">' + subFinal + '</span></th></tr></thead><tbody>';
      $.each(c.alumnos, function (n, al) {
        h += '<tr><td style="color:var(--cca-text-muted)">' + (n + 1) + '</td><td>' + escapar(al.uid) + '</td><td>' + escapar(al.matricula) + '</td><td style="font-weight:600">' + escapar(al.nombre) + '</td>';
        for (var p = 1; p <= g.parciales; p++) h += '<td class="c">' + celda(al, 'Parcial' + p, col) + '</td>';
        if (g.parciales === 0) {
          h += '<td class="final">' + celda(al, 'CF', col) + '</td>';
        } else {
          var f = finalDe(al);
          h += '<td class="final' + (f ? '' : ' vacia') + '" data-final="' + clave(al) + '">' + (f ? f : (f === undefined ? 'Con P' + g.parciales : '—')) + '</td>';
        }
        h += '</tr>';
      });
      $('#cca-tabla-zona').html(h + '</tbody></table></div>');
      actualizarResumen();
    }

    function celda(al, columna, abierta) {
      var v = valorDe(al, columna);
      if (columna === abierta && !estado.captura.grupo.cerrado) {
        var k = clave(al), cambio = estado.valores.hasOwnProperty(k);
        return '<input type="text" inputmode="decimal" class="cca-calif' + (v !== '' && !valida(v) ? ' malo' : '') + (cambio ? ' cambio' : '') + '" data-k="' + k + '" value="' + escapar(v) + '" aria-label="' + escapar((columna === 'CF' ? 'Calificación final de ' : columna.replace('Parcial', 'Parcial ') + ' de ') + al.nombre) + '" autocomplete="off">';
      }
      return '<span class="cca-ro' + (v === '' ? ' vacio' : '') + '">' + (v === '' ? '—' : escapar(v)) + '</span>';
    }

    function capturadasHoy() {
      var col = columnaAbierta(), n = 0, malos = 0;
      if (!col) return { n: 0, malos: 0 };
      $.each(estado.captura.alumnos, function (_, al) { var v = valorDe(al, col); if (valida(v)) n++; else if (v !== '') malos++; });
      return { n: n, malos: malos };
    }

    function actualizarResumen() {
      var c = estado.captura, g = c.grupo, col = columnaAbierta(), r = capturadasHoy(), total = c.alumnos.length;
      $('#cca-avance-texto').text(col ? (g.parciales === 0 ? 'Final' : 'Parcial ' + g.parcialEnCaptura) + ': ' + r.n + ' de ' + total + ' capturadas' : 'Sin captura abierta');
      $('#cca-avance-barra').css('width', (col && total ? Math.round(r.n / total * 100) : 0) + '%');
      $('#cca-alerta-rango').prop('hidden', !r.malos);
      var puede = !!col && !g.cerrado && total > 0;
      $('#cca-guardar').prop('disabled', !puede || r.malos > 0 || estado.firmando);
      $('#cca-borrador').prop('disabled', !puede);
      $('#cca-guardar, #cca-borrador').prop('hidden', g.cerrado);
      var cambios = Object.keys(estado.valores).length;
      if (!$('#cca-estado').hasClass('ok')) $('#cca-estado').text(!col ? 'No hay calificaciones abiertas para capturar hoy.' : cambios ? 'Cambios sin guardar: ' + cambios : '');
    }

    $('#cca-tabla-zona').on('input', '.cca-calif', function () {
      var k = $(this).data('k'), v = $(this).val();
      estado.valores[k] = v;
      $(this).toggleClass('malo', v !== '' && !valida(v)).addClass('cambio');
      // Recalcula solo la final de ese alumno
      var al = $.grep(estado.captura.alumnos, function (a) { return clave(a) === k; })[0];
      if (al && estado.captura.grupo.parciales > 0) {
        var f = finalDe(al), g = estado.captura.grupo;
        $('[data-final="' + k + '"]').toggleClass('vacia', !f).text(f ? f : (f === undefined ? 'Con P' + g.parciales : '—'));
      }
      $('#cca-estado').removeClass('ok');
      actualizarResumen();
    });

    // ---------- Borrador local (solo en este navegador) ----------

    function claveBorrador() { var g = estado.captura.grupo; return 'cca-borrador-' + UID + '-' + g.grupoSec + '-' + (g.parciales === 0 ? 'F' : g.parcialEnCaptura); }
    function recuperarBorrador() {
      if (!columnaAbierta()) return;
      try {
        var b = JSON.parse(window.localStorage.getItem(claveBorrador()) || 'null');
        if (b && typeof b === 'object') { estado.valores = b; $('#cca-estado').removeClass('ok').text('Se recuperó tu borrador de este navegador.'); }
      } catch (e) { /* sin almacenamiento */ }
    }
    $('#cca-borrador').on('click', function () {
      try { window.localStorage.setItem(claveBorrador(), JSON.stringify(estado.valores)); $('#cca-estado').removeClass('ok').text('Borrador guardado en este navegador; aún no cuenta como calificación oficial.'); }
      catch (e) { $('#cca-estado').text('Este navegador no permite guardar el borrador.'); }
    });

    // ---------- Excel ----------

    $('#cca-descargar').on('click', function () {
      var g = estado.captura.grupo, $b = $(this).prop('disabled', true);
      fetch(API + '/capturacalificaciones/grupo/' + g.grupoSec + '/excel?uid=' + UID).then(function (res) {
        if (!res.ok) return res.json().then(function (j) { throw new Error(j.message || 'No se pudo descargar el Excel.'); });
        var nombre = (/filename="?([^";]+)"?/.exec(res.headers.get('Content-Disposition') || '') || [])[1] || 'calificaciones.xlsx';
        return res.blob().then(function (blob) {
          var url = URL.createObjectURL(blob), a = document.createElement('a');
          a.href = url; a.download = nombre; document.body.appendChild(a); a.click(); a.remove();
          setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
          $('#cca-estado').removeClass('ok').text('Se descargó ' + nombre + '. Solo la columna Calificación se puede editar.');
        });
      }).catch(function (e) { $('#cca-alerta-captura').html(alerta(e.message)); })
        .finally(function () { $b.prop('disabled', false); });
    });

    $('#cca-subir').on('click', function () { $('#cca-archivo').val('').trigger('click'); });
    $('#cca-archivo').on('change', function () {
      var archivo = this.files && this.files[0];
      if (!archivo) return;
      var g = estado.captura.grupo, datos = new FormData();
      datos.append('uid', UID);
      datos.append('archivo', archivo);
      $('#cca-alerta-captura').empty();
      $.ajax({ url: API + '/capturacalificaciones/grupo/' + g.grupoSec + '/excel', type: 'POST', data: datos, processData: false, contentType: false, dataType: 'json' })
        .done(function (r) { estado.lectura = r.lectura; mostrarLectura(); })
        .fail(function (xhr) { $('#cca-alerta-captura').html(alerta(errorDe(xhr))); });
    });

    function mostrarLectura() {
      var l = estado.lectura, g = estado.captura.grupo, destino = g.parciales === 0 ? 'calificación final' : 'parcial ' + g.parcialEnCaptura;
      $('#cca-excel-titulo').text('Subir calificaciones — ' + destino);
      var h = '<div style="display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:10px;background:var(--cca-muted)"><i class="bi bi-file-earmark-excel" style="font-size:22px;color:var(--cca-accent-strong)"></i><div><div style="font-weight:700;overflow-wrap:anywhere">' + escapar(l.archivo) + '</div><div class="cca-sub">Coincide con el grupo y el parcial abierto · ' + l.filas + ' filas leídas</div></div></div>' +
        '<div class="cca-cifras"><div style="background:var(--cca-accent-soft);color:var(--cca-accent-strong)"><small>SE APLICAN</small><b>' + l.aplicar.length + '</b></div>' +
        '<div style="background:var(--cca-bad-bg);color:var(--cca-bad-text)"><small>CON ERROR</small><b>' + l.errores.length + '</b></div>' +
        '<div style="background:var(--cca-muted);color:var(--cca-text-muted)"><small>VACÍAS (SIN CAMBIO)</small><b>' + l.vacias + '</b></div></div>';
      if (l.errores.length) {
        h += '<div style="display:flex;flex-direction:column;gap:6px"><span style="font-size:13px;font-weight:600;color:var(--cca-text-muted)">Filas que no se aplican</span>';
        $.each(l.errores, function (_, e) { h += '<div class="cca-alerta"><b style="white-space:nowrap">Fila ' + e.fila + '</b><span>' + escapar(e.texto) + '</span></div>'; });
        h += '</div>';
      }
      h += '<span class="cca-sub">Las calificaciones se cargan en la tabla para que las revises; quedan registradas al dar Guardar calificaciones.</span>';
      $('#cca-excel-cuerpo').html(h);
      $('#cca-excel-aplicar').text('Aplicar ' + l.aplicar.length).prop('disabled', !l.aplicar.length);
      modalExcel.show();
    }

    $('#cca-excel-aplicar').on('click', function () {
      var n = 0;
      $.each(estado.lectura.aplicar, function (_, a) { estado.valores[a.indexCiclo + '-' + a.secPlan] = String(a.valor); n++; });
      modalExcel.hide();
      pintarTabla();
      $('#cca-estado').removeClass('ok').text('Se cargaron ' + n + ' calificaciones del Excel. Revísalas y guarda.');
    });

    // ---------- Firma con llave de acceso (WebAuthn) y guardado ----------

    function aB64url(buf) {
      var s = '', b = new Uint8Array(buf);
      for (var i = 0; i < b.length; i++) s += String.fromCharCode(b[i]);
      return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }
    function deB64url(t) {
      t = t.replace(/-/g, '+').replace(/_/g, '/'); while (t.length % 4) t += '=';
      var s = atob(t), b = new Uint8Array(s.length);
      for (var i = 0; i < s.length; i++) b[i] = s.charCodeAt(i);
      return b.buffer;
    }
    function retoRegistro() { var r = new Uint8Array(32); window.crypto.getRandomValues(r); return r; }
    function soportaLlaves() { return !!(window.PublicKeyCredential && navigator.credentials && window.isSecureContext); }
    function nombreDispositivo() {
      var ua = navigator.userAgent;
      if (/Windows/i.test(ua)) return 'WINDOWS HELLO';
      if (/Android/i.test(ua)) return 'ANDROID';
      if (/iPhone|iPad|Macintosh/i.test(ua)) return 'APPLE';
      return 'LLAVE DE ACCESO';
    }

    function filasAGuardar() {
      var col = columnaAbierta(), filas = [];
      $.each(estado.captura.alumnos, function (_, al) {
        var v = valorDe(al, col);
        filas.push({ indexCiclo: al.indexCiclo, secPlan: al.secPlan, valor: v === '' ? null : num(v) });
      });
      return filas;
    }

    function resumenFirma() {
      var g = estado.captura.grupo, r = capturadasHoy();
      return '<div class="cca-resumen"><span>Asignatura</span><span>' + escapar(g.idAsignatura + ' · ' + g.asignatura) + '</span>' +
        '<span>Grupo</span><span>' + escapar(g.grupo + ' · TURNO ' + g.turno) + '</span>' +
        '<span>Captura</span><span>' + (g.parciales === 0 ? 'Calificación final' : 'Parcial ' + g.parcialEnCaptura + (g.parcialEnCaptura === g.parciales ? ' y calificación final' : '')) + '</span>' +
        '<span>Calificaciones</span><span>' + r.n + ' de ' + estado.captura.alumnos.length + ' alumnos</span></div>';
    }

    function pasoFirma(paso, dato) {
      var cuerpo = resumenFirma(), pie = '', titulo = 'Firmar calificaciones', peligro = false, cerrable = true;
      if (paso === 'sin-soporte') {
        peligro = true;
        cuerpo += alerta('Este navegador no permite llaves de acceso, o la página no se abrió con HTTPS. Usa un navegador actualizado (Chrome, Edge, Safari) en https://.');
        pie = '<button type="button" class="cca-btn secundario" data-bs-dismiss="modal">Cerrar</button>';
      } else if (paso === 'registro') {
        titulo = 'Crear llave de acceso';
        cuerpo += '<div><div style="font-weight:700;margin-bottom:6px">Primero crea tu llave de acceso</div><div style="color:var(--cca-text-muted)">Las calificaciones se firman con una llave de acceso ligada a tu ID. Se crea una sola vez en este equipo con Windows Hello, huella, rostro o una llave de seguridad USB.</div>' +
          '<div class="cca-sub" style="margin-top:6px">SIAWEB nunca recibe tu huella ni tu PIN: solo guarda el identificador y la llave pública de tu dispositivo para verificar tus firmas.</div></div>';
        pie = '<button type="button" class="cca-btn secundario" data-bs-dismiss="modal">Cancelar</button><button type="button" class="cca-btn primario" id="cca-crear-llave">Crear llave de acceso</button>';
      } else if (paso === 'verificar') {
        cuerpo += '<div><div style="font-weight:700;margin-bottom:6px">Confirma que eres tú</div><div style="color:var(--cca-text-muted)">Tu dispositivo te pedirá Windows Hello, huella o tu llave de seguridad. Las calificaciones quedan registradas a tu nombre con la fecha y hora de la firma.</div></div>';
        pie = '<button type="button" class="cca-btn secundario" data-bs-dismiss="modal">Cancelar</button><button type="button" class="cca-btn primario" id="cca-firmar">Firmar y guardar</button>';
      } else if (paso === 'esperando') {
        cerrable = false;
        cuerpo += '<div class="cca-esperando" role="status"><i class="bi bi-fingerprint" style="font-size:30px;color:var(--cca-accent-strong)"></i><div><div style="font-weight:700">' + escapar(dato || 'Esperando tu huella, rostro o PIN…') + '</div><div class="cca-sub">Sigue las instrucciones de la ventana de tu dispositivo.</div></div></div>';
      } else if (paso === 'error') {
        peligro = true;
        cuerpo += alerta((dato || 'No se pudo verificar tu llave de acceso.') + ' No se guardó ninguna calificación.');
        pie = '<button type="button" class="cca-btn secundario" data-bs-dismiss="modal">Cancelar</button><button type="button" class="cca-btn primario" id="cca-reintentar">Reintentar</button>';
      } else if (paso === 'ok') {
        titulo = 'Captura firmada'; cerrable = false;
        cuerpo = '<div class="cca-ok" role="status"><div style="font-weight:700;font-size:15px">✓ Calificaciones guardadas y firmadas</div>' +
          '<div class="cca-resumen" style="background:transparent;padding:0"><span>Folio de firma</span><span>' + escapar(dato.folio) + '</span><span>Fecha y hora</span><span>' + escapar(dato.fecha) + '</span>' +
          '<span>Guardadas</span><span>' + dato.guardadas + (dato.finales ? ' · ' + dato.finales + ' calificaciones finales calculadas' : '') + '</span></div></div>';
        pie = '<button type="button" class="cca-btn primario" data-bs-dismiss="modal">Listo</button>';
      }
      $('#cca-firma-titulo').text(titulo);
      $('#cca-firma-icono').toggleClass('peligro', peligro);
      $('#cca-firma-cuerpo').html(cuerpo);
      $('#cca-firma-pie').html(pie).prop('hidden', !pie);
      $('#cca-firma-x').prop('hidden', !cerrable);
    }

    $('#cca-guardar').on('click', function () {
      if (!soportaLlaves()) { pasoFirma('sin-soporte'); modalFirma.show(); return; }
      pasoFirma('esperando', 'Revisando tu llave de acceso…');
      modalFirma.show();
      api('GET', '/llavesacceso/' + UID).done(function (r) {
        estado.llaves = r.llaves || [];
        pasoFirma(estado.llaves.length ? 'verificar' : 'registro');
      }).fail(function (m) { pasoFirma('error', m); });
    });

    // Registro: el dispositivo crea la llave y se guarda su identificador alfanumérico ligado al uid
    $(document).on('click', '#cca-crear-llave', function () {
      if (!PERMISO_LLAVE) {
        pasoFirma('error', 'El registro de llaves de acceso no está configurado en el sitio. Avisa a sistemas.');
        return;
      }
      pasoFirma('esperando', 'Creando tu llave en este dispositivo…');
      navigator.credentials.create({ publicKey: {
        challenge: retoRegistro(),
        rp: { name: 'SIAWEB' },
        user: { id: new TextEncoder().encode(String(UID)), name: String(UID), displayName: 'SIAWEB ' + UID },
        pubKeyCredParams: [{ type: 'public-key', alg: -7 }, { type: 'public-key', alg: -257 }],
        authenticatorSelection: { userVerification: 'required', residentKey: 'preferred' },
        attestation: 'none', timeout: 120000
      } }).then(function (cred) {
        var publica = null;
        try { if (cred.response.getPublicKey) publica = aB64url(cred.response.getPublicKey()); } catch (e) { publica = null; }
        // Sin llave pública el servidor no puede verificar las firmas
        if (!publica) throw 'Tu navegador no entregó la llave pública. Actualiza Chrome, Edge o Safari e inténtalo de nuevo.';
        return api('POST', '/llavesacceso', { uid: UID, permiso: PERMISO_LLAVE, credentialId: aB64url(cred.rawId), llavePublica: publica, dispositivo: nombreDispositivo() });
      }).then(function (r) {
        estado.llaves = [r.llave];
        pasoFirma('verificar');
      }, function (e) {
        pasoFirma('error', typeof e === 'string' ? e : 'No se creó la llave: cancelaste la ventana o el dispositivo no lo permitió.');
      });
    });

    // Firma: el servidor da un reto, el dispositivo lo firma y el servidor verifica la firma con la llave
    // pública; si es válida deja bitácora y da un folio de un solo uso para guardar
    function firmarYGuardar() {
      var g = estado.captura.grupo, parcial = g.parciales === 0 ? 0 : g.parcialEnCaptura, reto = null;
      estado.firmando = true;
      actualizarResumen();
      pasoFirma('esperando');
      api('POST', '/llavesacceso/reto', { uid: UID, grupoSec: g.grupoSec, parcial: parcial }).then(function (r) {
        reto = r.reto.reto;
        return navigator.credentials.get({ publicKey: {
          challenge: deB64url(reto),
          allowCredentials: $.map(estado.llaves, function (l) { return { type: 'public-key', id: deB64url(l.credentialId) }; }),
          userVerification: 'required', timeout: 120000
        } }).then(null, function () { throw 'No se pudo verificar tu llave de acceso: cancelaste la ventana o el dispositivo no la reconoció.'; });
      }).then(function (asercion) {
        return api('POST', '/llavesacceso/validar', {
          uid: UID, credentialId: aB64url(asercion.rawId), grupoSec: g.grupoSec, parcial: parcial, reto: reto,
          clientDataJSON: aB64url(asercion.response.clientDataJSON),
          authenticatorData: aB64url(asercion.response.authenticatorData),
          firma: aB64url(asercion.response.signature)
        });
      })
        .then(function (r) {
          var firma = r.firma;
          return api('PUT', '/capturacalificaciones/grupo/' + g.grupoSec, { uid: UID, folio: firma.folio, calificaciones: filasAGuardar() })
            .then(function (s) { return { firma: firma, guardado: s.guardado }; });
        })
        .then(function (res) {
          try { window.localStorage.removeItem(claveBorrador()); } catch (e) { /* nada */ }
          estado.captura.alumnos = res.guardado.alumnos;
          estado.valores = {};
          pasoFirma('ok', { folio: res.firma.folio, fecha: fecha(res.firma.fechaFirma) + ' ' + String(res.firma.fechaFirma).substr(11, 5), guardadas: res.guardado.guardadas, finales: res.guardado.finalesCalculadas });
          $('#cca-estado').addClass('ok').text('✓ Guardadas y firmadas con llave de acceso · folio ' + res.firma.folio);
          pintarTabla();
          cargarAsignaturas(false);
        }, function (e) { pasoFirma('error', typeof e === 'string' ? e : 'No se pudo guardar.'); })
        .finally(function () { estado.firmando = false; actualizarResumen(); });
    }
    $(document).on('click', '#cca-firmar, #cca-reintentar', function () {
      if (!estado.llaves || !estado.llaves.length) { pasoFirma('registro'); return; }
      firmarYGuardar();
    });

    // ---------- Eventos de la lista ----------

    $('#cca-lista').on('click', '.cca-fila-asig', function () {
      var g = Number($(this).data('grupo'));
      if (g === estado.sel) return;
      if (Object.keys(estado.valores).length && !window.confirm('Tienes cambios sin guardar en este grupo. ¿Cambiar de asignatura y descartarlos?')) return;
      seleccionarGrupo(g);
    });
    $('#cca-pag').on('click', 'button[data-pag]', function () { estado.pagina = Number($(this).data('pag')); pintarLista(); });
    $(window).on('beforeunload.cca', function () { if (Object.keys(estado.valores).length) return 'Hay cambios sin guardar'; });

    // ---------- Inicio ----------

    var hoy = new Date();
    $('#cca-hoy').text('Hoy: ' + ('0' + hoy.getDate()).slice(-2) + '/' + ('0' + (hoy.getMonth() + 1)).slice(-2) + '/' + hoy.getFullYear());
    if (!UID) {
      if (window.console) console.info('captura-calificaciones: no se encontró el ID en la sesión. Claves disponibles:', <?= json_encode($clavesSesion, $jsonOpciones) ?>);
      $('#cca-sec-asignaturas').prop('hidden', true);
      $('#cca-alerta-general').html(vacio('No pudimos validar tu sesión', 'No se encontró el ID con el que entraste. Vuelve a iniciar sesión.'));
    } else {
      cargarAsignaturas(true);
    }
  })();
  </script>
</body>
