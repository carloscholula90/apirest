<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/* Validar conexión a la BD http://127.0.0.1:8000/api/test-db*/
Route::get('/test-db', function () {
    try {
        DB::connection()->getPdo();
        
        $databaseName = DB::select('SELECT DATABASE() AS db_name');
        
        // Ejecutar una consulta SQL para obtener la versión de MySQL
        $version = DB::select('SELECT VERSION() AS version');
        
        return response()->json([
            'message' => 'Conexión a la base de datos exitosa!',
            'database' => $databaseName[0]->db_name,
            'version' => $version[0]->version,
        ]);
    } catch (\Exception $e) {
        return 'No se puede conectar a la base de datos. Error: ' . $e->getMessage();
    }
});

Route::prefix('aceptaAviso')->group(function () {
    require base_path('routes/general/aceptaAviso.php');
});

Route::prefix('adeudos')->group(function () {
    require base_path('routes/tesoreria/adeudos.php');
});

Route::prefix('alumnos')->group(function () {
    require base_path('routes/escolar/alumnos.php');
});

Route::prefix('alergias')->group(function () {
    require base_path('routes/general/alergias.php');
});     

Route::prefix('aplicaciones')->group(function () {
    require base_path('routes/seguridad/aplicaciones.php');
});

Route::prefix('asentamientos')->group(function () {
    require base_path('routes/general/asentamientos.php');
});

Route::prefix('asignaturas')->group(function () {
    require base_path('routes/escolar/asignaturas.php');
});

Route::prefix('aspirantes')->group(function () {
    require base_path('routes/admisiones/aspirantes.php');
});

Route::prefix('avisosPrivacidad')->group(function () {
    require base_path('routes/general/avisosPrivacidad.php');
});

Route::prefix('auditoria/estado-cuenta')->group(function () {
    require base_path('routes/auditoria/estadoCuenta.php');
});

Route::prefix('auditoria/bajas')->group(function () {
    require base_path('routes/auditoria/bajas.php');
});

Route::prefix('bloqueospersonas')->group(function () {
    require base_path('routes/seguridad/bloqueospersonas.php');
});

Route::prefix('cancelainscripciones')->group(function () {
    require base_path('routes/escolar/cancelainscripciones.php');
});

Route::prefix('calendariopago')->group(function () {
    require base_path('routes/nomina/calendariopago.php');
});
  
Route::prefix('capturacalificaciones')->group(function () {
    require base_path('routes/escolar/capturacalificaciones.php');
});

Route::prefix('carreras')->group(function () {
    require base_path('routes/escolar/carreras.php');
});

Route::prefix('cargos')->group(function () {
    require base_path('routes/tesoreria/cargos.php');
});

Route::prefix('becas')->group(function () {
    require base_path('routes/tesoreria/becas.php');
});

Route::prefix('becasalumnos')->group(function () {
    require base_path('routes/tesoreria/becasalumno.php');
});

Route::prefix('bloqueos')->group(function () {
    require base_path('routes/seguridad/bloqueos.php');
});

Route::prefix('cargasaspirantes')->group(function () {
    require base_path('routes/escolar/cargasaspirantes.php');
});

Route::prefix('ciudades')->group(function () {
    require base_path('routes/general/ciudades.php');
});

Route::prefix('cierres')->group(function () {
    require base_path('routes/tesoreria/cierres.php');
});

Route::prefix('codigospostales')->group(function () {  
    require base_path('routes/general/codigospostales.php');
});

Route::prefix('condonacion')->group(function () {  
    require base_path('routes/tesoreria/condonacion.php');
});

Route::prefix('configuracionactas')->group(function () {
    require base_path('routes/escolar/configuracionactas.php');
});

Route::prefix('configuraciones')->group(function () {
    require base_path('routes/tesoreria/configuraciones.php');
}); 

Route::prefix('contactos')->group(function () {
    require base_path('routes/general/contactos.php');
}); 

Route::prefix('detallesplanes')->group(function () {
    require base_path('routes/escolar/detallesplanes.php');
});

Route::prefix('detallesturno')->group(function () {
    require base_path('routes/escolar/detallesturno.php');
});

