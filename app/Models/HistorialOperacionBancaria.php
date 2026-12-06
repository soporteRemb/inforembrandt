<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HistorialOperacionBancaria extends Model
{
    protected $table = 'historial_operaciones_bancarias';

    public $timestamps = false;

    /*
    |--------------------------------------------------------------------------
    | Tipos de operación
    |--------------------------------------------------------------------------
    */

    public const EXPORTACION = 'exportacion';

    public const IMPORTACION = 'importacion';

    /*
    |--------------------------------------------------------------------------
    | Estados de importación
    |--------------------------------------------------------------------------
    */

    public const ESTADO_PROCESANDO = 'procesando';

    public const ESTADO_COMPLETADA = 'completada';

    public const ESTADO_INTERRUMPIDA = 'interrumpida';

    public const ESTADO_REVERSADA = 'reversada';

    /*
    |--------------------------------------------------------------------------
    | Campos
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'sede_id',
        'periodo_lectivo_id',
        'usuario_id',
        'nombre_usuario',
        'tipo_operacion',
        'nombre_archivo',
        'cantidad_registros',
        'created_at',
        'estado',
        'total_importado',
        'reversado_en',
        'reversado_por',
        'motivo_reversion',
    ];

    protected $casts = [
        'sede_id' => 'integer',
        'periodo_lectivo_id' => 'integer',
        'usuario_id' => 'integer',
        'cantidad_registros' => 'integer',
        'created_at' => 'datetime',
        'total_importado' => 'decimal:2',
        'reversado_en' => 'datetime',
        'reversado_por' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function pagosBancarios(): HasMany
    {
        return $this->hasMany(
            PagoBancario::class,
            'historial_operacion_bancaria_id'
        );
    }

    public function reversadoPor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'reversado_por'
        );
    }
}