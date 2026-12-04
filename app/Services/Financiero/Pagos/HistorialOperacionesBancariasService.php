<?php

namespace App\Services\Financiero\Pagos;

use App\Models\HistorialOperacionBancaria;
use App\Models\User;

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