Route::prefix('defaultturno')->group(function () {
    require base_path('routes/escolar/defaultturno.php');
});
  
Route::prefix('direcciones')->group(function () {
    require base_path('routes/general/direcciones.php');
});

Route::prefix('documentos')->group(function () {
    require base_path('routes/escolar/documentos.php');
});

Route::prefix('diasfestivos')->group(function () {
    require base_path('routes/general/diasfestivos.php');
});

Route::prefix('duracionsesion')->group(function () {
    require base_path('routes/escolar/duracionsesion.php');
});


Route::prefix('edificios')->group(function () {
    require base_path('routes/general/edificios.php');
});

Route::prefix('edocivil')->group(function () {
    require base_path('routes/general/edocivil.php');
});

Route::prefix('escolaridad')->group(function () {
    require base_path('routes/escolar/escolaridad.php');
});

Route::prefix('estadoscuenta')->group(function () {
    require base_path('routes/tesoreria/estadocuenta.php');
});

Route::prefix('empleados')->group(function () {
    require base_path('routes/general/empleados.php');
});

Route::prefix('estados')->group(function () {
    require base_path('routes/general/estados.php');
});

Route::prefix('entradas')->group(function () {
    require base_path('routes/general/entradas.php');
});

Route::prefix('estatusfacturas')->group(function () {
    require base_path('routes/tesoreria/estatusfacturas.php');
});

Route::prefix('fechascaptura')->group(function () {
    require base_path('routes/escolar/fechascaptura.php');
});

Route::prefix('fichas')->group(function () {
    require base_path('routes/escolar/fichas.php');
});

Route::prefix('formatos')->group(function () {
    require base_path('routes/escolar/formatos.php');
});

Route::prefix('formaspagos')->group(function () {
    require base_path('routes/tesoreria/formaspagos.php');
});

Route::prefix('grupos')->group(function () {
    require base_path('routes/escolar/grupos.php');
});

Route::prefix('horarios')->group(function () {
    require base_path('routes/escolar/horarios.php');
});

Route::prefix('horarioprofesor')->group(function () {
    require base_path('routes/escolar/horarioprofesor.php');
});

Route::prefix('idiomas')->group(function () {
    require base_path('routes/escolar/idiomas.php');
});

Route::prefix('impresiones')->group(function () {
    require base_path('routes/escolar/impresiones.php');
});

Route::prefix('ingresos')->group(function () {
    require base_path('routes/tesoreria/ingresos.php');
});

Route::prefix('kardex')->group(function () {
    require base_path('routes/escolar/kardex.php');
});

Route::prefix('kpis')->group(function () {
    require base_path('routes/general/kpis.php');
});

Route::prefix('impuestos')->group(function () {
    require base_path('routes/tesoreria/impuestos.php');
});

Route::prefix('imprimedocumentos')->group(function () {
    require base_path('routes/escolar/imprimedocumentos.php');
});

Route::prefix('inscripciones')->group(function () {
    require base_path('routes/escolar/inscripciones.php');
});

Route::prefix('periodos')->group(function () {
    require base_path('routes/escolar/periodos.php');
});  

Route::prefix('ofertas')->group(function () {
    require base_path('routes/escolar/ofertas.php');
});  

Route::prefix('llavesacceso')->group(function () {
    require base_path('routes/escolar/llavesacceso.php');
});

Route::prefix('logotipos')->group(function () {
    require base_path('routes/escolar/logotipos.php');
});

Route::prefix('medios')->group(function () {
    require base_path('routes/general/medios.php');
});

Route::prefix('modalidades')->group(function () {
    require base_path('routes/escolar/modalidades.php');
});

Route::prefix('modulos')->group(function () {
    require base_path('routes/seguridad/modulos.php');
});

Route::prefix('niveles')->group(function () {
    require base_path('routes/escolar/niveles.php');
});

Route::prefix('notas')->group(function () {
    require base_path('routes/tesoreria/notas.php');
});

Route::prefix('ordencobroservicio')->group(function () {
    require base_path('routes/tesoreria/ordencobroservicio.php');
});

