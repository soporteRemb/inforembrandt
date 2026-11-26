<?php

namespace App\Services\Financiero\Pagos\Bancos;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use DomainException;

class IdentificarEstudianteBancoService
{
    public function identificar(array $registro): object
    {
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

        $fechaPago = Carbon::parse($registro['fecha']);

        if ($codigo === '') {
            throw new DomainException(
                'Código institucional inválido.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Identificar la sede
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

        /*
        |--------------------------------------------------------------------------
        | Identificar al estudiante en todos sus periodos
        |--------------------------------------------------------------------------
        */

        $estudiantes = DB::table('students as e')
            ->join(
                'periodos_lectivos as p',
                'p.id',
                '=',
                'e.periodo_lectivo_id'
            )
            ->where('e.sede_id', $sede->id)
            ->where('p.sede_id', $sede->id)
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

        if ($estudiantes->isEmpty()) {
            throw new DomainException(
                'No se encontró un estudiante que coincida '
                . 'con el código, documento y sede del banco.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Buscar órdenes pendientes compatibles con el pago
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
            ->where('d.sede_id', $sede->id)
            ->where('o.estado', 'pendiente')
            ->where('d.estado', 'pendiente')
            ->where('o.metodo_pago', 'pse')
            ->where('o.created_at', '<=', $fechaPago)
            ->select(
                'd.student_id',
                'd.periodo_lectivo_id'
            )
            ->distinct()
            ->get();

        if ($ordenes->count() > 1) {
            throw new DomainException(
                'Existen órdenes pendientes en distintos '
                . 'periodos lectivos.'
            );
        }

        if ($ordenes->count() === 1) {
            $orden = $ordenes->first();

            $estudiante = $estudiantes->first(
                fn ($e) =>
                    (int) $e->id === (int) $orden->student_id
                    && (int) $e->periodo_lectivo_id
                        === (int) $orden->periodo_lectivo_id
            );

            if (! $estudiante) {
                throw new DomainException(
                    'El periodo de la orden no coincide '
                    . 'con el estudiante.'
                );
            }

            return $estudiante;
        }

        /*
        |--------------------------------------------------------------------------
        | Sin órdenes: identificar por año del pago bancario
        |--------------------------------------------------------------------------
        */

        $coincidencias = $estudiantes->filter(
            fn ($e) =>
                (string) $e->periodo === (string) $fechaPago->year
        )->values();

        if ($coincidencias->count() !== 1) {
            throw new DomainException(
                'No fue posible determinar inequívocamente '
                . 'el periodo lectivo del pago.'
            );
        }

        return $coincidencias->first();
    }
}