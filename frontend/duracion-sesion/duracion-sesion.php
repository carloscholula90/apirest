<?php
// Llamar al CRUD/UTILS
include 'crud/utils.php';
// Llamar al CRUD/GET
include 'crud/get.php';

// Dirección de apirest; en otro servidor se cambia con la variable de entorno SIAWEB_API_URL
$apiUrl = rtrim(getenv('SIAWEB_API_URL') ?: 'https://api.pruebas.siaweb.com.mx/api', '/');

// Catálogos que no cambian mientras se usa la pantalla; si la API falla regresa un arreglo vacío
function dseCatalogo($endpoint, $clave)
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

// Niveles y turnos con la descripción limpia (traen \r al final)
$dseNiveles = array_map(function ($n) {
    return ['idNivel' => (int) $n['idNivel'], 'descripcion' => trim((string) $n['descripcion'])];
}, dseCatalogo($apiUrl . '/niveles', 'niveles'));

// TODOS (0) no es un turno de grupo: la duración se busca por el turno exacto
$dseTurnos = array_values(array_filter(array_map(function ($t) {
    return ['idTurno' => (int) $t['idTurno'], 'descripcion' => trim((string) $t['descripcion'])];
}, dseCatalogo($apiUrl . '/turnos', 'turnos')), function ($t) {
    return $t['idTurno'] !== 0;
}));

