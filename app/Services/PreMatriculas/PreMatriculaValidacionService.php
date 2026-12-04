<?php

namespace App\Services\PreMatriculas;

use App\Models\PreMatricula;
use App\Models\User;

class PreMatriculaValidacionService
{
    public function puedeDiligenciar(
        User $usuario,
        PreMatricula $preMatricula
    ): bool {
        // Verificar el permiso configurado desde Roles y Permisos.
        if (! $usuario->can('diligenciar_formulario_pre_matricula')) {
            return false;
        }

        // Verificar que la cuenta esté activa.
        if (! $usuario->is_active) {
            return false;
        }

        // Verificar que el formulario pertenezca al usuario.
        if ((int) $usuario->id !== (int) $preMatricula->user_id) {
            return false;
        }

        // Verificar la vigencia de la cuenta.
        if (
            $usuario->expires_at
            && now()->greaterThan($usuario->expires_at)
        ) {
            return false;
        }

        // Conservar el procedimiento anterior para usuarios temporales.
        if ($usuario->hasRole('temporal')) {
            return $preMatricula->estaPendiente()
                && ! $preMatricula->plazoVencido();
        }

        // Nuevo procedimiento para cualquier usuario autorizado.
        return true;
    }

    public function tieneResponsableCompleto(array $datos): bool
    {
        return $this->padreCompleto($datos)
            || $this->madreCompleta($datos)
            || $this->acudienteCompleto($datos);
    }

    public function padreCompleto(array $datos): bool
    {
        return $this->grupoCompleto($datos, [
            'padre_nombre',
            'padre_telefono',
            'padre_tipo_documento',
            'padre_documento',
        ]);
    }

    public function madreCompleta(array $datos): bool
    {
        return $this->grupoCompleto($datos, [
            'madre_nombre',
            'madre_telefono',
            'madre_tipo_documento',
            'madre_documento',
        ]);
    }

    public function acudienteCompleto(array $datos): bool
    {
        return $this->grupoCompleto($datos, [
            'acudiente_nombre',
            'acudiente_telefono',
            'acudiente_tipo_documento',
            'acudiente_documento',
        ]);
    }

    private function grupoCompleto(array $datos, array $campos): bool
    {
        foreach ($campos as $campo) {
            if (blank($datos[$campo] ?? null)) {
                return false;
            }
        }

        return true;
    }
}