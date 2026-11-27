<?php

namespace App\Services\Financiero\Pagos\Bancos;

use Illuminate\Support\Facades\DB;
use DomainException;

class IdentificarEstudianteBancoService
{
    public function identificar(
        array $registro,
        int $sedeId,
        int $periodoLectivoId
    ): object {
        $codigo = ltrim(
            trim((string) $registro['campo1']),
            '0'
        );

        $documento = trim(
            (string) $registro['id_cliente']
        );

        $codigoSede = trim(
            (string) $registro['campo2']
        );

        if ($codigo === '') {
            throw new DomainException(
                'Código institucional inválido.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validar sede del banco contra el contexto seleccionado
        |--------------------------------------------------------------------------
        */

        $sedes = DB::table('sedes')
            ->where('codigo', $codigoSede)
            ->where('activa', true)
            ->get();

        if ($sedes->count() !== 1) {
            throw new DomainException(
                'Código de sede inexistente o ambiguo.'
            );
        }

        $sede = $sedes->first();

        if ((int) $sede->id !== $sedeId) {
            throw new DomainException(
                'La sede del archivo bancario no coincide '
                . 'con la sede seleccionada.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validar periodo lectivo seleccionado
        |--------------------------------------------------------------------------
        */

        $periodo = DB::table('periodos_lectivos')
            ->where('id', $periodoLectivoId)
            ->where('sede_id', $sedeId)
            ->first();

        if (! $periodo) {
            throw new DomainException(
                'El periodo lectivo seleccionado no es válido.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Identificar al estudiante en sus diferentes periodos
        |--------------------------------------------------------------------------
        */

        $estudiantes = DB::table('students as e')
            ->join(
                'periodos_lectivos as p',
                'p.id',
                '=',
                'e.periodo_lectivo_id'
            )
            ->where('e.sede_id', $sedeId)
            ->where('p.sede_id', $sedeId)
            ->where('e.codigo', $codigo)
            ->where('e.documento', $documento)
            ->select(
                'e.id',
                'e.codigo',
                'e.documento',
                'e.sede_id',
                'e.periodo_lectivo_id',
                'e.estado',
                'p.nombre as periodo'
            )
            ->get();

        $coincidencias = $estudiantes
            ->filter(fn ($e) =>
                (int) $e->periodo_lectivo_id
                    === $periodoLectivoId
            )
            ->values();

        if ($coincidencias->isEmpty()) {
            throw new DomainException(
                'No se encontró al estudiante en el periodo '
                . 'lectivo seleccionado: '
                . $periodo->nombre . '.'
            );
        }

        if ($coincidencias->count() !== 1) {
            throw new DomainException(
                'Existe más de una coincidencia del estudiante '
                . 'en el periodo lectivo seleccionado.'
            );
        }

        $estudiante = $coincidencias->first();

        /*
        |--------------------------------------------------------------------------
        | Detectar órdenes pendientes en diferentes periodos
        |--------------------------------------------------------------------------
        */

        $ordenes = DB::table('ordenes_pago_detalles as d')
            ->join(
                'ordenes_pago as o',
                'o.id',
                '=',
                'd.orden_pago_id'
            )
            ->whereIn(
                'd.student_id',
                $estudiantes->pluck('id')
            )
            ->where('d.sede_id', $sedeId)
            ->whereIn('o.estado', [
                'pendiente',
                'procesando',
            ])
            ->where('d.estado', 'pendiente')
            ->where('o.metodo_pago', 'pse')
            ->select(
                'd.student_id',
                'd.periodo_lectivo_id'
            )
            ->distinct()
            ->get();

        $ordenesOtrosPeriodos = $ordenes
            ->filter(fn ($orden) =>
                (int) $orden->periodo_lectivo_id
                    !== $periodoLectivoId
            );

        if ($ordenesOtrosPeriodos->isNotEmpty()) {
            $periodosOtros = DB::table('periodos_lectivos')
                ->whereIn(
                    'id',
                    $ordenesOtrosPeriodos
                        ->pluck('periodo_lectivo_id')
                        ->unique()
                )
                ->pluck('nombre')
                ->implode(', ');

            throw new DomainException(
                'Conflicto de periodo lectivo. '
                . 'Periodo seleccionado: '
                . $periodo->nombre
                . '. El estudiante tiene órdenes pendientes '
                . 'o en procesamiento en otro periodo: '
                . $periodosOtros
                . '. Verifique antes de importar.'
            );
        }

        $ordenInconsistente = $ordenes->contains(
            fn ($orden) =>
                (int) $orden->student_id
                    !== (int) $estudiante->id
        );

        if ($ordenInconsistente) {
            throw new DomainException(
                'La orden de pago no coincide con el '
                . 'estudiante del periodo seleccionado.'
            );
        }

        return $estudiante;
    }
}