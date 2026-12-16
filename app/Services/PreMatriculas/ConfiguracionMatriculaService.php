<?php

namespace App\Services\PreMatriculas;

use App\Models\ConfiguracionMatricula;
use App\Models\PeriodoLectivo;
use Illuminate\Validation\ValidationException;

class ConfiguracionMatriculaService
{
    /*
    |--------------------------------------------------------------------------
    | Consultar configuración vigente
    |--------------------------------------------------------------------------
    */

    public function obtenerConfiguracion(
        int $sedeId
    ): ?ConfiguracionMatricula {
        return ConfiguracionMatricula::query()
            ->where('sede_id', $sedeId)
            ->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener periodos disponibles
    |--------------------------------------------------------------------------
    */

    public function obtenerPeriodosDisponibles(
        int $sedeId
    ): array {
        $periodos = PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->orderByDesc('nombre')
            ->get();

        return $periodos
            ->filter(function ($periodo) use ($periodos) {

                $anio = (string) $periodo->nombre;

                if (! preg_match('/^\d{4}$/', $anio)) {
                    return false;
                }

                if ($periodo->estado !== 'abierto') {
                    return false;
                }

                $anioOrigen = (string) ((int) $anio - 1);

                return $periodos
                    ->where('nombre', $anioOrigen)
                    ->count() === 1
                    && $periodos
                        ->where('nombre', $anio)
                        ->count() === 1;
            })
            ->pluck('nombre', 'id')
            ->toArray();
    }

    /*
    |--------------------------------------------------------------------------
    | Validar periodos de matrícula
    |--------------------------------------------------------------------------
    */

    public function validarPeriodos(
        int $sedeId,
        int $periodoDestinoId
    ): array {
        $destino = PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->whereKey($periodoDestinoId)
            ->first();

        if (! $destino) {
            throw ValidationException::withMessages([
                'periodoMatriculaDestino' =>
                    'El periodo destino no pertenece a la sede seleccionada.',
            ]);
        }

        $anioDestino = (string) $destino->nombre;

        if (! preg_match('/^\d{4}$/', $anioDestino)) {
            throw ValidationException::withMessages([
                'periodoMatriculaDestino' =>
                    'El periodo destino debe corresponder a un año válido.',
            ]);
        }

        if ($destino->estado !== 'abierto') {
            throw ValidationException::withMessages([
                'periodoMatriculaDestino' =>
                    'El periodo destino de matrículas debe estar abierto.',
            ]);
        }

        $destinos = PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->where('nombre', $anioDestino)
            ->count();

        if ($destinos !== 1) {
            throw ValidationException::withMessages([
                'periodoMatriculaDestino' =>
                    'Existe más de un periodo lectivo para el año destino.',
            ]);
        }

        $anioOrigen = (string) ((int) $anioDestino - 1);

        $origenes = PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->where('nombre', $anioOrigen)
            ->get();

        if ($origenes->count() !== 1) {
            throw ValidationException::withMessages([
                'periodoMatriculaDestino' =>
                    "Debe existir un único periodo lectivo {$anioOrigen} en la sede seleccionada.",
            ]);
        }

        return [
            'origen' => $origenes->first(),
            'destino' => $destino,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener periodos configurados
    |--------------------------------------------------------------------------
    */

    public function obtenerPeriodosConfigurados(
        int $sedeId
    ): array {
        $configuracion = $this->obtenerConfiguracion(
            $sedeId
        );

        if (! $configuracion) {
            throw ValidationException::withMessages([
                'periodoMatriculaDestino' =>
                    'La sede no tiene configurado el periodo de matrículas. Verifique la configuración en Otros parámetros.',
            ]);
        }

        return $this->validarPeriodos(
            $sedeId,
            (int) $configuracion->periodo_destino_id
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar configuración
    |--------------------------------------------------------------------------
    */

    public function guardarConfiguracion(
        int $sedeId,
        int $periodoDestinoId
    ): ConfiguracionMatricula {
        $this->validarPeriodos(
            $sedeId,
            $periodoDestinoId
        );

        return ConfiguracionMatricula::updateOrCreate(
            [
                'sede_id' => $sedeId,
            ],
            [
                'periodo_destino_id' => $periodoDestinoId,
            ]
        );
    }
}