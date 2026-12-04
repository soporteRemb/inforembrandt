<?php

namespace App\Services\Estudiantes;

use Illuminate\Database\Eloquent\Model;

class ProteccionCamposService
{
    /**
     * Registrar los campos modificados manualmente.
     *
     * Debe ejecutarse después de asignar los nuevos valores
     * al modelo y antes de guardarlo.
     */
    public function registrarCambiosManuales(Model $registro): array
    {
        if (! $registro->exists) {
            return [];
        }

        $cambios = $registro->getDirty();

        $protegidos = $registro->campos_protegidos ?? [];

        $camposRegistrados = [];

        foreach ($cambios as $campo => $valor) {
            if (! $registro->isFillable($campo)) {
                continue;
            }

            if (in_array($campo, ['campos_protegidos', 'documento'], true)) {
                continue;
            }

            $protegidos[$campo] = [
                'usuario_id' => auth()->id(),
                'fecha' => now()->toDateTimeString(),
            ];

            $camposRegistrados[] = $campo;
        }

        if (! empty($camposRegistrados)) {
            $registro->campos_protegidos = $protegidos;
        }

        return $camposRegistrados;
    }

    /**
     * Determinar si un campo está protegido.
     */
    public function estaProtegido(
        Model $registro,
        string $campo
    ): bool {
        return array_key_exists(
            $campo,
            $registro->campos_protegidos ?? []
        );
    }

    /**
     * Excluir los campos protegidos de una actualización
     * proveniente de una importación.
     */
    public function filtrarDatosImportacion(
        Model $registro,
        array $datos
    ): array {
        foreach ($registro->campos_protegidos ?? [] as $campo => $informacion) {
            unset($datos[$campo]);
        }

        return $datos;
    }
}