Route::prefix('pais')->group(function () {
    require base_path('routes/general/pais.php');
});

Route::prefix('parentesco')->group(function () {
    require base_path('routes/general/parentesco.php');
});

Route::prefix('perfiles')->group(function () {
    require base_path('routes/seguridad/perfiles.php');
});

Route::prefix('perfilesaplicaciones')->group(function () {
    require base_path('routes/seguridad/perfilesaplicaciones.php');
});

Route::prefix('perfilespersonas')->group(function () {
    require base_path('routes/seguridad/perfilespersonas.php');
});

Route::prefix('permisosrol')->group(function () {
    require base_path('routes/seguridad/permisosrol.php');
});

Route::prefix('permisospersona')->group(function () {
    require base_path('routes/seguridad/permisospersona.php');
});
  

Route::prefix('pagos')->group(function () {
    require base_path('routes/nomina/pagos.php');
});

Route::prefix('personas')->group(function () {
    require base_path('routes/general/personas.php');
});

Route::prefix('planes')->group(function () {
    require base_path('routes/escolar/planes.php');
});

Route::prefix('puestos')->group(function () {
    require base_path('routes/general/puestos.php');
});

Route::prefix('productoserviciosat')->group(function () {
    require base_path('routes/tesoreria/productoserviciosat.php');
});

Route::prefix('profesores')->group(function () {
    require base_path('routes/general/profesores.php');
});

Route::prefix('recibos')->group(function () {
    require base_path('routes/escolar/recibos.php');
});

Route::prefix('regimenfiscal')->group(function () {
    require base_path('routes/general/regimenfiscal.php');
});

Route::prefix('regimenesfiscales')->group(function () {
    require base_path('routes/nomina/regimenesfiscales.php');
});

Route::prefix('rol')->group(function () {
    require base_path('routes/seguridad/rol.php');
});

Route::prefix('rolespersona')->group(function () {
    require base_path('routes/seguridad/rolespersona.php');
});

Route::prefix('rolesseguridad')->group(function () {
    require base_path('routes/seguridad/rolesseguridad.php');
});

Route::prefix('servicioscarreras')->group(function () {
    require base_path('routes/tesoreria/servicioscarreras.php');
});

Route::prefix('serviciosperiodos')->group(function () {
    require base_path('routes/tesoreria/serviciosperiodos.php');
});

Route::prefix('servicioscobro')->group(function () {
    require base_path('routes/tesoreria/servicioscobro.php');
});

Route::prefix('tipoasignatura')->group(function () {
    require base_path('routes/escolar/tipoasignatura.php');
});

Route::prefix('tipobaja')->group(function () {
    require base_path('routes/escolar/tipobaja.php');
});

Route::prefix('tipobloque')->group(function () {
    require base_path('routes/escolar/tipobloque.php');
});

Route::prefix('tiposexamenes')->group(function () {
    require base_path('routes/escolar/tiposexamenes.php');
});

Route::prefix('tiposcontratos')->group(function () {
    require base_path('routes/general/tiposcontratos.php');
});

Route::prefix('turnos')->group(function () {
    require base_path('routes/escolar/turnos.php');
});

Route::prefix('salud')->group(function () {
    require base_path('routes/general/salud.php');    
});

Route::prefix('servicios')->group(function () {   
    require base_path('routes/tesoreria/servicios.php');    
});

Route::prefix('tipocontacto')->group(function () {
    require base_path('routes/general/tipocontacto.php');
});

Route::prefix('tipodirecciones')->group(function () {
    require base_path('routes/general/tipodirecciones.php');
});

Route::prefix('tiposexamenes')->group(function () {
    require base_path('routes/escolar/tiposexamenes.php');
});

Route::prefix('usuarios')->group(function () {
    require base_path('routes/general/usuarios.php');
});

Route::prefix('usoscfdi')->group(function () {
    require base_path('routes/tesoreria/usoscfdi.php');
});
   
Route::prefix('saldos')->group(function () {
    require base_path('routes/tesoreria/saldos.php');
});
     
#Este es un comentario para probar el fech y el pull..
