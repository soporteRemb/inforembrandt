<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HistorialOperacionBancaria extends Model
{
    protected $table = 'historial_operaciones_bancarias';

    public $timestamps = false;

    public const EXPORTACION = 'exportacion';
    public const IMPORTACION = 'importacion';

    protected $fillable = [
        'sede_id',
        'periodo_lectivo_id',
        'usuario_id',
        'nombre_usuario',
        'tipo_operacion',
        'nombre_archivo',
        'cantidad_registros',
        'created_at',
    ];

    protected $casts = [
        'sede_id' => 'integer',
        'periodo_lectivo_id' => 'integer',
        'usuario_id' => 'integer',
        'cantidad_registros' => 'integer',
        'created_at' => 'datetime',
    ];
}