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
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'total' => 'decimal:2',
    ];

    public function operacionPago(): BelongsTo
    {
        return $this->belongsTo(
            OperacionPago::class,
            'operacion_pago_id'
        );
    }
}