<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdministrativoInstitucional extends Model
{
    protected $table = 'administrativos_institucionales';

    protected $fillable = [
        'cargo',
        'nombre',
    ];

    public static function cargos(): array
    {
        return [
            'rector' => 'Rector(a)',
            'coordinacion_academica' => 'Coordinación Académica',
            'coordinacion_convivencia' => 'Coordinación de Convivencia',
        ];
    }

    public static function nombreCargo(string $cargo): string
    {
        return (string) static::query()
            ->where('cargo', $cargo)
            ->value('nombre');
    }
}