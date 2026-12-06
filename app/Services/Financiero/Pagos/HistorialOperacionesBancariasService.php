<?php

namespace App\Services\Financiero\Pagos;

use App\Models\HistorialOperacionBancaria;
use App\Models\User;

use App\Services\Financiero\Pagos\Bancos\BloqueoImportacionBancoService;

class HistorialOperacionesBancariasService
{
    public function registrarExportacion(
        int $sedeId,
        int $periodoLectivoId,
        User $usuario,
        ?string $nombreArchivo,
        int $cantidadRegistros
    ): HistorialOperacionBancaria {
        return $this->registrar(
            sedeId: $sedeId,
            periodoLectivoId: $periodoLectivoId,
            usuario: $usuario,
            tipoOperacion: HistorialOperacionBancaria::EXPORTACION,
            nombreArchivo: $nombreArchivo,
            cantidadRegistros: $cantidadRegistros,
        );
    }

    public function registrarImportacion(
        int $sedeId,
        int $periodoLectivoId,
        User $usuario,
        ?string $nombreArchivo,
        int $cantidadRegistros
    ): ?HistorialOperacionBancaria {
        if ($cantidadRegistros <= 0) {
            return null;
        }

        return $this->registrar(
            sedeId: $sedeId,
            periodoLectivoId: $periodoLectivoId,
            usuario: $usuario,
            tipoOperacion: HistorialOperacionBancaria::IMPORTACION,
            nombreArchivo: $nombreArchivo,
            cantidadRegistros: $cantidadRegistros,
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Iniciar una importación bancaria
    |--------------------------------------------------------------------------
    */

    public function iniciarImportacion(
        int $sedeId,
        int $periodoLectivoId,
        User $usuario,
        ?string $nombreArchivo
    ): HistorialOperacionBancaria {
        return HistorialOperacionBancaria::create([
            'sede_id' => $sedeId,
            'periodo_lectivo_id' => $periodoLectivoId,
            'usuario_id' => $usuario->id,
            'nombre_usuario' => $usuario->name,
            'tipo_operacion' =>
                HistorialOperacionBancaria::IMPORTACION,
            'nombre_archivo' => $nombreArchivo,
            'cantidad_registros' => 0,
            'total_importado' => 0,
            'estado' =>
                HistorialOperacionBancaria::ESTADO_PROCESANDO,
            'created_at' => now(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Finalizar una importación bancaria
    |--------------------------------------------------------------------------
    */

    public function finalizarImportacion(
        int $historialId,
        bool $interrumpida = false
    ): void {
        \Illuminate\Support\Facades\DB::transaction(
            function () use (
                $historialId,
                $interrumpida
            ) {
                $historial = HistorialOperacionBancaria::query()
                    ->whereKey($historialId)
                    ->where(
                        'tipo_operacion',
                        HistorialOperacionBancaria::IMPORTACION
                    )
                    ->where(
                        'estado',
                        HistorialOperacionBancaria::ESTADO_PROCESANDO
                    )
                    ->lockForUpdate()
                    ->firstOrFail();

                $cantidad = $historial
                    ->pagosBancarios()
                    ->count();

                $total = $historial
                    ->pagosBancarios()
                    ->sum('total');

                if ($cantidad === 0) {
                    $historial->delete();

                    return;
                }

                $historial->update([
                    'cantidad_registros' => $cantidad,
                    'total_importado' => $total,
                    'estado' => $interrumpida
                        ? HistorialOperacionBancaria::ESTADO_INTERRUMPIDA
                        : HistorialOperacionBancaria::ESTADO_COMPLETADA,
                ]);
            },
            3
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Recuperar importaciones bancarias interrumpidas
    |--------------------------------------------------------------------------
    */

    public function recuperarImportacionesInterrumpidas(
        int $sedeId,
        int $periodoLectivoId
    ): int {
        return app(
            BloqueoImportacionBancoService::class
        )->ejecutar(
            sedeId: $sedeId,
            accion: function () use (
                $sedeId,
                $periodoLectivoId
            ) {
                $historiales = HistorialOperacionBancaria::query()
                    ->where('sede_id', $sedeId)
                    ->where(
                        'periodo_lectivo_id',
                        $periodoLectivoId
                    )
                    ->where(
                        'tipo_operacion',
                        HistorialOperacionBancaria::IMPORTACION
                    )
                    ->where(
                        'estado',
                        HistorialOperacionBancaria::ESTADO_PROCESANDO
                    )
                    ->orderBy('id')
                    ->pluck('id');

                $cantidad = 0;

                foreach ($historiales as $historialId) {
                    $this->finalizarImportacion(
                        historialId: (int) $historialId,
                        interrumpida: true,
                    );

                    $cantidad++;
                }

                return $cantidad;
            }
        );
    }

    protected function registrar(
        int $sedeId,
        int $periodoLectivoId,
        User $usuario,
        string $tipoOperacion,
        ?string $nombreArchivo,
        int $cantidadRegistros
    ): HistorialOperacionBancaria {
        return HistorialOperacionBancaria::create([
            'sede_id' => $sedeId,
            'periodo_lectivo_id' => $periodoLectivoId,
            'usuario_id' => $usuario->id,
            'nombre_usuario' => $usuario->name,
            'tipo_operacion' => $tipoOperacion,
            'nombre_archivo' => $nombreArchivo,
            'cantidad_registros' => $cantidadRegistros,
            'created_at' => now(),
        ]);
    }
}