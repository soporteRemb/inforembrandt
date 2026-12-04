<?php

namespace App\Http\Controllers;

use App\Models\PreMatriculaDocumento;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class PreMatriculaDocumentoController extends Controller
{
    public function ver(
        PreMatriculaDocumento $documento
    ): Response {

        $usuario = auth()->user();

        abort_unless(
            $usuario
            && $usuario->is_active
            && (
                ! $usuario->expires_at
                || ! now()->greaterThan($usuario->expires_at)
            ),
            403
        );

        $documento->loadMissing('preMatricula');

        $preMatricula = $documento->preMatricula;

        abort_unless(
            $preMatricula,
            404
        );

        /*
        |--------------------------------------------------------------------------
        | Usuario temporal
        |--------------------------------------------------------------------------
        |
        | Solo puede visualizar documentos de su propia pre-matrícula.
        |
        */

        // Permisos configurados desde Roles y Permisos.
        $puedeAdministrar = $usuario->can('ver_pre_matriculas');

        $puedeVerFormulario = $usuario->can(
            'diligenciar_formulario_pre_matricula'
        );

        $esPropietario = (int) $preMatricula->user_id
            === (int) $usuario->id;

        // Conservar la restricción del procedimiento temporal.
        if ($usuario->hasRole('temporal')) {
            abort_unless(
                $puedeVerFormulario && $esPropietario,
                403
            );
        } else {
            abort_unless(
                $puedeAdministrar
                || ($puedeVerFormulario && $esPropietario),
                403
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Verificar archivo privado
        |--------------------------------------------------------------------------
        */

        abort_unless(
            filled($documento->ruta_archivo)
            && Storage::disk('local')->exists(
                $documento->ruta_archivo
            ),
            404
        );

        /*
        |--------------------------------------------------------------------------
        | Entregar archivo al navegador
        |--------------------------------------------------------------------------
        */

        $contenido = Storage::disk('local')->get(
            $documento->ruta_archivo
        );

        return response(
            $contenido,
            200,
            [
                'Content-Type' =>
                    $documento->mime_type
                    ?: 'application/octet-stream',

                'Content-Disposition' =>
                    'inline; filename="' .
                    addslashes(
                        $documento->nombre_original
                    ) .
                    '"',

                'X-Content-Type-Options' =>
                    'nosniff',

                'Cache-Control' =>
                    'private, no-store, no-cache, must-revalidate',
            ]
        );
    }
}