$jsonOpciones = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<body>
  <style>
    /* Sistema de diseño SIAWEB; todo vive bajo .dse para no tocar otras secciones */
    .dse, .dse-modal {
      --dse-surface: #ffffff; --dse-muted: #edf1ed; --dse-border: #dfe5df;
      --dse-text: #1b221c; --dse-text-muted: #5c665d; --dse-text-faint: #8d968e;
      --dse-accent: #1c7a3d; --dse-accent-strong: #146130; --dse-accent-soft: #e2f4e9;
      --dse-bad-bg: #fbe7e4; --dse-bad-text: #a23b2e;
      --dse-info-bg: #e2eef8; --dse-info-text: #2f6a95;
      --dse-danger: #c0392b; --dse-on-accent: #ffffff; --dse-on-danger: #ffffff;
      --dse-shadow: rgba(20, 30, 20, .10); --dse-shadow-2: rgba(20, 30, 20, .06);
      color: var(--dse-text);
    }
    .dark .dse, .dark .dse-modal {
      --dse-surface: #1c211e; --dse-muted: #252b27; --dse-border: #343c36;
      --dse-text: #e8ece8; --dse-text-muted: #9aa79c; --dse-text-faint: #6c766d;
      --dse-accent: #3fbf70; --dse-accent-strong: #57d184; --dse-accent-soft: #1c3226;
      --dse-bad-bg: #3a221d; --dse-bad-text: #f0a08f;
      --dse-info-bg: #1c2b36; --dse-info-text: #8fc3eb;
      --dse-danger: #c0392b; --dse-on-accent: #0f1a12; --dse-on-danger: #ffffff;
      --dse-shadow: rgba(0, 0, 0, .45); --dse-shadow-2: rgba(0, 0, 0, .3);
    }
    .dse .dse-titulo { font-size: 23px; font-weight: 700; margin: 0 0 4px; }
    .dse .dse-ayuda { font-size: 13px; color: var(--dse-text-muted); margin: 0; }
    .dse .dse-label, .dse-modal .dse-label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: var(--dse-text); }
    .dse .form-select, .dse-modal .form-select, .dse-modal .form-control {
      border: 1.5px solid var(--dse-border); border-radius: 10px; background-color: var(--dse-surface); color: var(--dse-text); padding: 10px 12px; font-size: 14px;
    }
    .dse .form-select:focus, .dse-modal .form-select:focus, .dse-modal .form-control:focus { border-color: var(--dse-accent); box-shadow: 0 0 0 3px var(--dse-accent-soft); }
    .dse-modal .form-select:disabled { background-color: var(--dse-muted); color: var(--dse-text-muted); }
    .dse .dse-card { background: var(--dse-surface); border: 1px solid var(--dse-border); border-radius: 14px; box-shadow: 0 10px 30px var(--dse-shadow), 0 2px 6px var(--dse-shadow-2); padding: 18px; }
    .dse .dse-tabla { width: 100%; font-size: 14px; color: var(--dse-text); margin: 0; border-collapse: separate; border-spacing: 0; }
    .dse .dse-tabla thead th { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--dse-text-muted); background: var(--dse-muted); padding: 10px 12px; white-space: nowrap; }
    .dse .dse-tabla thead th:first-child { border-radius: 10px 0 0 10px; }
    .dse .dse-tabla thead th:last-child { border-radius: 0 10px 10px 0; }
    .dse .dse-tabla td { padding: 10px 12px; border-top: 1px solid var(--dse-muted); vertical-align: middle; background: transparent; color: var(--dse-text); }
    .dse .dse-tabla tbody tr:first-child td { border-top: 0; }
    .dse .dse-num { text-align: right; font-variant-numeric: tabular-nums; }
    .dse .dse-minutos { font-weight: 700; font-size: 15px; }
    .dse .dse-minutos small { font-weight: 500; font-size: 12px; color: var(--dse-text-muted); margin-left: 3px; }
    .dse .dse-tag { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; background: var(--dse-info-bg); color: var(--dse-info-text); }
    .dse .dse-sin-dato { color: var(--dse-text-faint); }
    .dse-modal .dse-texto { font-size: 14px; }
    .dse .dse-vacio { text-align: center; padding: 28px 16px; color: var(--dse-text-muted); font-size: 14px; }
    .dse .dse-vacio > i { display: block; font-size: 26px; color: var(--dse-text-faint); margin-bottom: 8px; }
    .dse .dse-vacio .spinner-border { width: 26px; height: 26px; border-width: 3px; color: var(--dse-accent); margin-bottom: 10px; }
    /* Dato de solo lectura: etiqueta pequeña en mayúsculas arriba y valor abajo */
    .dse-modal .dse-lectura { background: var(--dse-muted); border-radius: 10px; padding: 10px 12px; }
    .dse-modal .dse-rlabel { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--dse-text-muted); margin-bottom: 2px; }
    .dse-modal .dse-rvalue { font-size: 14px; font-weight: 600; color: var(--dse-text); }
    .dse .dse-vacio strong { display: block; color: var(--dse-text); font-size: 15px; margin-bottom: 4px; }
    .dse .dse-alerta, .dse-modal .dse-alerta { display: flex; gap: 8px; align-items: flex-start; background: var(--dse-bad-bg); color: var(--dse-bad-text); border-radius: 10px; padding: 10px 12px; font-size: 14px; }
    .dse .dse-btn, .dse-modal .dse-btn { padding: 9px 18px; border-radius: 10px; font-size: 14px; font-weight: 600; border: 1.5px solid transparent; display: inline-flex; align-items: center; gap: 6px; }
    .dse .dse-btn:disabled, .dse-modal .dse-btn:disabled { opacity: .6; }
    .dse .dse-btn.primario, .dse-modal .dse-btn.primario { background: var(--dse-accent); color: var(--dse-on-accent); }
    .dse .dse-btn.secundario, .dse-modal .dse-btn.secundario { background: var(--dse-surface); border-color: var(--dse-border); color: var(--dse-text); }
    .dse-modal .dse-btn.peligro { background: var(--dse-danger); color: var(--dse-on-danger); }
    .dse .dse-btn-menu { width: 32px; height: 32px; border-radius: 999px; border: 1px solid var(--dse-border); background: transparent; color: var(--dse-text-muted); }
    .dse .dse-btn-menu:hover, .dse .dse-btn-menu:focus-visible { border-color: var(--dse-accent); color: var(--dse-accent-strong); outline: none; }
    .dse-menu { position: fixed; z-index: 1060; min-width: 170px; padding: 6px; background: var(--dse-surface); border: 1px solid var(--dse-border); border-radius: 10px; box-shadow: 0 10px 30px var(--dse-shadow), 0 2px 6px var(--dse-shadow-2); }
    .dse-menu button { display: flex; align-items: center; gap: 8px; width: 100%; padding: 8px 10px; border: 0; border-radius: 7px; background: none; color: var(--dse-text); font-size: 14px; text-align: left; }
    .dse-menu button:hover, .dse-menu button:focus-visible { background: var(--dse-muted); outline: none; }
    .dse-menu button.peligro { color: var(--dse-danger); }
    .dse-modal .modal-content { background: var(--dse-surface); color: var(--dse-text); border: 1px solid var(--dse-border); border-radius: 14px; box-shadow: 0 10px 30px var(--dse-shadow), 0 2px 6px var(--dse-shadow-2); }
    .dse-modal .modal-header { border-bottom: 0; padding: 18px 22px; }
    .dse-modal .modal-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 12px; margin: 0; }
    .dse-modal .modal-body { padding: 4px 22px 22px; display: flex; flex-direction: column; gap: 14px; }
    .dark .dse-modal .btn-close { filter: invert(1) grayscale(100%) brightness(200%); }
    .dse-modal .dse-error:empty { display: none; }
    .dse-modal .modal-footer { border-top: 1px solid var(--dse-muted); padding: 14px 22px; gap: 10px; }
    .dse-modal .dse-icono { width: 34px; height: 34px; border-radius: 999px; background: var(--dse-accent-soft); color: var(--dse-accent-strong); display: inline-flex; align-items: center; justify-content: center; flex: none; }
    .dse-modal .dse-icono.peligro { background: var(--dse-bad-bg); color: var(--dse-danger); }
    .dse-modal .dse-texto-ayuda { font-size: 12px; color: var(--dse-text-muted); margin-top: 6px; }
    .dse-modal .dse-minutos-campo { position: relative; }
    .dse-modal .dse-minutos-campo .form-control { padding-right: 52px; border-color: var(--dse-accent); font-weight: 600; }
    .dse-modal .dse-minutos-campo span { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); font-size: 13px; color: var(--dse-text-muted); pointer-events: none; }
    .dse-modal .dse-info { background: var(--dse-accent-soft); color: var(--dse-accent-strong); border-radius: 10px; padding: 12px 14px; font-size: 13px; }
    .dse-modal .dse-resumen { background: var(--dse-bad-bg); color: var(--dse-bad-text); border-radius: 10px; padding: 12px 14px; font-size: 14px; }
  </style>

  <div class="dse" id="dse">
    <div class="mb-4">
      <h1 class="dse-titulo">Duración de sesión</h1>
      <p class="dse-ayuda">Minutos que dura una sesión de clase según el nivel y el turno del grupo. Con ellos se calcula el horario: dos sesiones seguidas duran el doble.</p>
    </div>

    <div class="row g-3 mb-4 align-items-end">
      <div class="col-md-4">
        <label class="dse-label" for="dse-nivel">Nivel</label>
        <select class="form-select" id="dse-nivel">
          <option value="">Todos los niveles</option>
          <?php foreach ($dseNiveles as $nivel): ?>
          <option value="<?= htmlspecialchars($nivel['idNivel']) ?>"><?= htmlspecialchars($nivel['descripcion']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-8 text-md-end">
        <button type="button" class="dse-btn primario" id="dse-nuevo"><i class="bi bi-plus-lg"></i> Nueva duración</button>
      </div>
    </div>

    <div id="dse-alerta-general" class="mb-3"></div>

    <div class="dse-card">
      <div class="table-responsive">
        <table class="dse-tabla">
          <thead>
            <tr>
              <th class="dse-col-nivel">Nivel</th>
              <th>Turno</th>
              <th class="dse-num">Duración</th>
              <th class="dse-num">Grupos</th>
              <th><span class="visually-hidden">Acciones</span></th>
            </tr>
          </thead>
          <tbody id="dse-filas"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Menú de acciones por fila -->
  <div class="dse-menu dse d-none" id="dse-menu" role="menu">
    <button type="button" role="menuitem" data-accion="editar"><i class="bi bi-pencil"></i>Editar</button>
    <button type="button" role="menuitem" data-accion="eliminar" class="peligro"><i class="bi bi-trash"></i>Eliminar</button>
  </div>

  <!-- Nueva / Editar: un solo modal -->
  <div class="modal fade dse-modal" id="dse-modal-form" tabindex="-1" aria-labelledby="dse-titulo-form" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" id="dse-form" novalidate>
        <div class="modal-header">
          <h2 class="modal-title" id="dse-titulo-form"><span class="dse-icono"><i class="bi bi-clock"></i></span><span id="dse-form-titulo">Nueva duración</span></h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <!-- Alta: se eligen nivel y turno -->
          <div class="row g-3" id="dse-llave-captura">
            <div class="col-6">
              <label class="dse-label" for="dse-form-nivel">Nivel</label>
              <select class="form-select" id="dse-form-nivel"></select>
            </div>
            <div class="col-6">
              <label class="dse-label" for="dse-form-turno">Turno</label>
              <select class="form-select" id="dse-form-turno"></select>
            </div>
          </div>
          <!-- Edición: nivel y turno son la llave, se muestran de solo lectura -->
          <div class="d-none" id="dse-llave-lectura">
            <div class="row g-3">
              <div class="col-6"><div class="dse-lectura"><span class="dse-rlabel">Nivel</span><span class="dse-rvalue" id="dse-lectura-nivel"></span></div></div>
              <div class="col-6"><div class="dse-lectura"><span class="dse-rlabel">Turno</span><span class="dse-rvalue" id="dse-lectura-turno"></span></div></div>
            </div>
            <div class="dse-texto-ayuda">El nivel y el turno no se cambian al editar. Para otra combinación, elimina esta y agrega una nueva.</div>
          </div>
          <div>
            <label class="dse-label" for="dse-form-duracion">Duración de una sesión</label>
            <div class="dse-minutos-campo">
              <input class="form-control" id="dse-form-duracion" type="number" min="1" max="300" step="1" inputmode="numeric">
              <span>min</span>
            </div>
            <div class="dse-texto-ayuda">Entre 1 y 300 minutos.</div>
          </div>
          <div class="dse-info" id="dse-form-info"></div>
          <div class="dse-error"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="dse-btn secundario" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="dse-btn primario"><i class="bi bi-check2"></i> Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Confirmación de eliminar -->
  <div class="modal fade dse-modal" id="dse-modal-confirmar" tabindex="-1" aria-labelledby="dse-titulo-confirmar" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title" id="dse-titulo-confirmar"><span class="dse-icono peligro"><i class="bi bi-trash"></i></span>Eliminar duración</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <p class="dse-texto mb-0" id="dse-confirmar-texto"></p>
          <div class="dse-resumen" id="dse-confirmar-resumen"></div>
          <div class="dse-error"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="dse-btn secundario" data-bs-dismiss="modal">Cancelar</button>
          <button type="button" class="dse-btn peligro" id="dse-confirmar-ok"><i class="bi bi-trash"></i> Eliminar</button>
        </div>
      </div>
    </div>
  </div>

  <script>
  (function () {
    'use strict';

    var API = <?= json_encode($apiUrl, $jsonOpciones) ?>;
    var NIVELES = <?= json_encode($dseNiveles, $jsonOpciones) ?>;
    var TURNOS = <?= json_encode($dseTurnos, $jsonOpciones) ?>;

    // form guarda lo capturado en el modal en cada input (F34)
    var estado = { filas: [], cargado: false, pedido: 0, menuFila: null, editando: null, borrando: null, form: { idNivel: '', idTurno: '', duracion: '' } };

    // Los modales y el menú van al body para que el layout no los recorte
    $('#dse-modal-form, #dse-modal-confirmar, #dse-menu').appendTo('body');
    var modalForm = new bootstrap.Modal('#dse-modal-form');
    var modalConfirmar = new bootstrap.Modal('#dse-modal-confirmar');

    // ---------- Utilidades ----------

    function escapar(texto) {
      return String(texto === null || texto === undefined ? '' : texto)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function alerta(mensaje) {
      return '<div class="dse-alerta" role="alert"><i class="bi bi-exclamation-circle"></i><span>' + escapar(mensaje) + '</span></div>';
    }

    // Estado vacío o de espera: ícono (o spinner si está cargando) + título + texto de apoyo
    function vacio(titulo, texto, icono) {
      var senal = icono === 'cargando'
        ? '<span class="spinner-border d-inline-block" role="status" aria-hidden="true"></span>'
        : '<i class="bi ' + (icono || 'bi-clock-history') + '" aria-hidden="true"></i>';
      return '<div class="dse-vacio">' + senal + '<strong>' + escapar(titulo) + '</strong>' + escapar(texto || '') + '</div>';
    }

    function filaUnica(contenido) {
      return '<tr><td colspan="5">' + contenido + '</td></tr>';
    }

    function nombreNivel(id) {
      var n = NIVELES.find(function (x) { return String(x.idNivel) === String(id); });
      return n ? n.descripcion : '';
    }

    function nombreTurno(id) {
      var t = TURNOS.find(function (x) { return String(x.idTurno) === String(id); });
      return t ? t.descripcion : '';
    }

    function textoGrupos(n) {
      return n === 1 ? '1 grupo' : n + ' grupos';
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

    // Se cargan todas las duraciones: el modal necesita saber qué combinaciones ya existen
    function cargar() {
      var pedido = ++estado.pedido;
      $('#dse-filas').html(filaUnica(vacio('Cargando…', 'Consultando las duraciones configuradas.', 'cargando')));
      api('GET', '/duracionsesion').done(function (r) {
        if (pedido !== estado.pedido) return;
        estado.filas = r.duraciones || [];
        estado.cargado = true;
        pintar();
      }).fail(function (mensaje, xhr) {
        if (pedido !== estado.pedido) return;
        // Un 404 de lista es lista vacía (F30)
        if (xhr && xhr.status === 404) {
          estado.filas = [];
          estado.cargado = true;
          return pintar();
        }
        $('#dse-filas').html(filaUnica(alerta('No se pudo cargar la lista. ' + mensaje)));
      });
    }

    function pintar() {
      var nivel = $('#dse-nivel').val();
      // Con un nivel elegido, su columna sobra (F15)
      $('.dse-col-nivel').toggleClass('d-none', !!nivel);

      var filas = estado.filas.filter(function (f) { return !nivel || String(f.idNivel) === nivel; });

      if (!filas.length) {
        $('#dse-filas').html(filaUnica(nivel
          ? vacio('Sin duraciones para ' + nombreNivel(nivel), 'Agrega una con Nueva duración; sin ella no se puede generar el horario de sus grupos.')
          : vacio('Sin duraciones configuradas', 'Agrega la primera con Nueva duración.')));
        return;
      }

      $('#dse-filas').html(filas.map(function (f) {
        var clave = f.idNivel + '-' + f.idTurno;
        return '<tr data-clave="' + escapar(clave) + '">'
          + (nivel ? '' : '<td class="fw-semibold">' + escapar(f.nivel || nombreNivel(f.idNivel)) + '</td>')
          + '<td>' + escapar(f.turno || nombreTurno(f.idTurno)) + '</td>'
          + '<td class="dse-num"><span class="dse-minutos">' + escapar(f.duracion) + '<small>min</small></span></td>'
          + '<td class="dse-num">' + (Number(f.grupos) > 0 ? '<span class="dse-tag">' + escapar(textoGrupos(Number(f.grupos))) + '</span>' : '<span class="dse-sin-dato" aria-label="Sin grupos">—</span>') + '</td>'
          + '<td class="text-end"><button type="button" class="dse-btn-menu" aria-haspopup="menu" aria-label="Acciones de ' + escapar((f.nivel || '') + ' ' + (f.turno || '')) + '"><i class="bi bi-three-dots-vertical"></i></button></td>'
          + '</tr>';
      }).join(''));
    }

    function buscaFila(clave) {
      return estado.filas.find(function (f) { return (f.idNivel + '-' + f.idTurno) === clave; });
    }

    function existe(idNivel, idTurno) {
      return estado.filas.some(function (f) { return String(f.idNivel) === String(idNivel) && String(f.idTurno) === String(idTurno); });
    }

    // ---------- Menú por fila ----------

    function cerrarMenu() {
      $('#dse-menu').addClass('d-none');
    }

    $('#dse-filas').on('click', '.dse-btn-menu', function (e) {
      e.stopPropagation();
      var $menu = $('#dse-menu');
      estado.menuFila = buscaFila(String($(this).closest('tr').data('clave')));
      $menu.removeClass('d-none');
      // Posición fija junto al botón, sin salirse de la pantalla
      var caja = this.getBoundingClientRect();
      $menu.css({
        top: Math.max(8, Math.min(caja.bottom + 4, window.innerHeight - $menu.outerHeight() - 8)),
        left: Math.max(8, Math.min(caja.right - $menu.outerWidth(), window.innerWidth - $menu.outerWidth() - 8))
      });
      $menu.find('button').first().trigger('focus');
    });

    $(document).on('click', function (e) {
      if (!$(e.target).closest('#dse-menu').length) cerrarMenu();
    });
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape') cerrarMenu();
    });
    $(window).on('resize', cerrarMenu);
    window.addEventListener('scroll', cerrarMenu, true);

    $('#dse-menu').on('click', 'button', function () {
      var fila = estado.menuFila;
      cerrarMenu();
      if (!fila) return;
      if ($(this).data('accion') === 'editar') abrirForm(fila);
      else abrirEliminar(fila);
    });

    // ---------- Nueva / Editar (mismo modal) ----------

    function opcionesNivel() {
      if (!NIVELES.length) return '<option value="">No se pudo cargar el catálogo de niveles</option>';
      return '<option value="">Selecciona un nivel</option>' + NIVELES.map(function (n) {
        return '<option value="' + escapar(n.idNivel) + '">' + escapar(n.descripcion) + '</option>';
      }).join('');
    }

    // Los turnos ya configurados para el nivel se muestran deshabilitados
    function opcionesTurno(idNivel, editando) {
      if (!TURNOS.length) return '<option value="">No se pudo cargar el catálogo de turnos</option>';
      if (!idNivel) return '<option value="">Primero elige el nivel</option>';
      return '<option value="">Selecciona un turno</option>' + TURNOS.map(function (t) {
        var ocupado = !editando && existe(idNivel, t.idTurno);
        return '<option value="' + escapar(t.idTurno) + '"' + (ocupado ? ' disabled' : '') + '>'
          + escapar(t.descripcion) + (ocupado ? ' (ya configurado)' : '') + '</option>';
      }).join('');
    }

    function pintarForm() {
      var f = estado.form, editando = !!estado.editando;
      // Al editar, nivel y turno son la llave: datos de solo lectura en vez de selects deshabilitados
      $('#dse-llave-captura').toggleClass('d-none', editando);
      $('#dse-llave-lectura').toggleClass('d-none', !editando);
      if (editando) {
        $('#dse-lectura-nivel').text(estado.editando.nivel || nombreNivel(f.idNivel));
        $('#dse-lectura-turno').text(estado.editando.turno || nombreTurno(f.idTurno));
      } else {
        $('#dse-form-nivel').html(opcionesNivel()).val(String(f.idNivel)).prop('disabled', !NIVELES.length);
        // Turno depende del nivel (F17)
        $('#dse-form-turno').html(opcionesTurno(f.idNivel, false)).val(String(f.idTurno)).prop('disabled', !f.idNivel || !TURNOS.length);
        if ($('#dse-form-turno').val() === null) $('#dse-form-turno').val('');
      }
      $('#dse-form-duracion').val(f.duracion);
      pintarInfo();
    }

    function pintarInfo() {
      var minutos = parseInt(estado.form.duracion, 10);
      var html = minutos > 0
        ? 'Una sesión dura <strong>' + minutos + ' min</strong>; dos sesiones seguidas, <strong>' + (minutos * 2) + ' min</strong>.'
        : 'Captura los minutos de una sesión. Las sesiones seguidas multiplican la duración.';
      if (estado.editando && Number(estado.editando.grupos) > 0) {
        html += '<br>Aplica a ' + escapar(textoGrupos(Number(estado.editando.grupos))) + ' de este nivel y turno al generar su horario; los horarios ya generados no cambian.';
      }
      $('#dse-form-info').html(html);
    }

    function abrirForm(fila) {
      estado.editando = fila || null;
      var nivelFiltro = $('#dse-nivel').val();
      estado.form = fila
        ? { idNivel: String(fila.idNivel), idTurno: String(fila.idTurno), duracion: String(fila.duracion) }
        : { idNivel: nivelFiltro || '', idTurno: '', duracion: '' };
      $('#dse-form-titulo').text(fila ? 'Editar duración' : 'Nueva duración');
      $('#dse-form .dse-error').empty();
      pintarForm();
      modalForm.show();
    }

    $('#dse-modal-form').on('shown.bs.modal', function () {
      var campo = estado.editando ? '#dse-form-duracion' : (estado.form.idNivel ? '#dse-form-turno' : '#dse-form-nivel');
      $(campo).trigger('focus');
    });

    $('#dse-nuevo').on('click', function () {
      if (!estado.cargado) {
        $('#dse-alerta-general').html(alerta('Espera a que cargue la lista para agregar una duración.'));
        return;
      }
      $('#dse-alerta-general').empty();
      abrirForm(null);
    });

    $('#dse-form-nivel').on('change', function () {
      estado.form.idNivel = $(this).val();
      estado.form.idTurno = '';
      pintarForm();
    });
    $('#dse-form-turno').on('change', function () {
      estado.form.idTurno = $(this).val();
    });
    $('#dse-form-duracion').on('input', function () {
      estado.form.duracion = $(this).val();
      pintarInfo();
    });

    $('#dse-form').on('submit', function (e) {
      e.preventDefault();
      var $error = $(this).find('.dse-error').empty();
      var f = estado.form, minutos = Number(f.duracion);

      // El front ayuda con lo obvio; la API valida todo (B15)
      if (!estado.editando && !f.idNivel) return $error.html(alerta('Selecciona el nivel.'));
      if (!estado.editando && !f.idTurno) return $error.html(alerta('Selecciona el turno.'));
      if (f.duracion === '' || !Number.isInteger(minutos)) return $error.html(alerta('Captura la duración en minutos, sin decimales.'));
      if (minutos < 1 || minutos > 300) return $error.html(alerta('La duración debe estar entre 1 y 300 minutos.'));

      var peticion = estado.editando
        ? api('PUT', '/duracionsesion/' + encodeURIComponent(estado.editando.idNivel) + '/' + encodeURIComponent(estado.editando.idTurno), { duracion: minutos })
        : api('POST', '/duracionsesion/create', { idNivel: Number(f.idNivel), idTurno: Number(f.idTurno), duracion: minutos });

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

    function abrirEliminar(fila) {
      estado.borrando = fila;
      var grupos = Number(fila.grupos) || 0;
      $('#dse-confirmar-texto').text('Se eliminará la duración de ' + fila.nivel + ', turno ' + fila.turno + ' (' + fila.duracion + ' min).');
      $('#dse-confirmar-resumen').text(
        (grupos > 0
          ? 'Los ' + textoGrupos(grupos) + ' de este nivel y turno no podrán generar su horario hasta que se configure otra vez. '
          : 'Ningún grupo usa esta combinación todavía. ')
        + 'Los horarios ya generados no cambian. Esta acción no se puede deshacer.');
      $('#dse-modal-confirmar .dse-error').empty();
      modalConfirmar.show();
    }

    $('#dse-confirmar-ok').on('click', function () {
      var fila = estado.borrando;
      if (!fila) return;
      var $boton = $(this).prop('disabled', true);
      api('DELETE', '/duracionsesion/' + encodeURIComponent(fila.idNivel) + '/' + encodeURIComponent(fila.idTurno)).done(function () {
        modalConfirmar.hide();
        cargar();
      }).fail(function (mensaje) {
        $('#dse-modal-confirmar .dse-error').html(alerta(mensaje));
      }).always(function () {
        $boton.prop('disabled', false);
      });
    });

    // ---------- Inicio ----------

    // Catálogos vacíos: la pantalla sigue y dice qué falta (F37)
    var faltan = [];
    if (!NIVELES.length) faltan.push('niveles');
    if (!TURNOS.length) faltan.push('turnos');
    if (faltan.length) {
      $('#dse-alerta-general').html(alerta('No se pudo cargar el catálogo de ' + faltan.join(' y ') + '. Puedes consultar las duraciones, pero no agregar nuevas.'));
      $('#dse-nuevo').prop('disabled', true);
    }

    $('#dse-nivel').on('change', pintar);
    cargar();
  })();
  </script>
</body>
