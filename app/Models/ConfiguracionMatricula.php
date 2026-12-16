<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfiguracionMatricula extends Model
{
    protected $table = 'configuraciones_matricula';

    protected $fillable = [
        'sede_id',
        'periodo_destino_id',
    ];

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function periodoDestino(): BelongsTo
    {
        return $this->belongsTo(
            PeriodoLectivo::class,
            'periodo_destino_id'
        );
    }
}