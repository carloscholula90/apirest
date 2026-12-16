<?php
// Llamar al CRUD/UTILS
include 'crud/utils.php';
// Llamar al CRUD/GET
include 'crud/get.php';

// Dirección de apirest; en otro servidor se cambia con la variable de entorno SIAWEB_API_URL
$apiUrl = rtrim(getenv('SIAWEB_API_URL') ?: 'https://api.pruebas.siaweb.com.mx/api', '/');

$jsonOpciones = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<body>
  <style>
    /* Sistema de diseño SIAWEB; todo vive bajo .clg para no tocar otras secciones */
    .clg, .clg-modal {
      --clg-surface: #ffffff; --clg-muted: #edf1ed; --clg-border: #dfe5df;
      --clg-text: #1b221c; --clg-text-muted: #5c665d; --clg-text-faint: #8d968e;
      --clg-accent: #1c7a3d; --clg-accent-strong: #146130; --clg-accent-soft: #e2f4e9;
      --clg-bad-bg: #fbe7e4; --clg-bad-text: #a23b2e;
      --clg-info-bg: #e2eef8; --clg-info-text: #2f6a95;
      --clg-danger: #c0392b; --clg-on-accent: #ffffff; --clg-on-danger: #ffffff;
      --clg-shadow: rgba(20, 30, 20, .10); --clg-shadow-2: rgba(20, 30, 20, .06);
      /* Fondo de la vista previa: blanco fijo porque los logotipos son para impresión */
      --clg-papel: #ffffff;
      color: var(--clg-text);
    }
    .dark .clg, .dark .clg-modal {
      --clg-surface: #1c211e; --clg-muted: #252b27; --clg-border: #343c36;
      --clg-text: #e8ece8; --clg-text-muted: #9aa79c; --clg-text-faint: #6c766d;
      --clg-accent: #3fbf70; --clg-accent-strong: #57d184; --clg-accent-soft: #1c3226;
      --clg-bad-bg: #3a221d; --clg-bad-text: #f0a08f;
      --clg-info-bg: #1c2b36; --clg-info-text: #8fc3eb;
      --clg-danger: #c0392b; --clg-on-accent: #0f1a12; --clg-on-danger: #ffffff;
      --clg-shadow: rgba(0, 0, 0, .45); --clg-shadow-2: rgba(0, 0, 0, .3);
      --clg-papel: #ffffff;
    }
    .clg .clg-label, .clg-modal .clg-label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: var(--clg-text); }
    .clg .form-control, .clg-modal .form-control {
      border: 1.5px solid var(--clg-border); border-radius: 10px; background-color: var(--clg-surface); color: var(--clg-text); padding: 10px 12px; font-size: 14px;
    }
    .clg .form-control:focus, .clg-modal .form-control:focus { border-color: var(--clg-accent); box-shadow: 0 0 0 3px var(--clg-accent-soft); }
    .clg .form-control::placeholder, .clg-modal .form-control::placeholder { color: var(--clg-text-faint); }
    .clg .clg-buscar { position: relative; }
    .clg .clg-buscar .form-control { padding-right: 38px; }
    .clg .clg-buscar i { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); color: var(--clg-text-faint); pointer-events: none; }
    /* Segmentado: una sola opción activa */
    .clg .clg-segmentado { display: inline-flex; padding: 3px; border: 1.5px solid var(--clg-border); border-radius: 10px; background: var(--clg-surface); }
    .clg .clg-segmentado button { border: 0; background: none; color: var(--clg-text-muted); font-size: 14px; font-weight: 600; padding: 7px 14px; border-radius: 8px; }
    .clg .clg-segmentado button.on { background: var(--clg-accent-soft); color: var(--clg-accent-strong); }
    .clg .clg-segmentado button:focus-visible { outline: 2px solid var(--clg-accent); }
    .clg .clg-card { background: var(--clg-surface); border: 1px solid var(--clg-border); border-radius: 14px; box-shadow: 0 10px 30px var(--clg-shadow), 0 2px 6px var(--clg-shadow-2); padding: 18px; }
    .clg .clg-tabla { width: 100%; font-size: 14px; color: var(--clg-text); margin: 0; border-collapse: separate; border-spacing: 0; }
    .clg .clg-tabla thead th { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--clg-text-muted); background: var(--clg-muted); padding: 10px 12px; white-space: nowrap; }
    .clg .clg-tabla thead th:first-child { border-radius: 10px 0 0 10px; }
    .clg .clg-tabla thead th:last-child { border-radius: 0 10px 10px 0; }
    .clg .clg-tabla td { padding: 10px 12px; border-top: 1px solid var(--clg-muted); vertical-align: middle; background: transparent; color: var(--clg-text); }
    .clg .clg-tabla tbody tr:first-child td { border-top: 0; }
    .clg .clg-tabla tr.inactivo .clg-nombre, .clg .clg-tabla tr.inactivo .clg-miniatura { opacity: .55; }
    .clg .clg-num { text-align: right; font-variant-numeric: tabular-nums; }
    .clg .clg-archivo { font-size: 12px; color: var(--clg-text-muted); font-family: ui-monospace, SFMono-Regular, Consolas, monospace; }
    .clg .clg-tag { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; background: var(--clg-info-bg); color: var(--clg-info-text); white-space: nowrap; }
    .clg .clg-tag.bien { background: var(--clg-accent-soft); color: var(--clg-accent-strong); }
    .clg .clg-tag.mal { background: var(--clg-bad-bg); color: var(--clg-bad-text); }
    .clg .clg-sin-dato { color: var(--clg-text-faint); }
    /* Vista previa sobre papel blanco */
    .clg-miniatura { display: flex; align-items: center; justify-content: center; width: 132px; height: 52px; padding: 4px; border-radius: 6px; border: 1px solid var(--clg-border); background: var(--clg-papel); overflow: hidden; }
    .clg-miniatura img { max-width: 100%; max-height: 100%; object-fit: contain; }
    .clg-miniatura.sin-imagen { background: var(--clg-muted); color: var(--clg-text-muted); font-size: 12px; text-align: center; }
    .clg-modal .clg-miniatura { width: 100%; height: 120px; padding: 8px; }
    .clg .clg-vacio { text-align: center; padding: 28px 16px; color: var(--clg-text-muted); font-size: 14px; }
    .clg .clg-vacio > i { display: block; font-size: 26px; color: var(--clg-text-faint); margin-bottom: 8px; }
    .clg .clg-vacio .spinner-border { width: 26px; height: 26px; border-width: 3px; color: var(--clg-accent); margin-bottom: 10px; }
    .clg .clg-vacio strong { display: block; color: var(--clg-text); font-size: 15px; margin-bottom: 4px; }
    .clg .clg-alerta, .clg-modal .clg-alerta { display: flex; gap: 8px; align-items: flex-start; background: var(--clg-bad-bg); color: var(--clg-bad-text); border-radius: 10px; padding: 10px 12px; font-size: 14px; }
    .clg .clg-btn, .clg-modal .clg-btn { padding: 9px 18px; border-radius: 10px; font-size: 14px; font-weight: 600; border: 1.5px solid transparent; display: inline-flex; align-items: center; gap: 6px; }
    .clg .clg-btn:disabled, .clg-modal .clg-btn:disabled { opacity: .6; }
    .clg .clg-btn.primario, .clg-modal .clg-btn.primario { background: var(--clg-accent); color: var(--clg-on-accent); }
    .clg .clg-btn.secundario, .clg-modal .clg-btn.secundario { background: var(--clg-surface); border-color: var(--clg-border); color: var(--clg-text); }
    .clg-modal .clg-btn.peligro { background: var(--clg-danger); color: var(--clg-on-danger); }
    .clg .clg-btn-menu { width: 32px; height: 32px; border-radius: 999px; border: 1px solid var(--clg-border); background: transparent; color: var(--clg-text-muted); }
    .clg .clg-btn-menu:hover, .clg .clg-btn-menu:focus-visible { border-color: var(--clg-accent); color: var(--clg-accent-strong); outline: none; }
    .clg-menu { position: fixed; z-index: 1060; min-width: 190px; padding: 6px; background: var(--clg-surface); border: 1px solid var(--clg-border); border-radius: 10px; box-shadow: 0 10px 30px var(--clg-shadow), 0 2px 6px var(--clg-shadow-2); }
    .clg-menu button { display: flex; align-items: center; gap: 8px; width: 100%; padding: 8px 10px; border: 0; border-radius: 7px; background: none; color: var(--clg-text); font-size: 14px; text-align: left; }
    .clg-menu button:hover, .clg-menu button:focus-visible { background: var(--clg-muted); outline: none; }
    .clg-menu button.peligro { color: var(--clg-danger); }
    .clg-modal .modal-content { background: var(--clg-surface); color: var(--clg-text); border: 1px solid var(--clg-border); border-radius: 14px; box-shadow: 0 10px 30px var(--clg-shadow), 0 2px 6px var(--clg-shadow-2); }
    .clg-modal .modal-header { border-bottom: 0; padding: 18px 22px; }
    .clg-modal .modal-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 12px; margin: 0; }
    .clg-modal .modal-body { padding: 4px 22px 22px; display: flex; flex-direction: column; gap: 14px; }
    .dark .clg-modal .btn-close { filter: invert(1) grayscale(100%) brightness(200%); }
    .clg-modal .clg-error:empty { display: none; }
    .clg-modal .modal-footer { border-top: 1px solid var(--clg-muted); padding: 14px 22px; gap: 10px; }
    .clg-modal .clg-icono { width: 34px; height: 34px; border-radius: 999px; background: var(--clg-accent-soft); color: var(--clg-accent-strong); display: inline-flex; align-items: center; justify-content: center; flex: none; }
    .clg-modal .clg-icono.peligro { background: var(--clg-bad-bg); color: var(--clg-danger); }
    .clg-modal .clg-texto { font-size: 14px; }
    .clg-modal .clg-texto-ayuda { font-size: 12px; color: var(--clg-text-muted); margin-top: 6px; }
    .clg-modal .clg-info { background: var(--clg-accent-soft); color: var(--clg-accent-strong); border-radius: 10px; padding: 12px 14px; font-size: 13px; }
    .clg-modal .clg-info:empty { display: none; }
    .clg-modal .clg-resumen { background: var(--clg-bad-bg); color: var(--clg-bad-text); border-radius: 10px; padding: 12px 14px; font-size: 14px; }
    .clg-modal .form-check-input { width: 2.4em; height: 1.3em; border: 1.5px solid var(--clg-border); background-color: var(--clg-muted); cursor: pointer; }
    .clg-modal .form-check-input:checked { background-color: var(--clg-accent); border-color: var(--clg-accent); }
    .clg-modal .form-check-input:focus { box-shadow: 0 0 0 3px var(--clg-accent-soft); border-color: var(--clg-accent); }
    .clg-modal .form-check-label { font-size: 14px; font-weight: 600; padding-left: 6px; cursor: pointer; }
  </style>

  <div class="clg" id="clg">
    <div class="row g-3 mb-4 align-items-end">
      <div class="col-md-auto">
        <span class="clg-label" id="clg-estado-label">Estado</span>
        <div class="clg-segmentado" id="clg-estado" role="radiogroup" aria-labelledby="clg-estado-label">
          <button type="button" role="radio" data-estado="" aria-checked="false">Todos</button>
          <button type="button" role="radio" data-estado="1" class="on" aria-checked="true">Activos</button>
          <button type="button" role="radio" data-estado="0" aria-checked="false">Inactivos</button>
        </div>
      </div>
      <div class="col-md-4">
        <label class="clg-label" for="clg-buscar">Buscar</label>
        <div class="clg-buscar">
          <input class="form-control" id="clg-buscar" type="search" placeholder="Nombre o archivo" autocomplete="off">
          <i class="bi bi-search" aria-hidden="true"></i>
        </div>
      </div>
      <div class="col-md text-md-end">
        <button type="button" class="clg-btn primario" id="clg-nuevo"><i class="bi bi-plus-lg"></i> Nuevo logotipo</button>
      </div>
    </div>

    <div id="clg-alerta-general" class="mb-3"></div>

    <div class="clg-card">
      <div class="table-responsive">
        <table class="clg-tabla">
          <thead>
            <tr>
              <th>Vista previa</th>
              <th>Nombre</th>
              <th>Archivo</th>
              <th class="clg-num">Grupos</th>
              <th class="clg-col-estado">Estado</th>
              <th><span class="visually-hidden">Acciones</span></th>
            </tr>
          </thead>
          <tbody id="clg-filas"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Menú de acciones por fila -->
  <div class="clg-menu clg d-none" id="clg-menu" role="menu">
    <button type="button" role="menuitem" data-accion="editar"><i class="bi bi-pencil"></i>Editar</button>
    <button type="button" role="menuitem" data-accion="activo"><i class="bi bi-toggle-on"></i><span id="clg-menu-activo">Desactivar</span></button>
    <button type="button" role="menuitem" data-accion="eliminar" class="peligro"><i class="bi bi-trash"></i>Eliminar</button>
  </div>

  <!-- Nuevo / Editar: un solo modal -->
  <div class="modal fade clg-modal" id="clg-modal-form" tabindex="-1" aria-labelledby="clg-titulo-form" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" id="clg-form" novalidate>
        <div class="modal-header">
          <h2 class="modal-title" id="clg-titulo-form"><span class="clg-icono"><i class="bi bi-image"></i></span><span id="clg-form-titulo">Nuevo logotipo</span></h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <div>
            <label class="clg-label" for="clg-form-descripcion">Nombre</label>
            <input class="form-control" id="clg-form-descripcion" type="text" maxlength="100" autocomplete="off" placeholder="Ej. LOGOTIPO SEP 2027">
          </div>
          <div>
            <label class="clg-label" for="clg-form-imagen" id="clg-form-imagen-label">Imagen</label>
            <input class="form-control" id="clg-form-imagen" type="file" accept="image/png,image/jpeg">
            <div class="clg-texto-ayuda" id="clg-form-imagen-ayuda">PNG o JPG de hasta 2 MB. Se imprime sobre fondo blanco.</div>
          </div>
          <div id="clg-form-vista"></div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="clg-form-activo">
            <label class="form-check-label" for="clg-form-activo">Activo: se puede elegir en Oferta de asignaturas</label>
          </div>
          <div class="clg-info" id="clg-form-info"></div>
          <div class="clg-error"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="clg-btn secundario" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="clg-btn primario"><i class="bi bi-check2"></i> Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Confirmación de eliminar -->
  <div class="modal fade clg-modal" id="clg-modal-confirmar" tabindex="-1" aria-labelledby="clg-titulo-confirmar" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title" id="clg-titulo-confirmar"><span class="clg-icono peligro"><i class="bi bi-trash"></i></span>Eliminar logotipo</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <p class="clg-texto mb-0" id="clg-confirmar-texto"></p>
          <div class="clg-resumen" id="clg-confirmar-resumen"></div>
          <div class="clg-error"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="clg-btn secundario" data-bs-dismiss="modal">Cancelar</button>
          <button type="button" class="clg-btn peligro" id="clg-confirmar-ok"><i class="bi bi-trash"></i> Eliminar</button>
        </div>
      </div>
    </div>
  </div>

  <script>
  (function () {
    'use strict';

    var API = <?= json_encode($apiUrl, $jsonOpciones) ?>;
    // Logotipos anteriores al catálogo: su imagen sigue en /secciones/img/logos hasta que se suba a la API
    var RUTA_LOGOS = 'img/logos/';
    var MAX_BYTES = 2 * 1024 * 1024;

    // form guarda lo capturado en el modal en cada input (F34)
    var estado = {
      filas: [], cargado: false, pedido: 0, filtro: '1', texto: '',
      menuFila: null, editando: null, borrando: null,
      form: { descripcion: '', activo: true, imagen: null, vistaUrl: null }
    };

    // Los modales y el menú van al body para que el layout no los recorte
    $('#clg-modal-form, #clg-modal-confirmar, #clg-menu').appendTo('body');
    var modalForm = new bootstrap.Modal('#clg-modal-form');
    var modalConfirmar = new bootstrap.Modal('#clg-modal-confirmar');

    // ---------- Utilidades ----------

    function escapar(texto) {
      return String(texto === null || texto === undefined ? '' : texto)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function alerta(mensaje) {
      return '<div class="clg-alerta" role="alert"><i class="bi bi-exclamation-circle"></i><span>' + escapar(mensaje) + '</span></div>';
    }

    function vacio(titulo, texto, icono) {
      var senal = icono === 'cargando'
        ? '<span class="spinner-border d-inline-block" role="status" aria-hidden="true"></span>'
        : '<i class="bi ' + (icono || 'bi-images') + '" aria-hidden="true"></i>';
      return '<div class="clg-vacio">' + senal + '<strong>' + escapar(titulo) + '</strong>' + escapar(texto || '') + '</div>';
    }

    function filaUnica(contenido) {
      return '<tr><td colspan="6">' + contenido + '</td></tr>';
    }

    function textoGrupos(n) {
      return n === 1 ? '1 grupo' : n + ' grupos';
    }

    // Imagen servida por la API; si aún no se sube, la de /secciones/img/logos
    function urlImagen(logo) {
      if (logo.tieneImagen) {
        return API + '/logotipos/imagen/' + encodeURIComponent(logo.archivo) + '?v=' + encodeURIComponent(logo.fechaModificacion || logo.fechaAlta || '');
      }
      return RUTA_LOGOS + encodeURIComponent(logo.archivo);
    }

    function miniatura(url, alt) {
      if (!url) return '<span class="clg-miniatura sin-imagen">Sin imagen</span>';
      return '<span class="clg-miniatura"><img src="' + escapar(url) + '" alt="' + escapar(alt) + '" loading="lazy"'
        + ' onerror="this.parentNode.classList.add(\'sin-imagen\');this.parentNode.textContent=\'Sin vista previa\'"></span>';
    }

    // Llamada a apirest; con FormData manda multipart (imágenes), si no, JSON. Rechaza con un mensaje legible
    function api(metodo, ruta, datos) {
      var diferido = $.Deferred();
      var esArchivo = datos instanceof FormData;
      $.ajax({
        url: API + ruta,
        type: metodo,
        dataType: 'json',
        processData: !esArchivo,
        contentType: esArchivo ? false : (datos ? 'application/json' : undefined),
        data: esArchivo ? datos : (datos ? JSON.stringify(datos) : undefined)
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
          || (xhr.status === 0 ? 'No hay conexión con la API.' : xhr.status === 413 ? 'La imagen pesa demasiado para el servidor.' : 'Ocurrió un error inesperado (' + xhr.status + ').');
        diferido.reject(mensaje, xhr);
      });
      return diferido.promise();
    }

    // ---------- Carga y pintado ----------

    // Se cargan todos: el filtro de estado y la búsqueda se aplican en pantalla
    function cargar() {
      var pedido = ++estado.pedido;
      $('#clg-filas').html(filaUnica(vacio('Cargando…', 'Consultando el catálogo de logotipos.', 'cargando')));
      api('GET', '/logotipos').done(function (r) {
        if (pedido !== estado.pedido) return;
        estado.filas = r.logotipos || [];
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
        $('#clg-filas').html(filaUnica(alerta('No se pudo cargar el catálogo. ' + mensaje)));
      });
    }

    function visibles() {
      var texto = estado.texto.toUpperCase();
      return estado.filas.filter(function (f) {
        if (estado.filtro !== '' && String(f.activo) !== estado.filtro) return false;
        return !texto || String(f.descripcion).toUpperCase().indexOf(texto) >= 0 || String(f.archivo).toUpperCase().indexOf(texto) >= 0;
      });
    }

    function pintar() {
      // Con un estado elegido, su columna sobra (F15)
      $('.clg-col-estado').toggleClass('d-none', estado.filtro !== '');
      var filas = visibles();

      if (!filas.length) {
        var html;
        if (!estado.filas.length) html = vacio('Sin logotipos', 'Agrega el primero con Nuevo logotipo.');
        else if (estado.texto) html = vacio('Sin coincidencias', 'Ningún logotipo coincide con "' + estado.texto + '".', 'bi-search');
        else if (estado.filtro === '1') html = vacio('Sin logotipos activos', 'Activa uno desde Inactivos o agrega uno nuevo; sin activos no se puede cambiar el logotipo del acta.');
        else html = vacio('Sin logotipos inactivos', 'Todos los logotipos se pueden elegir en Oferta de asignaturas.');
        $('#clg-filas').html(filaUnica(html));
        return;
      }

      $('#clg-filas').html(filas.map(function (f) {
        var grupos = Number(f.grupos) || 0;
        return '<tr data-id="' + escapar(f.idLogotipo) + '"' + (Number(f.activo) ? '' : ' class="inactivo"') + '>'
          + '<td>' + miniatura(urlImagen(f), f.descripcion) + '</td>'
          + '<td class="fw-semibold clg-nombre">' + escapar(f.descripcion) + '</td>'
          + '<td><span class="clg-archivo">' + escapar(f.archivo) + '</span></td>'
          + '<td class="clg-num">' + (grupos > 0 ? '<span class="clg-tag">' + escapar(textoGrupos(grupos)) + '</span>' : '<span class="clg-sin-dato" aria-label="Sin grupos">—</span>') + '</td>'
          + (estado.filtro === '' ? '<td>' + (Number(f.activo) ? '<span class="clg-tag bien">Activo</span>' : '<span class="clg-tag mal">Inactivo</span>') + '</td>' : '')
          + '<td class="text-end"><button type="button" class="clg-btn-menu" aria-haspopup="menu" aria-label="Acciones de ' + escapar(f.descripcion) + '"><i class="bi bi-three-dots-vertical"></i></button></td>'
          + '</tr>';
      }).join(''));
    }

    function buscaFila(id) {
      return estado.filas.find(function (f) { return String(f.idLogotipo) === String(id); });
    }

    // ---------- Filtros ----------

    $('#clg-estado').on('click', '[data-estado]', function () {
      estado.filtro = String($(this).data('estado'));
      $('#clg-estado [data-estado]').each(function () {
        var on = String($(this).data('estado')) === estado.filtro;
        $(this).toggleClass('on', on).attr('aria-checked', on);
      });
      pintar();
    });

    $('#clg-buscar').on('input', function () {
      estado.texto = $.trim($(this).val());
      pintar();
    });

    // ---------- Menú por fila ----------

    function cerrarMenu() {
      $('#clg-menu').addClass('d-none');
    }

    $('#clg-filas').on('click', '.clg-btn-menu', function (e) {
      e.stopPropagation();
      var $menu = $('#clg-menu');
      estado.menuFila = buscaFila($(this).closest('tr').data('id'));
      if (!estado.menuFila) return;
      $('#clg-menu-activo').text(Number(estado.menuFila.activo) ? 'Desactivar' : 'Activar');
      $menu.find('[data-accion=activo] i').attr('class', 'bi ' + (Number(estado.menuFila.activo) ? 'bi-toggle-off' : 'bi-toggle-on'));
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
      if (!$(e.target).closest('#clg-menu').length) cerrarMenu();
    });
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape') cerrarMenu();
    });
    $(window).on('resize', cerrarMenu);
    window.addEventListener('scroll', cerrarMenu, true);

    $('#clg-menu').on('click', 'button', function () {
      var fila = estado.menuFila, accion = $(this).data('accion');
      cerrarMenu();
      if (!fila) return;
      if (accion === 'editar') abrirForm(fila);
      else if (accion === 'activo') cambiarActivo(fila);
      else abrirEliminar(fila);
    });

    // Activar o desactivar se revierte con otro clic, por eso no pide confirmación
    function cambiarActivo(fila) {
      var $alerta = $('#clg-alerta-general').empty();
      api('PUT', '/logotipos/' + encodeURIComponent(fila.idLogotipo), { activo: Number(fila.activo) ? 0 : 1 }).done(function (r) {
        $.extend(fila, r.logotipo);
        pintar();
      }).fail(function (mensaje) {
        $alerta.html(alerta('No se pudo cambiar el estado de ' + fila.descripcion + '. ' + mensaje));
      });
    }

    // ---------- Nuevo / Editar (mismo modal) ----------

    function soltarVista() {
      if (estado.form.vistaUrl) URL.revokeObjectURL(estado.form.vistaUrl);
      estado.form.vistaUrl = null;
    }

    function pintarVista() {
      var url = estado.form.vistaUrl || (estado.editando ? urlImagen(estado.editando) : null);
      $('#clg-form-vista').html(url ? miniatura(url, estado.form.descripcion || 'Vista previa') : '');
    }

    function pintarInfo() {
      var e = estado.editando, html = '';
      if (e && Number(e.grupos) > 0) {
        html = 'Lo usan ' + escapar(textoGrupos(Number(e.grupos))) + ' en el acta.';
        if (estado.form.imagen) html += ' La nueva imagen se verá en sus actas.';
        if (!estado.form.activo) html += ' Al desactivarlo lo conservan, pero ya no se podrá elegir para otros.';
      } else if (e && !e.tieneImagen) {
        html = 'Su imagen todavía está en /secciones/img/logos. Si subes una nueva, la API la guarda y conserva el nombre del archivo.';
      }
      $('#clg-form-info').html(html);
    }

    function abrirForm(fila) {
      soltarVista();
      estado.editando = fila || null;
      estado.form = { descripcion: fila ? fila.descripcion : '', activo: fila ? !!Number(fila.activo) : true, imagen: null, vistaUrl: null };
      $('#clg-form-titulo').text(fila ? 'Editar logotipo' : 'Nuevo logotipo');
      $('#clg-form-descripcion').val(estado.form.descripcion);
      $('#clg-form-activo').prop('checked', estado.form.activo);
      $('#clg-form-imagen').val('');
      $('#clg-form-imagen-label').text(fila ? 'Cambiar imagen' : 'Imagen');
      $('#clg-form-imagen-ayuda').text(fila
        ? 'Opcional. PNG o JPG de hasta 2 MB; reemplaza la actual sin cambiar el nombre del archivo.'
        : 'PNG o JPG de hasta 2 MB. Se imprime sobre fondo blanco.');
      $('#clg-form .clg-error').empty();
      pintarVista();
      pintarInfo();
      modalForm.show();
    }

    $('#clg-modal-form').on('shown.bs.modal', function () {
      $('#clg-form-descripcion').trigger('focus');
    });
    $('#clg-modal-form').on('hidden.bs.modal', soltarVista);

    $('#clg-nuevo').on('click', function () {
      $('#clg-alerta-general').empty();
      abrirForm(null);
    });

    $('#clg-form-descripcion').on('input', function () {
      estado.form.descripcion = $(this).val();
    });
    $('#clg-form-activo').on('change', function () {
      estado.form.activo = this.checked;
      pintarInfo();
    });
    $('#clg-form-imagen').on('change', function () {
      var $error = $('#clg-form .clg-error').empty();
      var archivo = this.files && this.files[0];
      soltarVista();
      estado.form.imagen = null;
      if (archivo) {
        if (!/^image\/(png|jpeg)$/.test(archivo.type)) {
          $(this).val('');
          $error.html(alerta('La imagen debe ser PNG o JPG.'));
        } else if (archivo.size > MAX_BYTES) {
          $(this).val('');
          $error.html(alerta('La imagen pesa ' + (archivo.size / 1048576).toFixed(1) + ' MB; el máximo es 2 MB.'));
        } else {
          estado.form.imagen = archivo;
          estado.form.vistaUrl = URL.createObjectURL(archivo);
        }
      }
      pintarVista();
      pintarInfo();
    });

    $('#clg-form').on('submit', function (e) {
      e.preventDefault();
      var $error = $(this).find('.clg-error').empty();
      var f = estado.form, editando = estado.editando;
      var descripcion = $.trim(f.descripcion);

      // El front ayuda con lo obvio; la API valida todo (B15)
      if (!descripcion) return $error.html(alerta('Escribe el nombre del logotipo.'));
      if (!editando && !f.imagen) return $error.html(alerta('Elige la imagen del logotipo.'));

      var $boton = $(this).find('[type=submit]').prop('disabled', true);
      var peticion;

      if (editando) {
        // Primero nombre y estado; después, si se eligió, la imagen
        peticion = api('PUT', '/logotipos/' + encodeURIComponent(editando.idLogotipo), { descripcion: descripcion, activo: f.activo ? 1 : 0 })
          .then(function (r) {
            if (!f.imagen) return r;
            var datos = new FormData();
            datos.append('imagen', f.imagen);
            return api('POST', '/logotipos/' + encodeURIComponent(editando.idLogotipo) + '/imagen', datos).then(null, function (mensaje) {
              // El nombre ya quedó guardado: se refleja en la lista y se avisa que faltó la imagen
              cargar();
              return $.Deferred().reject('Se guardó el nombre, pero no la imagen. ' + mensaje).promise();
            });
          });
      } else {
        var datos = new FormData();
        datos.append('descripcion', descripcion);
        datos.append('activo', f.activo ? 1 : 0);
        datos.append('imagen', f.imagen);
        peticion = api('POST', '/logotipos/create', datos);
      }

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
      $('#clg-confirmar-texto').text('Se eliminará el logotipo ' + fila.descripcion + ' (' + fila.archivo + ') junto con su imagen.');
      // La API no deja borrar uno que ya está en actas (F22): se explica y se ofrece desactivarlo
      $('#clg-confirmar-resumen').text(grupos > 0
        ? 'No se puede eliminar: lo usan ' + textoGrupos(grupos) + ' en el acta. Desactívalo desde el menú para que ya no se pueda elegir.'
        : 'Ningún grupo lo usa. Esta acción no se puede deshacer.');
      $('#clg-confirmar-ok').prop('disabled', grupos > 0);
      $('#clg-modal-confirmar .clg-error').empty();
      modalConfirmar.show();
    }

    $('#clg-confirmar-ok').on('click', function () {
      var fila = estado.borrando;
      if (!fila) return;
      var $boton = $(this).prop('disabled', true);
      api('DELETE', '/logotipos/' + encodeURIComponent(fila.idLogotipo)).done(function () {
        modalConfirmar.hide();
        cargar();
      }).fail(function (mensaje) {
        $('#clg-modal-confirmar .clg-error').html(alerta(mensaje));
      }).always(function () {
        $boton.prop('disabled', false);
      });
    });

    // ---------- Inicio ----------

    cargar();
  })();
  </script>
</body>
