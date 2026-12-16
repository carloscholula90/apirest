<?php

namespace App\Models\escolar;

use Illuminate\Database\Eloquent\Model;

class Logotipo extends Model
{
    protected $table = 'logotipos';
    protected $primaryKey = 'idLogotipo';
    public $incrementing = true;
    public $timestamps = false;

    protected $fillable = [
        'descripcion',
        'archivo',
        'activo',
        'fechaAlta',
        'fechaModificacion',
    ];
}
