<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoBancario extends Model
{
    protected $table = 'pagos_bancarios';

    protected $fillable = [
        'operacion_pago_id',
        'id_banco',
        'no_pago',
        'fecha',
        'total',
        'id_cliente',
        'nombre_cliente',
        'apellido_cliente',
        'campo1',
        'campo2',
        'historial_operacion_bancaria_id',
        'reversado_en',
        'reversado_por',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'total' => 'decimal:2',
        'historial_operacion_bancaria_id' => 'integer',
        'reversado_en' => 'datetime',
        'reversado_por' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function operacionPago(): BelongsTo
    {
        return $this->belongsTo(
            OperacionPago::class,
            'operacion_pago_id'
        );
    }

    public function historialOperacionBancaria(): BelongsTo
    {
        return $this->belongsTo(
            HistorialOperacionBancaria::class,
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