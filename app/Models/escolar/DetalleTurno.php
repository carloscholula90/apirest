<?php

namespace App\Models\escolar;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DetalleTurno extends Model
{
    use HasFactory;

    protected $table = 'dtlTurno';
    protected $primaryKey = 'idDtlTurno';
    protected $keyType = 'int';
    public $timestamps = false;
    public $incrementing = true;

    protected $fillable = [
        'idDtlTurno',
        'idTurno',
        'diaSemana',
        'horaInicio',
        'horaFin',
    ];

    /*
     * Días del turno. dtlTurno ya no tiene idNivel: los días aplican a todos los niveles, así que el
     * nivel se ignora (se conserva el parámetro para quien todavía lo pasa, como HorarioController).
     * Puede regresar vacío.
     */
    public static function paraNivel($idTurno, $idNivel = null)
    {
        return static::where('idTurno', $idTurno)->get();
    }
}
