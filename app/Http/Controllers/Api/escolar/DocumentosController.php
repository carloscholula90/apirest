<?php
namespace App\Http\Controllers\Api\escolar;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\serviciosGenerales\CustomTCPDSFormat;
use App\Http\Controllers\Api\serviciosGenerales\CustomTCPDF; 
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
  
class DocumentosController extends Controller{

    // Expresión del semestre (grado): el dígito después de la letra de turno en el grupo ('03D5A' -> 5)
    private const SEMESTRE_SQL = "SUBSTRING(g.grupo, CASE WHEN LENGTH(g.grupo) = 4 THEN 3 ELSE 4 END, 1)";


    // Carpeta del sitio con las imágenes de los logotipos del acta (la misma que usa la pantalla de oferta).
    // Cada servidor puede cambiarla con siaweb.logos_url (SIAWEB_LOGOS_URL)
    private const LOGOS_URL = 'https://siaweb.com.mx/secciones/img/logos/';

    // Renglones del formato del acta y ancho de su tabla en mm (1 + 8.1 + 2.1 + 2.1 + 5.7 cm)
    private const RENGLONES_ACTA = 27;
    private const ANCHO_TABLA_ACTA = 190;

    // Logotipos ya leídos en esta impresión, para no buscar el mismo en cada hoja
    private $logosLeidos = [];

