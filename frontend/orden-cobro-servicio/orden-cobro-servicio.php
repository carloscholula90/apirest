<?php
// Llamar al CRUD/UTILS
include 'crud/utils.php';
// Llamar al CRUD/GET
include 'crud/get.php';

// Dirección de apirest; en otro servidor se cambia con la variable de entorno SIAWEB_API_URL
$apiUrl = rtrim(getenv('SIAWEB_API_URL') ?: 'https://api.pruebas.siaweb.com.mx/api', '/');

// Catálogos que no cambian mientras se usa la pantalla; si la API falla regresa un arreglo vacío
function ocsCatalogo($endpoint, $clave)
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

// Solo niveles activos: el orden de los niveles dados de baja no se usa
$niveles = array_values(array_filter(ocsCatalogo($apiUrl . '/niveles', 'niveles'), function ($nivel) {
    return (int) ($nivel['activo'] ?? 0) === 1;
}));

$jsonOpciones = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<body>
  <style>
    /* Sistema de diseño SIAWEB; todo vive bajo .ocs para no tocar otras secciones */
    .ocs, .ocs-modal {
      --ocs-surface: #ffffff; --ocs-muted: #edf1ed; --ocs-border: #dfe5df;
      --ocs-text: #1b221c; --ocs-text-muted: #5c665d; --ocs-text-faint: #c4cbc4;
      --ocs-accent: #1c7a3d; --ocs-accent-strong: #146130; --ocs-accent-soft: #e2f4e9; --ocs-accent-soft-text: #1f7a41;
      --ocs-bad-bg: #fbe7e4; --ocs-bad-text: #a23b2e; --ocs-info-bg: #e2eef8; --ocs-info-text: #2f6a95;
      --ocs-muted-btn: #64748b; --ocs-on-accent: #ffffff; --ocs-shadow: rgba(20, 30, 20, .10);
      color: var(--ocs-text);
    }
    .dark .ocs, .dark .ocs-modal {
      --ocs-surface: #1c211e; --ocs-muted: #252b27; --ocs-border: #343c36;
      --ocs-text: #e8ece8; --ocs-text-muted: #9aa79c; --ocs-text-faint: #4a524c;
      --ocs-accent: #3fbf70; --ocs-accent-strong: #57d184; --ocs-accent-soft: #1c3226; --ocs-accent-soft-text: #7fe3a5;
      --ocs-bad-bg: #3a221d; --ocs-bad-text: #f0a08f; --ocs-info-bg: #1c2b36; --ocs-info-text: #8fc3eb;
      --ocs-muted-btn: #525b68; --ocs-on-accent: #0f1a12; --ocs-shadow: rgba(0, 0, 0, .45);
    }
    .ocs { max-width: 760px; }
    .ocs .ocs-h1 { font-size: 23px; font-weight: 700; margin: 0; }
    .ocs .ocs-intro { color: var(--ocs-text-muted); font-size: 15px; margin: 4px 0 20px; }
    .ocs .ocs-label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: var(--ocs-text-muted); }
    .ocs .form-select { border: 1.5px solid var(--ocs-border); border-radius: 10px; background-color: var(--ocs-surface); color: var(--ocs-text); height: 44px; max-width: 280px; }
    .ocs .form-select:focus { border-color: var(--ocs-accent); box-shadow: 0 0 0 3px var(--ocs-accent-soft); }
    /* Sin borde ni sombra: la lista va directo sobre la página */
    .ocs .ocs-card { margin-top: 24px; }
    .ocs .ocs-titulo { font-size: 16px; font-weight: 700; margin: 0 0 4px; }
    .ocs .ocs-ayuda { font-size: 12.5px; color: var(--ocs-text-muted); margin: 0 0 14px; }
    .ocs .ocs-lista { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
    .ocs .ocs-fila { display: flex; align-items: center; gap: 10px; padding: 6px 6px 6px 14px; border-radius: 10px; background: var(--ocs-muted); transition: background .25s; }
    .ocs .ocs-fila.movida { background: var(--ocs-accent-soft); }
    .ocs .ocs-pos { width: 28px; font-weight: 700; color: var(--ocs-accent-soft-text); font-size: 16px; }
    .ocs .ocs-nombre { flex: 1 1 auto; min-width: 0; font-weight: 600; font-size: 15px; }
    .ocs .ocs-flecha { width: 40px; height: 40px; border-radius: 10px; border: 1px solid var(--ocs-border); background: var(--ocs-surface); color: var(--ocs-text); display: inline-flex; align-items: center; justify-content: center; }
    .ocs .ocs-flecha:hover:not(:disabled) { border-color: var(--ocs-accent); color: var(--ocs-accent-strong); }
    .ocs .ocs-flecha:disabled { color: var(--ocs-text-faint); }
    .ocs .ocs-tag { display: inline-block; margin-left: 8px; font-size: 11px; font-weight: 700; letter-spacing: .03em; padding: 2px 8px; border-radius: 999px; background: var(--ocs-info-bg); color: var(--ocs-info-text); vertical-align: 1px; }
    .ocs .ocs-quitar { width: 40px; height: 40px; border-radius: 10px; border: 1px solid transparent; background: transparent; color: var(--ocs-bad-text); display: inline-flex; align-items: center; justify-content: center; }
    .ocs .ocs-quitar:hover { border-color: var(--ocs-bad-bg); background: var(--ocs-bad-bg); }
    .ocs .ocs-agregar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-top: 14px; padding: 12px 14px; border: 1px dashed var(--ocs-border); border-radius: 10px; }
    .ocs .ocs-agregar > div { flex: 1 1 260px; min-width: 0; }
    .ocs .ocs-agregar .form-select { max-width: none; }
    .ocs .ocs-btn.contorno { background: var(--ocs-surface); border-color: var(--ocs-accent); color: var(--ocs-accent-strong); }
    .ocs .ocs-vacio { text-align: center; padding: 28px 16px; color: var(--ocs-text-muted); font-size: 14px; border: 1px dashed var(--ocs-border); border-radius: 10px; }
    .ocs .ocs-vacio strong { display: block; color: var(--ocs-text); font-size: 15px; margin-bottom: 4px; }
    .ocs .ocs-acciones { display: flex; justify-content: flex-end; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--ocs-muted); }
    .ocs .ocs-estado { margin-right: auto; font-size: 14px; font-weight: 600; color: var(--ocs-text-muted); }
    .ocs .ocs-estado.pendiente { color: var(--ocs-bad-text); }
    .ocs .ocs-estado.guardado { color: var(--ocs-accent-strong); }
    .ocs .ocs-alerta, .ocs-modal .ocs-alerta { display: flex; gap: 8px; align-items: flex-start; background: var(--ocs-bad-bg); color: var(--ocs-bad-text); border-radius: 10px; padding: 10px 12px; font-size: 13px; font-weight: 500; margin-top: 14px; }
    .ocs .ocs-btn, .ocs-modal .ocs-btn { height: 44px; padding: 0 20px; border-radius: 10px; font-size: 15px; font-weight: 700; border: 1.5px solid transparent; }
    .ocs .ocs-btn:disabled, .ocs-modal .ocs-btn:disabled { opacity: .5; }
    .ocs .ocs-btn.primario, .ocs-modal .ocs-btn.primario { background: var(--ocs-accent); color: var(--ocs-on-accent); }
    .ocs .ocs-btn.neutro { background: var(--ocs-muted-btn); color: #ffffff; font-weight: 600; }
    .ocs-modal .ocs-btn.secundario { background: var(--ocs-surface); border-color: var(--ocs-border); color: var(--ocs-text); font-weight: 600; }
    .ocs-modal .modal-content { background: var(--ocs-surface); color: var(--ocs-text); border: 1px solid var(--ocs-border); border-radius: 14px; box-shadow: 0 10px 30px var(--ocs-shadow); }
    .ocs-modal .modal-header { border-bottom: 0; padding: 18px 22px; }
    .ocs-modal .modal-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 12px; }
    .ocs-modal .modal-body { padding: 4px 22px 22px; font-size: 14px; }
    .ocs-modal .modal-footer { border-top: 1px solid var(--ocs-muted); padding: 14px 22px; gap: 10px; }
    .ocs-modal .ocs-icono { width: 34px; height: 34px; border-radius: 999px; background: var(--ocs-bad-bg); color: var(--ocs-bad-text); display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
  </style>

  <div class="--container ocs" id="ocs">
    <h1 class="ocs-h1">Orden de cobro por nivel</h1>
    <p class="ocs-intro">Cuando un alumno paga, el importe se aplica a sus servicios en este orden. Agrega, quita o mueve los servicios secuenciales y guarda.</p>

    <label class="ocs-label" for="ocs-nivel">Nivel</label>
    <select class="form-select" id="ocs-nivel">
      <option value="">Selecciona un nivel</option>
      <?php foreach ($niveles as $nivel): ?>
      <option value="<?= htmlspecialchars($nivel['idNivel']) ?>"><?= htmlspecialchars(trim($nivel['descripcion'])) ?></option>
      <?php endforeach; ?>
    </select>

    <div class="ocs-card" id="ocs-card" hidden>
      <h2 class="ocs-titulo">Orden de cobro</h2>
      <p class="ocs-ayuda">El 1 se cobra primero. Los servicios que no aparecen aquí se cobran al final.</p>
      <ol class="ocs-lista" id="ocs-lista" aria-live="polite"></ol>
      <div class="ocs-agregar" id="ocs-agregar" hidden>
        <div>
          <label class="ocs-label" for="ocs-disponible">Agregar servicio</label>
          <select class="form-select" id="ocs-disponible"></select>
          <div class="ocs-ayuda mt-1 mb-0">Solo servicios de cobro secuencial. Se agrega al final del orden.</div>
        </div>
        <button type="button" class="ocs-btn contorno" id="ocs-btn-agregar" disabled><i class="bi bi-plus-lg"></i> Agregar</button>
      </div>
      <div id="ocs-alerta"></div>
      <div class="ocs-acciones">
        <span class="ocs-estado" id="ocs-estado" role="status"></span>
        <button type="button" class="ocs-btn neutro" id="ocs-restablecer" disabled>Restablecer</button>
        <button type="button" class="ocs-btn primario" id="ocs-guardar" disabled>Guardar orden</button>
      </div>
    </div>

    <div id="ocs-alerta-general"></div>
  </div>

  <!-- Confirmación al cambiar de nivel con cambios sin guardar -->
  <div class="modal fade ocs-modal" id="ocs-modal-cambios" tabindex="-1" aria-labelledby="ocs-titulo-cambios" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title" id="ocs-titulo-cambios"><span class="ocs-icono"><i class="bi bi-exclamation-triangle"></i></span>Cambios sin guardar</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <p class="mb-0">Moviste servicios en <strong id="ocs-cambios-nivel"></strong> y no los guardaste. Si cambias de nivel se pierde ese orden.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="ocs-btn secundario" data-bs-dismiss="modal">Seguir editando</button>
          <button type="button" class="ocs-btn primario" id="ocs-cambios-descartar">Descartar y cambiar</button>
        </div>
      </div>
    </div>
  </div>

  <script>
  (function () {
    'use strict';

    var API = <?= json_encode($apiUrl, $jsonOpciones) ?>;

    // guardado: el orden que hay en la base; lista: el que el usuario está armando
    // catalogo: todos los servicios SECUENCIAL que puede llevar el orden (los guardados más los disponibles)
    var estado = { idNivel: '', nivelNombre: '', guardado: [], lista: [], catalogo: [], pedido: 0, mensaje: '', movido: null, nivelPendiente: '' };

    $('#ocs-modal-cambios').appendTo('body');
    var modalCambios = new bootstrap.Modal('#ocs-modal-cambios');

    // ---------- Utilidades ----------

    function escapar(texto) {
      return String(texto === null || texto === undefined ? '' : texto)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function limpio(texto) {
      return $.trim(String(texto === null || texto === undefined ? '' : texto));
    }

    function alerta(mensaje) {
      return '<div class="ocs-alerta" role="alert"><i class="bi bi-exclamation-circle"></i><span>' + escapar(mensaje) + '</span></div>';
    }

    // Los errores que Laravel arma por su cuenta llegan en inglés; se cambian por un texto que diga qué hacer
    function mensajeServidor(status, mensaje) {
      mensaje = limpio(mensaje || '');
      if (status >= 500 || /^Server Error$/i.test(mensaje)) {
        return 'Ocurrió un error en el servidor (' + status + '). Intenta de nuevo; si continúa, avisa a sistemas.';
      }
      if (/^The route .* could not be found\.?$/i.test(mensaje) || /method is not supported/i.test(mensaje)) {
        return 'La API no tiene esta función en el servidor; puede faltar subir la versión más reciente (' + status + ').';
      }
      if (status === 401 || status === 403) {
        return 'No tienes permiso para esta acción o tu sesión terminó.';
      }
      return mensaje;
    }

    // Llamada a apirest con jQuery; rechaza con un mensaje legible
    function api(metodo, ruta, datos) {
      var diferido = $.Deferred();
      $.ajax({
        url: API + ruta,
        type: metodo,
        dataType: 'json',
        contentType: datos ? 'application/json' : undefined,
        data: datos ? JSON.stringify(datos) : undefined
      }).done(function (respuesta) {
        diferido.resolve(respuesta);
      }).fail(function (xhr) {
        var r = xhr.responseJSON, mensaje = '';
        var errores = r && (r.error || r.errors);
        if (errores && typeof errores === 'object') {
          $.each(errores, function (_, lista) { mensaje += [].concat(lista).join(' ') + ' '; });
        }
        mensaje = limpio(mensaje) || mensajeServidor(xhr.status, r && r.message)
          || (xhr.status === 0 ? 'No hay conexión con la API.' : 'Ocurrió un error inesperado (' + xhr.status + ').');
        diferido.reject(mensaje, xhr);
      });
      return diferido.promise();
    }

    function ids(lista) {
      return $.map(lista, function (s) { return s.idServicio; });
    }

    function hayCambios() {
      return ids(estado.lista).join(',') !== ids(estado.guardado).join(',');
    }

    // ---------- Pintado ----------

    function pintar() {
      var $lista = $('#ocs-lista').empty();
      var total = estado.lista.length;

      if (!total) {
        $lista.append('<li class="ocs-vacio"><strong>Este nivel no tiene orden de cobro</strong>Agrega servicios secuenciales con el selector de abajo.</li>');
      }

      var guardados = ids(estado.guardado);
      $.each(estado.lista, function (i, s) {
        // Cualquier servicio se puede quitar del orden; "Nuevo" marca los que aún no están guardados
        var nuevo = guardados.indexOf(s.idServicio) < 0;
        $lista.append(
          '<li class="ocs-fila' + (s.idServicio === estado.movido ? ' movida' : '') + '">' +
            '<span class="ocs-pos">' + (i + 1) + '</span>' +
            '<span class="ocs-nombre">' + escapar(s.descripcion) + (nuevo ? '<span class="ocs-tag">Nuevo</span>' : '') + '</span>' +
            '<button type="button" class="ocs-quitar" data-quitar="' + i + '" aria-label="Quitar ' + escapar(s.descripcion) + ' del orden" title="Quitar del orden"><i class="bi bi-x-lg"></i></button>' +
            '<button type="button" class="ocs-flecha" data-mover="-1" data-i="' + i + '" aria-label="Subir ' + escapar(s.descripcion) + '"' + (i === 0 ? ' disabled' : '') + '><i class="bi bi-chevron-up"></i></button>' +
            '<button type="button" class="ocs-flecha" data-mover="1" data-i="' + i + '" aria-label="Bajar ' + escapar(s.descripcion) + '"' + (i === total - 1 ? ' disabled' : '') + '><i class="bi bi-chevron-down"></i></button>' +
          '</li>'
        );
      });

      // Selector de servicios por agregar: los del catálogo que no están en la lista (incluye los que se quitaron)
      var enLista = ids(estado.lista);
      var opciones = $.grep(estado.catalogo, function (s) { return enLista.indexOf(s.idServicio) < 0; });
      var $sel = $('#ocs-disponible').empty();
      if (opciones.length) {
        $sel.append('<option value="">Selecciona un servicio</option>');
        $.each(opciones, function (_, s) {
          $sel.append('<option value="' + s.idServicio + '">' + escapar(s.descripcion) + '</option>');
        });
      } else {
        $sel.append('<option value="">No hay más servicios secuenciales por agregar</option>');
      }
      $sel.prop('disabled', !opciones.length);
      $('#ocs-btn-agregar').prop('disabled', true);
      $('#ocs-agregar').prop('hidden', false);

      var cambios = hayCambios();
      $('#ocs-guardar').prop('disabled', !cambios);
      $('#ocs-restablecer').prop('disabled', !cambios);

      var $estado = $('#ocs-estado').removeClass('pendiente guardado');
      if (cambios) {
        $estado.addClass('pendiente').text('Cambios sin guardar');
      } else if (estado.mensaje) {
        $estado.addClass('guardado').text(estado.mensaje);
      } else {
        $estado.text('');
      }
    }

    // ---------- Carga ----------

    function cargar(idNivel) {
      var pedido = ++estado.pedido;
      estado.idNivel = idNivel;
      estado.nivelNombre = limpio($('#ocs-nivel option:selected').text());
      estado.guardado = [];
      estado.lista = [];
      estado.catalogo = [];
      estado.mensaje = '';
      $('#ocs-agregar').prop('hidden', true);
      estado.movido = null;
      $('#ocs-alerta, #ocs-alerta-general').empty();

      if (!idNivel) {
        $('#ocs-card').prop('hidden', true);
        return;
      }

      $('#ocs-card').prop('hidden', false);
      $('#ocs-lista').html('<li class="ocs-vacio">Cargando…</li>');
      $('#ocs-guardar, #ocs-restablecer').prop('disabled', true);
      $('#ocs-estado').text('');

      var ruta = '/ordencobroservicio/' + encodeURIComponent(idNivel);
      $.when(api('GET', ruta), api('GET', ruta + '/disponibles')).done(function (r, d) {
        if (pedido !== estado.pedido) return; // ya se eligió otro nivel
        estado.guardado = r.ordenCobro || [];
        estado.lista = estado.guardado.slice();
        estado.catalogo = estado.guardado.concat(d.servicios || []).sort(function (a, b) {
          return a.descripcion.localeCompare(b.descripcion, 'es');
        });
        pintar();
      }).fail(function (mensaje) {
        if (pedido !== estado.pedido) return;
        $('#ocs-lista').empty();
        $('#ocs-alerta').html(alerta(mensaje));
      });
    }

    // ---------- Eventos ----------

    var nivelActual = '';
    $('#ocs-nivel').on('change', function () {
      var nuevo = $(this).val();
      if (estado.idNivel && hayCambios()) {
        // Se regresa el select hasta que el usuario decida
        estado.nivelPendiente = nuevo;
        $(this).val(nivelActual);
        $('#ocs-cambios-nivel').text(estado.nivelNombre);
        modalCambios.show();
        return;
      }
      nivelActual = nuevo;
      cargar(nuevo);
    });

    $('#ocs-cambios-descartar').on('click', function () {
      modalCambios.hide();
      nivelActual = estado.nivelPendiente;
      $('#ocs-nivel').val(nivelActual);
      cargar(nivelActual);
    });

    $('#ocs-lista').on('click', '[data-mover]', function () {
      var i = Number($(this).data('i'));
      var destino = i + Number($(this).data('mover'));
      if (destino < 0 || destino >= estado.lista.length) return;
      var servicio = estado.lista.splice(i, 1)[0];
      estado.lista.splice(destino, 0, servicio);
      estado.movido = servicio.idServicio;
      estado.mensaje = '';
      pintar();
      // El foco sigue al servicio que se movió para poder seguir moviéndolo con el teclado
      var $boton = $('#ocs-lista [data-i="' + destino + '"][data-mover="' + $(this).data('mover') + '"]');
      ($boton.is(':disabled') ? $('#ocs-lista [data-i="' + destino + '"]').not(':disabled').first() : $boton).trigger('focus');
    });

    $('#ocs-disponible').on('change', function () {
      $('#ocs-btn-agregar').prop('disabled', !$(this).val());
    });

    $('#ocs-btn-agregar').on('click', function () {
      var id = Number($('#ocs-disponible').val());
      var servicio = $.grep(estado.catalogo, function (s) { return s.idServicio === id; })[0];
      if (!servicio) return;
      estado.lista.push(servicio);
      estado.movido = servicio.idServicio;
      estado.mensaje = '';
      pintar();
      $('#ocs-disponible').trigger('focus');
    });

    $('#ocs-lista').on('click', '[data-quitar]', function () {
      estado.lista.splice(Number($(this).data('quitar')), 1);
      estado.movido = null;
      pintar();
    });

    $('#ocs-restablecer').on('click', function () {
      estado.lista = estado.guardado.slice();
      estado.movido = null;
      $('#ocs-alerta').empty();
      pintar();
    });

    $('#ocs-guardar').on('click', function () {
      var $boton = $(this).prop('disabled', true).text('Guardando…');
      var idNivel = estado.idNivel;
      $('#ocs-alerta').empty();

      api('PUT', '/ordencobroservicio/' + encodeURIComponent(idNivel), { servicios: ids(estado.lista) }).done(function (r) {
        if (idNivel !== estado.idNivel) return;
        estado.guardado = r.ordenCobro || [];
        estado.lista = estado.guardado.slice();
        estado.movido = null;
        estado.mensaje = '✓ Guardado';
        pintar();
      }).fail(function (mensaje) {
        if (idNivel !== estado.idNivel) return;
        $('#ocs-alerta').html(alerta(mensaje));
        pintar();
      }).always(function () {
        $boton.text('Guardar orden');
      });
    });

    // Aviso del navegador si se sale de la página con cambios sin guardar
    $(window).on('beforeunload.ocs', function () {
      if (estado.idNivel && hayCambios()) return 'Hay cambios sin guardar';
    });

    if (!$('#ocs-nivel option').length || $('#ocs-nivel option').length === 1) {
      $('#ocs-alerta-general').html(alerta('No se pudieron cargar los niveles. Recarga la página; si continúa, avisa a sistemas.'));
    }
  })();
  </script>
</body>