    private const MESES = [1 => 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO',
                           'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];

    public function obtenerDatosAlumnos($nivel,$carrera,$periodo,$asignatura=null,$grupo=null,$turno=null,$semestre=null){
        $resultsB = DB::table('grupos as g')
                        ->select(
                            'g.idNivel as NivelAcad',
                            'g.idPeriodo as ciclo',
                            'g.idAsignatura as ClaveAsig',
                            'a.descripcion as NomAsig',
                            'g.grupo as grupo',
                            'al.matricula',
                            'al.uid',
                            // El semestre es el digito despues de la letra de turno en el grupo ('03D5A' -> 5)
                            DB::raw(self::SEMESTRE_SQL." AS semestre"),
                            'det.condocente as horas',
                            'pl.idModalidad as Modalidad',
                            'p.nombre as nombreProf',
                            'p.primerApellido as PrimerApellidoProf',
                            'p.segundoApellido as SegundoApellidoProf',
                            'Nal.nombre as NombreAl',
                            'Nal.primerApellido as PrimerApellidoAl',
                            'Nal.segundoApellido as SegundoapellidoAl',
                            'c.Parcial1 as Parcial1',
                            'c.Parcial2 as Parcial2',
                            'c.Parcial3 as Parcial3',
                            'c.CF as califFinal',
                            'turno.descripcion AS turno',
                            'g.idAsignatura as idAsignatura',
                            'e.descripcion as TipoExamen',
                            'Nsecre.nombre as Nombresecre',
                            'Nsecre.primerApellido as PrimerApellidosecre',
                            'Nsecre.segundoApellido as Segundoapellidosecre',
                            'Npresi.nombre as NombrePresi',
                            'Npresi.primerApellido as PrimerApellidoPresi',
                            'Npresi.segundoApellido as SegundoapellidoPresi',
                            'NSup.nombre as NombreSup',
                            'NSup.primerApellido as PrimerApellidoSup',
                            'g.grupo as grupo',
                            'NSup.segundoApellido as Segundoapellidosup',
                            'pl.rvoe as rvoe',
                            'pl.idPlan as idPlan',
                            'carrera.descripcion as carrera',
                            DB::raw('CONLETRA(c.CF) as califConLetra'),
                            // Datos del acta de examen
                            'g.idTurno as idTurno',
                            'g.fechaIni as fechaIni',
                            'g.horaIni as horaIni',
                            'g.horaFin as horaFin',
                            'g.logoSep as logoSep',
                            'g.uidProfesor as uidProfesor',
                            'g.uidSecretario as uidSecretario',
                            'g.uidPresidente as uidPresidente',
                            'g.uidSupervisor as uidSupervisor',
                            'per.descripcion as periodo',
                            'm.descripcion as modalidad')
                                ->join('asignatura as a', 'a.idAsignatura', '=', 'g.idAsignatura')
                                ->leftJoin('periodo as per', function ($join) {
                                        $join->on('per.idNivel', '=', 'g.idNivel')
                                             ->on('per.idPeriodo', '=', 'g.idPeriodo');
                                })
                                // Los alumnos se toman de su inscripcion al grupo (ciclos) y no de
                                // calificaciones, para que el pase de lista salga aunque todavia no
                                // se hayan generado las calificaciones del grupo.
                                ->join('ciclos as cl', function ($join) {
                                        $join->on('cl.idNivel', '=', 'g.idNivel')
                                             ->on('cl.idPeriodo', '=', 'g.idPeriodo')
                                             ->on('cl.grupo', '=', 'g.grupo');
                                })
                                ->leftJoin('calificaciones as c', function ($join) {
                                        $join->on('c.grupoSec', '=', 'g.grupoSec')
                                             ->on('c.indexCiclo', '=', 'cl.indexCiclo');
                                })
                                ->leftJoin('tipoExamen as e', 'e.idExamen', '=', 'c.idExamen')
                                ->join('alumno as al', function ($join) {
                                        $join->on('al.uid', '=', 'cl.uid')
                                             ->on('al.secuencia', '=', 'cl.secuencia');
                                })
                                // idPlan se repite entre carreras: hay que cruzar tambien nivel y carrera
                                ->join('plan as pl', function ($join) {
                                        $join->on('pl.idPlan', '=', 'al.idPlan')
                                             ->on('pl.idNivel', '=', 'al.idNivel')
                                             ->on('pl.idCarrera', '=', 'al.idCarrera');
                                })
                                // Horas de la asignatura en el plan del alumno (las horas cambian entre planes)
                                ->leftJoin('detasignatura as det', function ($join) {
                                        $join->on('det.idNivel', '=', 'g.idNivel')
                                             ->on('det.idCarrera', '=', 'pl.idCarrera')
                                             ->on('det.idPlan', '=', 'al.idPlan')
                                             ->on('det.idAsignatura', '=', 'g.idAsignatura');
                                })
                                ->join('persona as Nal', 'Nal.uid', '=', 'cl.uid')
                                ->join('nivel as niv', 'niv.idNivel', '=', 'pl.idNivel')
                                ->join('carrera', function ($join) {
                                        $join->on('carrera.idCarrera', '=', 'pl.idCarrera')
                                             ->on('carrera.idNivel', '=', 'pl.idNivel');
                                })
                                ->leftJoin('persona as p', 'p.uid', '=', 'g.uidProfesor')
                                ->leftJoin('persona as Nsecre', 'Nsecre.uid', '=', 'g.uidSecretario')
                                ->leftJoin('persona as Npresi', 'Npresi.uid', '=', 'g.uidPresidente')
                                ->leftJoin('turno as turno', 'turno.idTurno', '=', 'g.idTurno')
                                ->leftJoin('persona as NSup', 'NSup.uid', '=', 'g.uidSupervisor')
                                ->leftJoin('modalidad as m', 'm.idModalidad', '=', 'pl.idModalidad')
                                ->where('pl.idNivel', '=',$nivel)
                                ->where('pl.idCarrera', '=',$carrera)
                                ->where('g.idNivel', $nivel)
                                ->where('g.idPeriodo', $periodo)
                                // Excluye inscripciones canceladas; inscrito NULL se incluye
                                ->where(function ($query) {
                                    $query->whereNull('cl.inscrito')
                                          ->orWhere('cl.inscrito', '<>', 0);
                                })
                                ->when(!empty($asignatura), function ($query) use ($asignatura) {
                                    $query->where('g.idAsignatura', $asignatura);
                                })
                                ->when(!empty($grupo), function ($query) use ($grupo) {
                                    $query->where('g.grupo', trim($grupo));
                                })
                                ->when(!empty($turno), function ($query) use ($turno) {
                                    $query->where('g.idTurno', $turno);
                                })
                                ->when(!empty($semestre), function ($query) use ($semestre) {
                                    $query->whereRaw(self::SEMESTRE_SQL.' = ?', [(string) $semestre]);
                                })
                                ->where(function ($query) {
                                    $query->whereNull('g.inscritos')
                                          ->orWhere('g.inscritos', '<>', 0);
                                })
                                // Por grupo y luego asignatura: en lote salen juntas las listas de cada grupo
                                ->orderBy('g.grupo')
                                ->orderBy('g.idAsignatura')
                                ->orderBy('Nal.primerApellido')
                                ->orderBy('Nal.segundoApellido')
                                ->orderBy('Nal.nombre')
                                ->get();

        // Siempre arreglo: una Collection vacia no cuenta como empty() y provocaba
        // "Undefined array key 0" en generatePaseLista cuando no habia alumnos.
        return $resultsB->toArray();
    }
    

    public function generaAdeudoDoctos(){
        $orientation='P';
        $size='letter';
        $nameReport='adeudoDoctos'.'_'.mt_rand(100, 999).'.pdf';

        $pdf = new CustomTCPDSFormat($orientation, PDF_UNIT, $size, true, 'UTF-8', false);       
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor('SIAWEB');          
        // Establecer márgenes y auto-rotura de página
        $pdf->SetMargins(30, 10, 15); // Margenes 
        $pdf->SetAutoPageBreak(FALSE, 0);
        $pdf->AddPage();
        $imageUrl = 'https://pruebas.siaweb.com.mx/images/logos/LogoUAE.png';
        $pdf->Image($imageUrl, 150, 10, 35);
            // Generar la tabla HTML para los datos
        $html = '<table border="0" cellpadding="1" style="font-family: Arial; font-size: 10pt;line-height: 1.5;">  
            <tr>
                <td style="width: 8cm; height: 2.5cm;"></td>               
                <td style="width: 5cm; "></td>
                <td></td>
            </tr>
            <tr>
                <td style="width: 8cm; height: 2.5cm; font-family: Arial; font-size: 8pt;">UAECE-ofnot-29-23<br>VERSIÓN 2</td>               
                <td style="width: 5cm; "></td>
                <td></td>
            </tr>
            <tr>
                <td style="width: 5cm; height: 1.5cm;"></td>                  
                <td style="width: 16.5cm;" colspan="2">HEROICA PUEBLA DE ZARAGOZA A -- DE -------- DEL ----</td>
            </tr>
            <tr>
                <td style="width: 5cm; height: 2cm;"></td>               
                <td style="width: 3cm; "></td>
                <td style="width: 13.5cm;">ASUNTO: <b>ADEUDO DE DOCUMENTOS</b></td>
            </tr>
            
            <tr>
                <td style="width: 14.5cm;" colspan="3">
                <p style="text-align: justify;">
                POR MEDIO DE LA PRESENTE SE LE INFORMA AL C. ----- ALUMNO/A DE LA UNIVERSIDAD ALVA EDISON 
                DE LA ---- DE ------- CON MATRÍCULA ---- SE NOTIFICO EL CIRCULAR ESTUDIANTIL CON NÚMERO DE
                OFICIO ---- CON LA FECHA --- SE LE INFORMÓ DE LA DOCUMENTACIÓN REQUERIDA DE LOS CUALES NO HA ENTREGADO:
                CURP, ACTA DE NACIMIENTO, CERTIFICADO DE BACHILLER ORIGINAL LEGALIZADO, COPIA INE Y EXÁMEN 
                MEDICO. OTORGANDOLE COMO FECHA LÍMITE HASTA EL ---- DE ---, PARA NO CAUSAR BAJA EN NUESTRO SISTEMA Y PODER DARLO
                DE ALTA EN SEP. SERIA LA SEGUNDA NOTIFICACIÓN , POR LO CUAL VOLVEMOS A SOLICITAR EL DOCUMENTO ORIGINAL PARA SU VALIDACIÓN
                DE SUS ESTUDIOS SIN CAUSAR LA VIOLACIÓN DE CICLOS ESCOLARES, SI HACE CASO OMISO DE ESTÁ
                LA UNIVERSIDAD SE DESLINDA DE CUALQUIEN INCONVENIENTE EN SUS ESTUDIOS Y POR LO MISMO CAUSA DEFINITIVA.
                <br><br><br>SIN MÁS POR EL MOMENTO.<br><br>
                </p></td>
            </tr>
             <tr>
                <td style="width: 5cm; height: 5.5cm;"></td>               
                <td style="font-size: 12pt"><b>A T E N T A M E N T E<br><br><br><br>CONTROL ESCOLAR</b></td>
                <td></td>
            </tr>
             <tr>
                <td style="width: 10cm; height: 3cm;" colspan="2"></td>            
                <td style="font-size: 10pt; text-align: center;"><b>NOMBRE ALUMNO <br>FIRMA DE ENTERADA(O)</b></td>
            </tr>';
        $html .= '</table>';  

        
        // Escribir la tabla en el PDF
        $pdf->writeHTML($html, true, false, true, false, '');
        $filePath = storage_path('app/public/'.$nameReport);  // Ruta donde se guardará el archivo
       
        $pdf->Output($filePath, 'F');  // 'F' para guardar el archivo en el servidor
    
        // Ahora puedes verificar si el archivo se ha guardado correctamente en la ruta especificada.
        if (file_exists($filePath)) {
            return response()->json([
                'status' => 200,  
                'message' => config('siaweb.reportes_url').$nameReport // Puedes devolver la ruta para fines de depuración
            ]);
        } else {
            return response()->json([
                'status' => 500,
                'message' => 'Error al generar el reporte'
            ]);
        }

    }

    // Acta de examen en lote: una página por grupo + asignatura que cumpla los filtros
    // (los mismos del pase de lista). Firmantes: solo los guardados en el acta del grupo; los
    // predeterminados de la pantalla (profesor, configuracionActas) no se imprimen hasta guardarlos.
    public function generaActa(Request $request){

        $validator = $this->validaFiltrosImpresion($request);

        if ($validator->fails())
            return $this->returnEstatus('Error en la validación de los datos',400,$validator->errors());

        $results = $this->alumnosPorFiltros($request);

        if (empty($results))
            return $this->returnEstatus('No hay alumnos inscritos con los filtros seleccionados', 404, null);

        $paginas = $this->agrupaPorGrupoAsignatura($results);

        $nombres = $this->nombresFirmantes($results);

        $orientation='P';
        $size='letter';
        $nameReport='actaDeExamen'.'_'.mt_rand(100, 999).'.pdf';
        $pdf = new CustomTCPDSFormat($orientation, PDF_UNIT, $size, true, 'UTF-8', false);
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor('SIAWEB');
        $pdf->SetMargins(10, 4, 16);
        $pdf->SetAutoPageBreak(FALSE, 0);

        foreach ($paginas as $alumnos) {
            $pdf->AddPage();
            // Imágenes del servidor (las ligas de pruebas.siaweb.com.mx/images/logos ya no existen)
            // Escudo UAE en una caja de la misma altura que el logotipo del grupo (20 mm), pegado al margen derecho
            if (is_file(public_path('images/LogoUAE.png')))
                $pdf->Image(public_path('images/LogoUAE.png'), 165, 5, 35, 20, '', '', '', false, 300, '', false, false, 0, 'RT');
            // Logotipo elegido en el acta del grupo (grupos.logoSep), arriba a la izquierda
            $this->dibujaLogoGrupo($pdf, $alumnos[0]->logoSep, 10, 5, 35, 20, 'LT');
            // Acta sin todos sus datos capturados: marca de agua debajo del contenido y la lista de lo que falta
            $faltantes = $this->faltantesActa($alumnos[0]);
            if ($faltantes)
                $this->marcaAguaActa($pdf, $faltantes);

            $partes = $this->htmlActa($alumnos, $nombres);
            $pdf->writeHTML($partes['tabla'], false, false, true, false, '');

            // Los renglones sin alumno se cancelan con una diagonal: de la esquina superior izquierda del
            // primero a la esquina inferior derecha del último, como en el formato impreso
            if ($partes['vacios'] !== '') {
                $inicio = $pdf->GetY();
                $pdf->writeHTML($partes['vacios'], false, false, true, false, '');
                $izquierda = $pdf->getMargins()['left'];
                $pdf->SetLineWidth(0.3);
                $pdf->Line($izquierda, $inicio, $izquierda + self::ANCHO_TABLA_ACTA, $pdf->GetY());
            }

            $pdf->writeHTML($partes['pie'], true, false, true, false, '');
        }

        $filePath = storage_path('app/public/'.$nameReport);
        $pdf->Output($filePath, 'F');

        // La respuesta tiene la misma forma que el pase de lista: la liga del PDF en "message"
        if (file_exists($filePath))
            return $this->returnEstatus(config('siaweb.reportes_url').$nameReport, 200, null);

        return $this->returnEstatus('Error al generar el reporte', 500, null);
    }

    private function htmlActa(array $alumnos, array $nombres)
    {
        $g = $alumnos[0];
        $e = function ($texto) { return htmlspecialchars(trim((string) $texto), ENT_QUOTES, 'UTF-8'); };

        // RVOE, modalidad y carrera vienen del plan de estudios (alumno.idPlan -> plan). Si el grupo
        // mezcla planes, se usa el que tiene más alumnos inscritos
        $plan = $this->planDelGrupo($alumnos);

        $profesor = trim($g->PrimerApellidoProf.' '.$g->SegundoApellidoProf.' '.$g->nombreProf);
        $examen = 'ORDINARIO';
        foreach ($alumnos as $row) {
            if (!empty($row->TipoExamen)) { $examen = $row->TipoExamen; break; }
        }

        // Fecha y horas del acta capturadas en la oferta (grupos.fechaIni, horaIni, horaFin)
        $fecha = $g->fechaIni ? Carbon::parse($g->fechaIni) : null;
        $fechaCorta = $fecha ? $fecha->format('d/m/Y') : '';
        $dia = $fecha ? $fecha->day.' de '.self::MESES[$fecha->month].' de '.$fecha->year : '____ de ____________ de ______';
        $horaIni = $g->horaIni ? substr($g->horaIni, 0, 5) : '______';
        $horaFin = $g->horaFin ? substr($g->horaFin, 0, 5) : '______';

        $html = '<table border="0" cellpadding="1">
            <tr>
                <td style="width: 5cm; height: 2cm;"></td>
                <td style="width: 9cm; font-family: Arial; font-size: 8pt; font-weight: bold; text-align: center;">
                    SECRETARÍA DE EDUCACIÓN DEL ESTADO<br>
                    SUBSECRETARÍA DE EDUCACIÓN SUPERIOR<br>
                    DIRECCION DE EDUCACIÓN SUPERIOR PARTICULAR<br>
                    UNIVERSIDAD ALVA EDISON<br>
                    21MSU1022U</td>
                <td></td>
            </tr>
            <tr>
                <td style="height: 1cm;"></td>
                <td style="font-family: Arial; font-size: 12pt; font-weight: bold; text-align: center;">ACTA DE EXAMEN</td>
                <td></td>
            </tr>
            <tr>
                <td style="width: 11cm; height: 2.5cm; font-size: 8pt;" colspan="2">CARRERA: '.$e($plan->carrera).'<br>MODALIDAD EDUCATIVA: '.$e($plan->modalidad).'<br>EXAMEN: '.$e($examen).'<br>ASIGNATURA: '.$e($g->idAsignatura).' - '.$e($g->NomAsig).'<br>DOCENTE DE LA ASIGNATURA: '.$e($profesor).'</td>
                <td style="width: 8cm; font-family: Arial; font-size: 8pt;">RVOE: '.$e($plan->rvoe).'<br>FECHA: '.$fechaCorta.'<br>CICLO ESCOLAR: '.$e($g->periodo).'<br>SEMESTRE: '.$e($g->semestre).'<br>GRUPO: '.$e($g->grupo).'</td>
            </tr>
            <tr>
                <td style="width: 19cm; height: 2cm; font-size: 10pt;" colspan="3">El día '.$dia.' a las '.$horaIni.' horas, se reunió el H. Jurado del Examen y procedió a efectuar las pruebas correspondientes, sustentadas por '.count($alumnos).' alumnos obteniendo cada uno de ellos, la calificación que a continuación se asienta.</td>
            </tr>
        </table>';

        $html .= '<table border="0.5" cellpadding="0" style="font-size: 8pt; text-align: center; line-height: .5cm;">
            <tr>
                <td style="width: 1cm;" rowspan="2">N/P</td>
                <td style="width: 8.1cm;" rowspan="2">Apellido paterno, Apellido materno y Nombre(s)</td>
                <td style="width: 4.2cm;" colspan="2">CALIFICACIÓN</td>
                <td style="width: 5.7cm;" rowspan="2">OBSERVACIONES</td>
            </tr>
            <tr>
                <td style="width: 2.1cm;">NÚMERO</td>
                <td style="width: 2.1cm;">LETRA</td>
            </tr>';

        $aprobados = 0;
        $reprobados = 0;
        $n = 0;

        foreach ($alumnos as $row) {
            $n++;
            $tieneCalif = $row->califFinal !== null && $row->califFinal !== '';
            $html .= '<tr><td>'.$n.'</td><td style="text-align: left;"> '.$e($row->PrimerApellidoAl.' '.$row->SegundoapellidoAl.' '.$row->NombreAl).'</td>'
                .'<td>'.($tieneCalif ? $e($row->califFinal) : '').'</td><td>'.($tieneCalif ? $e($row->califConLetra) : '').'</td><td></td></tr>';

            // Sin calificación capturada no cuenta como aprobado ni reprobado
            if ($tieneCalif) {
                if ($row->califFinal >= 7) $aprobados++;
                else $reprobados++;
            }
        }

        $html .= '</table>';

        // Renglones sin alumno hasta completar el formato (27 renglones), sin número, en una tabla aparte
        // con las mismas columnas: así generaActa sabe dónde empiezan y terminan para cancelarlos con la diagonal
        $vacios = '';
        if ($n < self::RENGLONES_ACTA) {
            $vacios = '<table border="0.5" cellpadding="0" style="font-size: 8pt; text-align: center; line-height: .5cm;">';
            for ($i = $n + 1; $i <= self::RENGLONES_ACTA; $i++)
                $vacios .= '<tr><td style="width: 1cm;">&nbsp;</td><td style="width: 8.1cm;"></td><td style="width: 2.1cm;"></td><td style="width: 2.1cm;"></td><td style="width: 5.7cm;"></td></tr>';
            $vacios .= '</table>';
        }

        $pie = '<br><p style="font-size: 10pt;">Esta acta autoriza '.count($alumnos).' sustentantes, con un total de '.$aprobados.' alumnos aprobados y '.$reprobados.' no aprobados.<br>';
        $pie .= 'El acto terminó a las '.$horaFin.' horas del día y para constancia firman los miembros del H. Jurado</p>';

        $firmante = function ($rol) use ($g, $nombres, $e) {
            return $e($nombres[$this->uidFirmante($rol, $g)] ?? '');
        };

        $pie .= '<table border="0" style="font-size: 8pt; text-align: center;">
            <tr><td style="width: 6.3cm; height: 1.5cm;"></td><td style="width: 6.3cm;"></td><td style="width: 6.3cm;"></td></tr>
            <tr>
                <td style="width: 6.3cm;">_______________________________<br>'.$firmante('secretario').'<br>SECRETARIO</td>
                <td style="width: 6.3cm;">_______________________________<br>'.$firmante('presidente').'<br>PRESIDENTE</td>
                <td style="width: 6.3cm;">_______________________________<br>'.$firmante('supervisor').'<br>VOCAL</td>
            </tr>
        </table>';

        return ['tabla' => $html, 'vacios' => $vacios, 'pie' => $pie];
    }

    // Datos del acta que el grupo no tiene capturados. Son los mismos que la pantalla de oferta pide para
    // marcar el acta como "Completa" (GruposOfertaController::actaCompleta: profesor, los tres firmantes
    // guardados, fecha y horas), más el logotipo, que también se imprime en el acta.
    // Solo cuentan los firmantes guardados en el grupo (los predeterminados de la pantalla no se imprimen).
    private function faltantesActa($grupo)
    {
        $datos = [
            'profesor' => $grupo->uidProfesor,
            'secretario' => $grupo->uidSecretario,
            'presidente' => $grupo->uidPresidente,
            'supervisor' => $grupo->uidSupervisor,
            'fecha' => $grupo->fechaIni,
            'hora de inicio' => $grupo->horaIni,
            'hora de término' => $grupo->horaFin,
            'logotipo' => $this->logoSep($grupo->logoSep),
        ];

        return array_keys(array_filter($datos, function ($valor) { return empty($valor); }));
    }

    // Marca de agua diagonal, gris claro y semitransparente, para que se lea el acta debajo; al pie, qué falta
    private function marcaAguaActa($pdf, array $faltantes)
    {
        $pdf->SetAlpha(0.18);
        $pdf->SetTextColor(150, 150, 150);
        // 54 pt mide ~184 mm: cabe en el ancho de la hoja (TCPDF toma una x negativa desde la orilla derecha)
        $pdf->SetFont('helvetica', 'B', 54);
        // Centrada en la hoja carta (215.9 x 279.4 mm), girada sobre su propio centro
        $texto = 'ACTA INCOMPLETA';
        $ancho = $pdf->GetStringWidth($texto);
        $pdf->StartTransform();
        $pdf->Rotate(55, 108, 140);
        $pdf->Text(max(0, 108 - $ancho / 2), 140 - 10, $texto);
        $pdf->StopTransform();
        $pdf->SetAlpha(1);

        // Debajo de las firmas, en el margen inferior
        $pdf->SetTextColor(170, 0, 0);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->Text(10, 272, 'Acta sin configurar por completo. Falta capturar en Oferta de asignaturas: '.implode(', ', $faltantes).'.');

        // De vuelta a como lo espera writeHTML
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetXY($pdf->getMargins()['left'], $pdf->getMargins()['top']);
    }

    // Plan de estudios con más alumnos en la hoja (en empate, el primero en orden de lista)
    private function planDelGrupo(array $alumnos)
    {
        $conteo = [];
        $fila = [];
        foreach ($alumnos as $row) {
            $clave = $row->idPlan;
            $conteo[$clave] = ($conteo[$clave] ?? 0) + 1;
            $fila[$clave] = $fila[$clave] ?? $row;
        }
        arsort($conteo); // conserva el orden de llegada entre iguales

        return $fila[array_key_first($conteo)];
    }

    // Uid del firmante guardado en el acta del grupo; null si no se ha guardado. Sin predeterminados:
    // así lo impreso coincide con la nota de faltantes de faltantesActa
    private function uidFirmante($rol, $grupo)
    {
        $guardado = ['secretario' => $grupo->uidSecretario, 'presidente' => $grupo->uidPresidente, 'supervisor' => $grupo->uidSupervisor][$rol];

        return !empty($guardado) ? $guardado : null;
    }

    // Nombres de todos los firmantes del lote en una sola consulta
    private function nombresFirmantes(array $results)
    {
        $uids = [];
        foreach ($results as $row) {
            foreach (['secretario', 'presidente', 'supervisor'] as $rol) {
                $uids[] = $this->uidFirmante($rol, $row);
            }
        }

        return DB::table('persona')
            ->whereIn('uid', array_unique(array_filter($uids)))
            ->get(['uid', 'primerApellido', 'segundoApellido', 'nombre'])
            ->mapWithKeys(function ($p) {
                // Nombre como se firma: nombre(s) y apellidos, sin nulos
                return [$p->uid => trim(implode(' ', array_filter(array_map('trim', [$p->nombre, $p->primerApellido, $p->segundoApellido]))))];
            })
            ->all();
    }

    // Imagen del logotipo del grupo (grupos.logoSep guarda el nombre del archivo), igual que lo muestra la
    // pantalla de oferta: primero la imagen subida al catálogo de la API (storage/app/logotipos); si no la
    // tiene, la de /secciones/img/logos del sitio, donde están los logotipos anteriores al catálogo.
    // Regresa una ruta o '@'.contenido para TCPDF; null si el grupo no tiene logotipo o no se encontró.
    private function logoSep($archivo)
    {
        $archivo = trim((string) $archivo);
        // Solo un nombre de archivo de imagen: nunca una ruta ni una URL
        if (!preg_match('/^[A-Za-z0-9._-]+\.(png|jpe?g|gif)$/i', $archivo) || strpos($archivo, '..') !== false)
            return null;

        if (array_key_exists($archivo, $this->logosLeidos))
            return $this->logosLeidos[$archivo];

        $imagen = null;
        $ruta = 'logotipos/'.$archivo;
        if (DB::table('logotipos')->where('archivo', $archivo)->exists() && Storage::disk('local')->exists($ruta)) {
            $imagen = Storage::disk('local')->path($ruta);
        } elseif ($url = config('siaweb.logos_url', self::LOGOS_URL)) {
            try {
                $respuesta = Http::timeout(10)->get(rtrim($url, '/').'/'.rawurlencode($archivo));
                if ($respuesta->successful() && stripos((string) $respuesta->header('Content-Type'), 'image/') === 0)
                    $imagen = '@'.$respuesta->body();
            } catch (\Throwable $e) {
                // Sin conexión con el sitio: la hoja sale sin logotipo y queda el aviso abajo
            }
        }

        if ($imagen === null)
            Log::warning('No se encontró la imagen del logotipo del grupo: '.$archivo);

        return $this->logosLeidos[$archivo] = $imagen;
    }

    // Dibuja el logotipo del grupo dentro de la caja indicada (mm) sin deformarlo
    private function dibujaLogoGrupo($pdf, $archivo, $x, $y, $w, $h, $alineacion)
    {
        $imagen = $this->logoSep($archivo);
        if ($imagen)
            $pdf->Image($imagen, $x, $y, $w, $h, '', '', '', false, 300, '', false, false, 0, $alineacion);
    }

    public function generatePaseLista(Request $request){

        // Nivel, periodo, carrera y turno son obligatorios; semestre, grupo y asignatura filtran.
        // Sale una página por cada grupo + asignatura que cumpla los filtros (impresión en lote).
        $validator = $this->validaFiltrosImpresion($request);

         if ($validator->fails())
            return $this->returnEstatus('Error en la validación de los datos',400,$validator->errors());

        $orientation='P';
        $size='letter';
        $nameReport='paseLista'.'_'.mt_rand(100, 999).'.pdf';

        $results = $this->alumnosPorFiltros($request);

        // Rutas de las imágenes para el encabezado y pie
        $imagePathEnc = public_path('images/encPag.png');
        $imagePathPie = public_path('images/piePag.png');

        // Crear una nueva instancia de CustomTCPDF (encabezado/pie con imagen y
        // numeración de página "Página X de Y", igual que solicituDesfase() y
        // autorizacionImagen()).
        $pdf = new CustomTCPDF($orientation, PDF_UNIT, $size, true, 'UTF-8', false);

        // Configurar las rutas de las imágenes del encabezado y pie
        $pdf->setImagePaths($imagePathEnc, $imagePathPie, $orientation);

        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor('SIAWEB');

        // Establecer márgenes y auto-rotura de página
        $pdf->SetMargins(15, 20, 15); // Margenes
        $pdf->SetAutoPageBreak(FALSE, 0);
        $pdf->AddPage();
        // (El logo UAE ya no se dibuja aquí a mano: encPag.png trae el
        // escudo en la misma zona y se encimaba con él.)

        if (!empty($results)) {

            // Una página por grupo + asignatura (con grupo y asignatura sale una sola, como antes)
            $gruposDePagina = $this->agrupaPorGrupoAsignatura($results);

            $primeraPagina = true;

            foreach ($gruposDePagina as $resultsPagina) {

                if (!$primeraPagina) {
                    $pdf->AddPage(); // Salto de pagina entre asignaturas/grupos
                }
                $primeraPagina = false;

                $primerElemento = $resultsPagina[0];

                // El pase de lista solo lleva el escudo UAE del encabezado (encPag.png); el logotipo
                // elegido en el acta del grupo va únicamente en el acta de examen

                 // Generar la tabla HTML para los datos
                $html2 = '<table border="0" cellpadding="1" style ="font-family: Arial; font-size: 9pt; font-weight: bold; text-align: center; vertical-align: middle;">    
                    <tr>
                        <td style="width: 4cm;"></td>               
                        <td style="width: 12cm;">
                                                            UNIVERSIDAD ALVA EDISON<br>
                                                            DIRECCIÓN DE LICENCIATURAS-CLAVE SEP 21MSU1022U
                                                            </td>
                        <td></td>    
                    </tr>
                    <tr>  
                        <td style ="height: 1.2cm;"></td>                             
                        <td style ="height: 1.2cm; font-family: Arial; font-size: 7pt; font-weight: bold; text-align: center; vertical-align: middle;">LISTA DE EVALUACIÓN Y ASISTENCIAS PARCIALES</td>  
                        <td></td>            
                    </tr>
                    <tr>  
                        <td style="height: .6cm; width: 9cm; font-family: Arial; font-size: 7pt; font-weight: bold; text-align: left; vertical-align: middle;">ASIGNATURA O MATERIA: '.$primerElemento->idAsignatura.' - '.$primerElemento->NomAsig.'</td>             
                        <td style="height: .6cm; width: 3cm; font-family: Arial; font-size: 7pt; font-weight: bold; text-align: left; vertical-align: middle;">GRUPO: '.$primerElemento->grupo.'</td>
                        <td style="height: .6cm; width: 5cm; font-family: Arial; font-size: 7pt; font-weight: bold; text-align: left; vertical-align: middle;">SEMESTRE: '.$primerElemento->semestre.'</td>
                    </tr>
                    <tr>
                        <td style="height: .6cm; width: 7cm; font-family: Arial; font-size: 7pt; font-weight: bold; text-align: left; vertical-align: middle;">CARRERA: '.$primerElemento->carrera.'</td>               
                        <td style="height: .6cm; width: 3cm; font-family: Arial; font-size: 7pt; font-weight: bold; text-align: left; vertical-align: middle;">TURNO: '.$primerElemento->turno.'</td>
                        <td style="height: .6cm; width: 5cm; font-family: Arial; font-size: 7pt; font-weight: bold; text-align: left; vertical-align: middle;">No HRS.: '.$primerElemento->horas.'</td>
                    </tr>';         
                    $html2 .= '</table><br><br>';

                $html2 .= '<table border="0" cellpadding="0" style="font-size: 5.5pt; vertical-align: middle; text-align: center; line-height: .5cm; border-collapse: collapse;">  
                    <tr>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;" rowspan="2">No</td>
                        <td style="border:0.1mm solid #666; width: 1.4cm;" rowspan="2">UID</td>
                        <td style="border:0.1mm solid #666; width: 4cm;" rowspan="2">NOMBRE DEL ALUMNO</td>
                        <td style="border:0.1mm solid #666; width: 8.8cm;" colspan="22">ASISTENCIAS</td>
                        <td style="border:0.1mm solid #666; width: 1cm;" rowspan="2">FALTAS</td> 
                        <td style="border:0.1mm solid #666; width: 3cm;" colspan="2">CALIFICACIÓN</td>    
                    </tr>
                    <tr>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>

                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>

                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; height: .5cm; width: .4cm;"></td>
                        <td style="border:0.1mm solid #666; width: 1cm;">No</td>
                        <td style="border:0.1mm solid #666; width: 2cm;">LETRA</td>    
                    </tr>';
                $limite =0;
              
                foreach ($resultsPagina as $index2 => $row) {
                    $html2 .= '<tr><td style="border:0.1mm solid #666; height: .25cm;">'.($index2+1).'</td><td style="border:0.1mm solid #666;">'.' '.$row->uid.'</td><td style="border:0.1mm solid #666; text-align: left;">'.' '.$row->PrimerApellidoAl.' '.$row->SegundoapellidoAl.' '.$row->NombreAl.
                                '</td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td>
                                   <td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td>
                                   <td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td>
                                   <td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td>
                                   <td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td>
                                   <td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td><td style="border:0.1mm solid #666;"></td>
                                </tr>';
                    $limite = $index2+1;
                }

                $html2 .='</table>';
                $html2 .='<table border="0" cellpadding="0" style="font-size: 7pt;"><tr><td style="width: 5.9cm;"></td><td style="width: 6cm;"></td><td>APROVECHAMIENTO</td></tr>';
                $html2 .='<tr><td style="width: 5.9cm;font-size: 6pt;">PARCIAL No.</td><td style="width: 7cm;font-size: 7pt;">No. DE ALUMNOS APROBADOS<br>TOTAL ALUMNOS</td><td></td></tr>';
                $html2 .= '</table><br><br>';

                $html2 .='<table border="0" cellpadding="0" style="font-size: 6pt; border-collapse: collapse;">
                         <tr>
                            <td style="border:0.1mm solid #666; height: 1.5cm; width: 4.65cm;">ELABORÓ:</td>
                            <td style="border:0.1mm solid #666; width: 4.65cm;">REVISÓ:</td>
                            <td rowspan="2" style="border:0.1mm solid #666; width: 4.65cm;">FECHA:<br><br><br></td>
                            <td rowspan="2" style="border:0.1mm solid #666; width: 4.65cm;text-align: center; vertical-align: middle;font-weight: bold;"><br><br><br><br>UAEL01</td>
                         </tr>';
                $html2 .='<tr><td style="border:0.1mm solid #666; height: 0.5cm; width: 4.65cm;"></td>
                              <td style="border:0.1mm solid #666; height: 0.5cm; width: 4.65cm;"></td>
                              </tr></table>';

                // Escribir la tabla de esta pagina en el PDF
                $pdf->writeHTML($html2, true, false, true, false, '');
            }

            $filePath = storage_path('app/public/'.$nameReport);  // Ruta donde se guardará el archivo
           
            $pdf->Output($filePath, 'F');  // 'F' para guardar el archivo en el servidor
        
            // La respuesta conserva la forma de siempre: la liga del PDF en "message"
            if (file_exists($filePath)) {
                return $this->returnEstatus(config('siaweb.reportes_url').$nameReport, 200, null);
            }

            return $this->returnEstatus('Error al generar el reporte', 500, null);
        }

        return $this->returnEstatus('No hay alumnos inscritos con los filtros seleccionados', 404, null);
    }

    // Filtros comunes del pase de lista y del acta de examen
    private function validaFiltrosImpresion(Request $request)
    {
        return Validator::make($request->all(), [
            'nivel' => 'required|integer',
            'carrera' => 'required|integer',
            'periodo' => 'required|integer',
            'turno' => 'required|integer',
            'semestre' => 'nullable|integer',
            'grupo' => 'nullable|string|max:8',
            'asignatura' => 'nullable|string|max:255',
        ]);
    }

    private function alumnosPorFiltros(Request $request)
    {
        return $this->obtenerDatosAlumnos(
            $request->nivel, $request->carrera, $request->periodo,
            $request->asignatura, $request->grupo, $request->turno, $request->semestre
        );
    }

    // Agrupa los alumnos por grupo + asignatura, respetando el orden de la consulta
    private function agrupaPorGrupoAsignatura(array $results)
    {
        $paginas = [];
        foreach ($results as $fila) {
            $paginas[$fila->grupo.'|'.$fila->idAsignatura][] = $fila;
        }

        return array_values($paginas);
    }


    public function cuadroIncripcion(){

        $results = $this->obtenerAlumnos();
        $orientation='L';
        $size='Legal';
        $nameReport='cuadroInscripcion'.'_'.mt_rand(100, 999).'.pdf';
        // Crear una nueva instancia de CustomTCPDF (extendido de TCPDF)
        $pdf = new CustomTCPDSFormat($orientation, PDF_UNIT, array(216, 330), true, 'UTF-8', false);       
        $pdf->SetCreator(PDF_CREATOR);   
        $pdf->SetAuthor('SIAWEB');          
        // Establecer márgenes y auto-rotura de página
        $pdf->SetMargins(10, 4, 16); // Margenes 
        $pdf->SetAutoPageBreak(FALSE, 0);
        $pdf->AddPage();
        $pdf->Image('https://pruebas.siaweb.com.mx/images/logos/logoSEP05.png', 10, 5, 50);
        $pdf->Image('https://pruebas.siaweb.com.mx/images/logos/LogoUAE.png', 280, 5, 20);

        if (!empty($results)) {
                // Generar la tabla HTML para los datos
                $html2 = '<table border="0" cellpadding="1">  
                    <tr>
                        <td style="width: 5cm; height: 2cm;"></td>               
                        <td style="width: 22cm; font-family: Arial; font-size: 8pt; font-weight: bold; text-align: center; vertical-align: middle;">
                                                            SECRETARÍA DE EDUCACIÓN DEL ESTADO<br>
                                                    SUBSECRETARÍA DE EDUCACIÓN SUPERIOR<br>
                                                    DIRECCION DE EDUCACIÓN SUPERIOR PARTICULAR<br>
                                                    <b>UNIVERSIDAD ALVA EDISON</b><br>
                                                    <b>CUADRO DE INSCRIPCIÓN</b></td>
                <td></td>    
            </tr>';
        $html2 .= '</table><br><br>';
        $html2 .= '<table border="0.5" cellpadding="0" style="font-size: 8pt; vertical-align: middle; line-height: .5cm;">  
            <tr>
                <td style="height: .5cm; width: 24.2cm;" colspan="4"> NOMBRE DE LA CARRERA</td>
                <td style="width: 5.9cm;"> CLAVE:<b>21MSU1022U</b></td>
            </tr>
            <tr>    
                <td style="height: .5cm; width: 12cm;"> GRADO:</td>
                <td style="width: 3.5cm;"> GRUPO:</td>  
                <td style="width: 4.7cm;"> ZONA:</td>  
                <td style="width: 4cm;"> TURNO:</td>  
                <td> CICLO ESCOLAR:</td>      
            </tr>
            <tr>    
                <td style="height: .5cm; width: 12cm;"> MUNICIPIO: PUEBLA</td>
                <td style="width: 6.5cm;" colspan="2"> MODALIDAD:</td>  
                <td style="width: 5.7cm;"> RVOES:</td>    
                <td> FECHA:</td>       
            </tr>
        ';
        $html2 .= '</table><br><br>';
        $html2 .= '<table border="0.5" cellpadding="0" style="font-size: 7pt; vertical-align: middle; line-height: .5cm; text-align: center;">  
            <tr>    
                <td style="height: 1.2cm; width: .9cm; vertical-align: middle;"> NP</td>
                <td style="width: 3.9cm; vertical-align: middle;"> CURP</td>  
                <td style="width: 7.2cm; vertical-align: middle;"> APELLIDO PATERNO, APELLIDO MATERNO, NOMBRE (S) </td>  
                <td style="width: 1.7cm; vertical-align: middle;"> ACTA DE NACIMIENTO</td> 
                <td style="width: 1.7cm; vertical-align: middle;"> CURP</td>  
                <td style="width: 4.6cm; vertical-align: middle;"> CERTIFICADO DE ESTUDIOS DEL NIVEL INMEDIATO ANTERIOR</td> 
                <td style="width: 2.1cm; vertical-align: middle;"> EQUIVALENCIA DE ESTUDIOS</td> 
                <td style="width: 2cm; vertical-align: middle;"> REVALIDACIÓN DE ESTUDIOS</td> 
                <td style="width: 6cm; vertical-align: middle;"> OBSERVACIONES</td> 
        </tr>';

        for ($i =1; $i <= 19; $i++) 
        $html2 .= '<tr><td>'.$i.'</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>';

        $html2 .= '</table>';
        $html2 .= '<p style="font-size: 10pt; text-align: right;">PUEBLA , PUEBLA A ___________ DE ______________________ DE _________             </p>';
        $html2 .= '<br><br><br>';
        $html2 .= '<table border="0" style="font-size: 8pt; text-align: center; vertical-align: middle;">';
        $html2 .= ' <tr>
                    <td style="height: 1cm;"></td>
                    </tr>
                    <tr>
                    <td style="width: 9.4cm; text-align: center;">RESPONSABLE DE CONTROL ESCOLAR</td>
                    <td style="width: 9.4cm; text-align: center;">RECTOR DE LA ESCUELA</td>
                    <td style="text-align: center;">SUPERVISORA DE LA ZONA 021</td>
                    </tr>
                    <tr>
                    <td style="height: 2cm;"></td>
                    </tr>
                    <tr>
                    <td style="height: 1.2cm; width:9.4cm; text-align: center;">
                        <span style="border-top: .5px solid black; padding-top: 2px;">LAURA RODRIGUEZ TAPIA</span>
                    </td>
                    <td style="width:9.4cm; text-align: center;">
                        <span style="border-top: .5px solid black; padding-top: 2px;">JOSE LEÓN VAZQUEZ</span>
                    </td>
                    <td style="text-align: center;">
                       <span style="border-top: .5px solid black; padding-top: 2px;">MARIA DEL CARMEN LOBATO MIÑÓN</span>
                     </td>
                </tr>';        
                $html2 .= '</table>';

        
        // Escribir la tabla en el PDF
        $pdf->writeHTML($html2, true, false, true, false, '');
        $filePath = storage_path('app/public/'.$nameReport);  // Ruta donde se guardará el archivo
       
        $pdf->Output($filePath, 'F');  // 'F' para guardar el archivo en el servidor
    
        // Ahora puedes verificar si el archivo se ha guardado correctamente en la ruta especificada.
        if (file_exists($filePath)) {
            return response()->json([
                'status' => 200,  
                'message' => config('siaweb.reportes_url').$nameReport // Puedes devolver la ruta para fines de depuración
            ]);
        } else {
            return response()->json([
                'status' => 500,
                'message' => 'Error al generar el reporte'
            ]);
        }
        } else {
            return response()->json([
                'status' => 500,
                'message' => 'No existe el acta'
            ]);
        }   
    }

    public function solicituDesfase($nombre,$matricula,$uid){

        // Rutas de las imágenes para el encabezado y pie
        $imagePathEnc = public_path('images/encPag.png');
        $imagePathPie = public_path('images/piePag.png');

        $nameReport='solicitudDesfase'.'_'.mt_rand(100, 999).'.pdf';
        $pdf = new CustomTCPDF('P', PDF_UNIT, 'letter', true, 'UTF-8', false);

        // Configurar los encabezados, las rutas de las imágenes y otros parámetros
        $pdf->setImagePaths($imagePathEnc, $imagePathPie, 'P');
   
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor('SIAWEB');          
        // Establecer márgenes y auto-rotura de página
        $pdf->SetMargins(30, 10, 30); // Margenes 
        $pdf->SetAutoPageBreak(FALSE, 0);
        $pdf->AddPage();  

        $fecha = Carbon::now()->locale('es')->translatedFormat('d \d\e F \d\e Y');

        $imageUrl = 'https://pruebas.siaweb.com.mx/images/logos/logoSEP1617.png';
        $pdf->Image($imageUrl, 150, 10, 35);
            // Generar la tabla HTML para los datos
        $html = '<table border="0" cellpadding="1" style="font-family: Arial; font-size: 10pt;line-height: 1.5;">  
            <tr>
                <td colspan="3">
                <p style="text-align: right; line-height: 2;">  
                <b>Heroica Puebla de Zaragoza '.$fecha.'<br>Asunto: </b>Solicitud de desfase</p>
                </td>
            </tr>
            <tr>
                <td style="width: 5cm; height: 2cm;"></td>               
                <td style="width: 3cm; "></td>
                <td style="width: 15.5cm;"></td>
            </tr>
             <tr>
                <td style="height: 2cm;" colspan="3"><b>Jorge León Vázquez<br>Rector de Universidad Alva Edison</b>
                </td>               
            </tr>
            
            <tr>
                <td style="width: 14.5cm;" colspan="3">
                <p style="text-align: justify; line-height: 1.5;">
                Por medio de la presente reciba un cordial saludo, al mismo tiempo, le solicito de la manera más
                atenta me permita continuar estudiando, ya que por fecha de examen (es) extraordinario (s) incurro en
                violación de ciclos escolares, debido a ello la Dirección de Profesiones no admitirá mi expediente para 
                titulación a la conclusión de mis estudios universitarios. </p>
                <p style="text-align: justify; line-height: 1.5; text-indent: 20px;">
                    Por ello me comprometo a esperar al periodo de un año para mi inscripción ante la Dirección de Control
                Escolar de la Secretaría de Educación en el ciclo escolar _________________________, siendo consciente de que el termino
                de mi licenciatura será durante el ciclo escolar _________________________ si soy alumno regular ( no haberme dado de baja
                temporal ni haber reprobado alguna materia).
                <br><br>
                    Una vez concluida el programa de estudios y validado ante la Secretaría de Educación, llevaré a cabo mi
                tramite de titulación el cual tiene un periodo de entraga de diez a nueve meses.
                <br><br>
                    Nota: Me comprometo a asistir a todas las clases y obtener calificaciones aprobatorias, en caso de que no
                aprobar las materias durante el ciclo escolar _________________________, no se tendrá información que reportar y tendré que 
                reinscribirme a primer semestre durante el ciclo _________________________ sin ninguna responsabilidad para la Universidad.
                <br></p>
                <br>Nombre: '.$nombre.
                '<br>Matrícula: '.$matricula.
                '<br>UID: '.$uid.
                '<br>Grupo:    ____________________________________
                <br>Número de celular _____________________________ 
                </td>
                </tr>
                <tr>
                    <td colspan="3" style="height: 2cm;"></td>
                </tr>
                <tr>
                    <td style="width: 10cm;" colspan="2">Firma de conformidad Alumno</td>
                    <td>Firma de conformidad tutor</td>
                </tr>

            ';
        $html .= '</table>';  

        
        // Escribir la tabla en el PDF
        $pdf->writeHTML($html, true, false, true, false, '');
        $filePath = storage_path('app/public/'.$nameReport);  // Ruta donde se guardará el archivo
       
        $pdf->Output($filePath, 'F');  // 'F' para guardar el archivo en el servidor
    
        // Ahora puedes verificar si el archivo se ha guardado correctamente en la ruta especificada.
        if (file_exists($filePath)) {
            return response()->json([
                'status' => 200,  
                'message' => config('siaweb.reportes_url').$nameReport // Puedes devolver la ruta para fines de depuración
            ]);
        } else {
            return response()->json([
                'status' => 500,
                'message' => 'Error al generar el reporte'
            ]);
        }

    }

    public function circularEstudiantil(){
        $orientation='P';
        $size='letter';
        $nameReport='solicitudDesfase'.'_'.mt_rand(100, 999).'.pdf';

        $pdf = new CustomTCPDSFormat($orientation, PDF_UNIT, $size, true, 'UTF-8', false);       
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor('SIAWEB');          
        // Establecer márgenes y auto-rotura de página
        $pdf->SetMargins(30, 10, 30); // Margenes 
        $pdf->SetAutoPageBreak(FALSE, 0);
        $pdf->AddPage();
        $imageUrl = 'https://pruebas.siaweb.com.mx/images/logos/logoSEP1617.png';
        $pdf->Image($imageUrl, 150, 10, 35);
            // Generar la tabla HTML para los datos
        setlocale(LC_TIME, 'es_ES.UTF-8'); // Para sistemas con soporte UTF-8 en español
        date_default_timezone_set('America/Mexico_City'); // Asegura la zona horaria de México

        $fecha = strftime("%e de %B de %Y"); // Ejemplo: "26 de junio de 2025"
        $fecha = ucwords($fecha); // Opcional: capitaliza las palabras si lo deseas

        $html = '<table border="0" cellpadding="1" style="font-family: Arial; font-size: 10pt;line-height: 1.5;">  
            <tr>
                <td colspan="3">
                <p style="text-align: right; line-height: 2;">  
                <b>Heroica Puebla de Zaragoza a ' . $fecha . '<br>Asunto: </b>Solicitud de desfase</p>
                </td>
            </tr>
            <tr>
                <td style="width: 5cm; height: 2cm;"></td>               
                <td style="width: 3cm; "></td>
                <td style="width: 15.5cm;"></td>
            </tr>
             <tr>
                <td style="height: 2cm;" colspan="3"><b>Jorge León Vázquez<br>Rector de Universidad Alva Edison</b>
                </td>               
            </tr>
            
            <tr>
                <td style="width: 14.5cm;" colspan="3">
                <p style="text-align: justify; line-height: 2;">
                Por medio de la presente reciba un cordial saludo, al mismo tiempo, le solicito de la manera más
                atenta me permita continuar estudiando, ya que por fecha de examen (es) extraordinario (s) incurro en
                violación de ciclos escolares, debido a ello la Dirección de Profesiones no admitirá mi expediente para 
                titulación a la conclusión de mis estudios universitarios. </p>
                <p style="text-align: justify; line-height: 2; text-indent: 20px;">
                    Por ello me comprometo a esperar al periodo de un año para mi inscripción ante la Dirección de Control
                Escolar de la Secretaría de Educación en el ciclo escolar __________________________, siendo consciente de que el termino
                de mi licenciatura será durante el ciclo escolar __________________________ si soy alumno regular ( No haberme dado de baja
                temporal ni haber reprobado alguna materia).
                <br><br>
                    Una vez concluida el programa de estudios y validado ante la Secretaría de Educación, llevaré a cabo mi
                tramite de titulación el cual tiene un periodo de entrega de diez a nueve meses.
                <br><br>
                    Nota: Me comprometo a asistir a todas las clases y obtener calificaciones aprobatorias, en caso de que no
                aprobar las materias durante el ciclo escolar__________________________, no se tendrá información que reportar y tendre que 
                reinscribirme a primer semestre durante el ciclo __________________________ sin ninguna responsabilidad para la Universidad.
                <br></p>
                <br>Nombre:   ____________________________________
                <br>Matrícula:____________________________________
                <br>Grupo:    ____________________________________
                <br>Número de celular ____________________________ 
                </td>
                </tr>
                <tr>
                    <td colspan="3" style="height: 2cm;"></td>
                </tr>
                <tr>
                    <td style="width: 10cm;" colspan="2">Firma de conformidad Alumno</td>
                    <td>Firma de conformidad tutor</td>
                </tr>

            ';
        $html .= '</table>';  

        
        // Escribir la tabla en el PDF
        $pdf->writeHTML($html, true, false, true, false, '');
        $filePath = storage_path('app/public/'.$nameReport);  // Ruta donde se guardará el archivo
       
        $pdf->Output($filePath, 'F');  // 'F' para guardar el archivo en el servidor
    
        // Ahora puedes verificar si el archivo se ha guardado correctamente en la ruta especificada.
        if (file_exists($filePath)) {
            return response()->json([
                'status' => 200,  
                'message' => config('siaweb.reportes_url').$nameReport // Puedes devolver la ruta para fines de depuración
            ]);
        } else {
            return response()->json([
                'status' => 500,
                'message' => 'Error al generar el reporte'
            ]);
        }

    }

     public function autorizacionImagen($uid,$nombre,$programa,$tipo)
{
    $orientation = 'P';
    $size = 'letter';
    $nameReport = 'cartaAutorizacionImagen_' . mt_rand(100, 999) . '.pdf';

    // Rutas de las imágenes para el encabezado y pie
        $imagePathEnc = public_path('images/encPag.png');
        $imagePathPie = public_path('images/piePag.png');

        $pdf = new CustomTCPDF('P', PDF_UNIT, 'letter', true, 'UTF-8', false);

        // Configurar los encabezados, las rutas de las imágenes y otros parámetros
        $pdf->setImagePaths($imagePathEnc, $imagePathPie, 'P');
   
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor('SIAWEB');          
        // Establecer márgenes y auto-rotura de página
        $pdf->SetMargins(30, 10, 30); // Margenes 
        $pdf->SetAutoPageBreak(FALSE, 0);
        $pdf->AddPage();  

        $fecha = Carbon::now()->locale('es')->translatedFormat('d \d\e F \d\e Y');

        $imageUrl = 'https://pruebas.siaweb.com.mx/images/logos/logoSEP1617.png';
        $pdf->Image($imageUrl, 150, 10, 35);
      

    // Contenido del PDF en HTML
    $html = '
    <table border="0" cellpadding="1" style="font-family: Arial; font-size: 10pt; line-height: 1.5;">
      <tr><td colspan="3" style="height: 1.5cm;"></td></tr>
         
    <tr>
            <td colspan="3" style="text-align: right; line-height: 2;">
                <b>Heroica Puebla de Zaragoza a ' . $fecha . '<br>Asunto:</b> Autorización de uso de imagen y datos personales
            </td>
        </tr>
        <tr><td colspan="3" style="height: 1.5cm;"></td></tr>
        <tr>
            <td colspan="3" style="text-align: justify;">
                Por medio del presente escrito, <b>yo, el/la que suscribe y firma al calce</b> autorizo de manera
                expresa a la <b>Universidad Alva Edison (UAE)</b> a utilizar y difundir mi imagen (fotografías,
                videos y/o grabaciones de voz) en medios impresos, electrónicos, digitales, audiovisuales,
                en línea y fuera de línea, para fines de <b>promoción, comunicación y difusión</b> institucional,
                así como para la proyección de sus áreas, marcas, submarcas, servicios y productos, ya sea
                propios o asociados a la UAE, en todos los niveles educativos (medio superior, superior,
                posgrado, entre otros).
                <br><br>
                Esta autorización se otorga por el <b>tiempo que la institución considere necesario</b> de forma
                <b>totalmente gratuita</b>, sin que por ello se genere derecho a compensación económica alguna.
                Asimismo, me obligo a <b>no ceder ni permitir el uso de mi imagen con fines publicitarios</b>
                a ninguna otra institución educativa, pública o privada, mediante los medios mencionados
                anteriormente, salvo que cuente con la <b>autorización previa y por escrito de la UAE.</b>
                <br><br>
                En virtud de mi colaboración en proyectos institucionales presentes o futuros, <b>manifiesto
                mi voluntad de proporcionar a la UAE los siguientes datos personales</b>, para fines de
                identificación y contacto:
            </td>
        </tr>
        <tr>
            <td colspan="3">
            <br>
                <ul style="margin-top: 5px; margin-bottom: 5px;">
                    <li><strong>UID:</strong>'.$uid.'</li>
                    <li><strong>Nombre completo:</strong> '.$nombre.'</li>';
                    if($tipo =='alumno')
                        $html .= '<li><strong>Carrera:</strong> '.$programa.'</li>';

                    $html .= '<li><strong>Teléfono:</strong></li>
                    <li><strong>Correo electrónico:</strong></li>
                </ul>
            </td>
        </tr>
        <tr><td colspan="3" style="height: 1cm;"></td></tr>
        <tr>
            <td colspan="3" style="text-align: justify;">
            Finalmente, en caso de que solicite a la UAE el material fotográfico en el que aparezco, me 
<b>comprometo a no utilizarlo ni compartirlo con terceros</b> para fines publicitarios de 
instituciones educativas distintas, públicas o privadas, empresas o marcas de cualquier tipo. 
En caso de publicar dicho material en redes sociales, me obligo a <b>etiquetar a la 
Universidad Alva Edison (UAE) en cada publicación. </b>
            </td>
        </tr>       
    </table>';

    $html .= '<table border="0" style="font-size: 8pt; text-align: center; vertical-align: middle;">';
        $html .= '<tr>
                    <td style="width: 5cm; height: 1.5cm;"></td>
                    <td style="width: 7cm;"></td>
                    <td></td>
                  </tr>';
        $html .= '<tr>
                    <td style="width: 5cm; text-align: center;">
                    </td>
                    <td style="width: 7cm; text-align: center;">
                        <hr style="width: 4cm; border: 1px solid black; margin: 0;">
                    </td>
                    <td style="text-align: center;">
                    </td>
                </tr>';
        $html .= '<tr>
                    <td style="width: 3.5cm; text-align: center;"></td>
                    <td style="width: 7cm; text-align: center;">'.$nombre.'</td>
                    <td style="text-align: center;"></td>
                </tr>';
        $html .= '</table>';


    // Escribir HTML al PDF
    $pdf->writeHTML($html, true, false, true, false, '');

    // Guardar el archivo en el servidor
    $filePath = storage_path('app/public/' . $nameReport);
    $pdf->Output($filePath, 'F');

    // Devolver la respuesta
    if (file_exists($filePath)) {
        return response()->json([
            'status' => 200,
            'message' => config('siaweb.reportes_url') . $nameReport
        ]);
    } else {
        return response()->json([
            'status' => 500,
            'message' => 'Error al generar el reporte'
        ]);
    }
}


}
