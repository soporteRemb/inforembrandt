<?php

namespace App\Services\Reportes\ResumenIngresos;

use App\Models\ReciboPago;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ResumenIngresosService
{
    /*
    |--------------------------------------------------------------------------
    | GENERAR RESUMEN DE INGRESOS
    |--------------------------------------------------------------------------
    */

    public function generar(
        int $sedeId,
        int $periodoLectivoId,
        string $fechaDesde,
        string $fechaHasta,
        string $tipoIngresos
    ): array {
        $registros = $this->obtenerRegistros(
            $sedeId,
            $periodoLectivoId,
            $fechaDesde,
            $fechaHasta,
            $tipoIngresos
        );

        return [
            'contexto' => [
                'sede_id' => $sedeId,
                'periodo_lectivo_id' => $periodoLectivoId,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
                'tipo_ingresos' => $tipoIngresos,
            ],

            'registros' => $registros->toArray(),

            'cantidad_registros' => $registros->count(),

            'total_ingresos' => round(
                $registros->sum('valor'),
                2
            ),

            'resumen_conceptos' => $this->resumir(
                $registros,
                'concepto_cobro_id',
                [
                    'codigo' => 'codigo_concepto',
                    'concepto' => 'concepto',
                ]
            ),

            'resumen_metodos_pago' => $this->resumir(
                $registros,
                'forma_pago_id',
                [
                    'metodo_pago' => 'banco',
                ]
            ),

            'resumen_usuarios' => $this->resumir(
                $registros,
                'usuario_id',
                [
                    'usuario' => 'operario',
                ]
            ),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | CONSULTAR REGISTROS DE INGRESOS
    |--------------------------------------------------------------------------
    */

    protected function obtenerRegistros(
        int $sedeId,
        int $periodoLectivoId,
        string $fechaDesde,
        string $fechaHasta,
        string $tipoIngresos
    ): Collection {
        $obligatorio = match ($tipoIngresos) {
            'internos' => true,
            'externos' => false,

            default => throw new \InvalidArgumentException(
                'El tipo de ingresos no es válido.'
            ),
        };

        $desde = Carbon::parse($fechaDesde)->startOfDay();
        $hasta = Carbon::parse($fechaHasta)->addDay()->startOfDay();

        $recibos = ReciboPago::query()
            ->with([
                'student.course',
                'conceptoCobro',
                'operacionPago.registradoPor',
            ])
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoLectivoId)
            ->where('created_at', '>=', $desde)
            ->where('created_at', '<', $hasta)
            ->whereHas(
                'conceptoCobro',
                fn ($query) => $query->where(
                    'obligatorio',
                    $obligatorio
                )
            )
            ->whereIn('estado', [
                ReciboPago::ESTADO_CONFIRMADO,
                ReciboPago::ESTADO_ANULADO,
            ])
            ->orderBy('created_at')
            ->orderBy('numero_recibo')
            ->orderBy('id')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Formas de pago asociadas
        |--------------------------------------------------------------------------
        */

        $formasPago = DB::table('recibos_formas_pago as rf')
            ->leftJoin(
                'formas_pago as fp',
                'fp.id',
                '=',
                'rf.forma_pago_id'
            )
            ->whereIn(
                'rf.recibo_pago_id',
                $recibos->pluck('id')
            )
            ->select([
                'rf.id',
                'rf.recibo_pago_id',
                'rf.forma_pago_id',
                'rf.valor',
                'rf.numero_referencia',
                'rf.fecha_consignacion',
                'fp.nombre as nombre_forma_pago',
            ])
            ->orderBy('rf.id')
            ->get()
            ->groupBy('recibo_pago_id');

        /*
        |--------------------------------------------------------------------------
        | Información bancaria original
        |--------------------------------------------------------------------------
        */

        $pagosBancarios = DB::table('pagos_bancarios')
            ->whereIn(
                'operacion_pago_id',
                $recibos->pluck('operacion_pago_id')->unique()
            )
            ->get()
            ->groupBy('operacion_pago_id');

        /*
        |--------------------------------------------------------------------------
        | Construir detalle del reporte
        |--------------------------------------------------------------------------
        */

        $registros = collect();

        foreach ($recibos as $recibo) {
            $estudiante = $recibo->student;
            $concepto = $recibo->conceptoCobro;
            $operacion = $recibo->operacionPago;
            $usuario = $operacion?->registradoPor;

            $formas = $formasPago->get(
                $recibo->id,
                collect()
            );

            $bancarios = $pagosBancarios->get(
                $recibo->operacion_pago_id,
                collect()
            );

            $anulado = $recibo->estado
                === ReciboPago::ESTADO_ANULADO;

            $esOtrosIngresos = $recibo->tipo_registro
                === ReciboPago::TIPO_OTROS_INGRESOS;

            $nombreEstudiante = $esOtrosIngresos
                ? ($operacion?->nombre_persona ?? '')
                : trim(
                    ($estudiante?->apellidos ?? '') . ' ' .
                    ($estudiante?->nombres ?? '')
                );

            $documento = $esOtrosIngresos
                ? ($operacion?->documento_persona ?? '')
                : ($estudiante?->documento ?? '');

            $curso = $esOtrosIngresos
                ? ($operacion?->curso_persona ?? '')
                : (
                    $estudiante?->course?->curso
                    ?? $estudiante?->course?->descripcion
                    ?? ''
                );

            foreach ($formas as $indice => $forma) {
                $pagoBancario = $bancarios->firstWhere(
                    'no_pago',
                    $forma->numero_referencia
                );

                $fechaPago = $pagoBancario?->fecha
                    ?? $forma->fecha_consignacion
                    ?? $recibo->created_at;

                $registros->push([
                    'numero' => $registros->count() + 1,

                    'recibo_id' => $recibo->id,

                    'fecha' => $recibo->created_at
                        ->format('d/m/Y'),

                    'hora' => $recibo->created_at
                        ->format('H:i:s'),

                    'recibo' => $recibo->numero_recibo,

                    'codigo' => $esOtrosIngresos
                        ? ''
                        : ($estudiante?->codigo ?? ''),

                    'documento' => $documento,

                    'nombre_alumno' => $nombreEstudiante,

                    'concepto_cobro_id' => $concepto->id,

                    'codigo_concepto' => $concepto->codigo,

                    'concepto' => trim(
                        $concepto->descripcion
                    ),

                    'valor' => $anulado
                        ? 0
                        : (float) $forma->valor,

                    'descuento' => $anulado || $indice > 0
                        ? 0
                        : (float) $recibo->descuento,

                    'curso' => $curso,

                    'consignacion' => filled(
                        $forma->numero_referencia
                    )
                        ? $forma->numero_referencia
                        : '0',

                    'fecha_pago' => Carbon::parse($fechaPago)
                        ->format('d/m/Y'),

                    'forma_pago_id' => $forma->forma_pago_id,

                    'banco' => $forma->nombre_forma_pago
                        ?? 'SIN MÉTODO DE PAGO',

                    'usuario_id' => $operacion?->registrado_por,

                    'operario' => $usuario?->name
                        ?? 'USUARIO NO DISPONIBLE',

                    'estado' => $recibo->estado,

                    'observaciones' => $esOtrosIngresos
                        ? 'Otros ingresos'
                        : '',
                ]);
            }
        }

        return $registros;
    }

    /*
    |--------------------------------------------------------------------------
    | CONSTRUIR RESÚMENES AGRUPADOS
    |--------------------------------------------------------------------------
    */

    protected function resumir(
        Collection $registros,
        string $campoAgrupacion,
        array $campos
    ): array {
        return $registros
            ->groupBy($campoAgrupacion)
            ->map(function (Collection $grupo) use ($campos) {
                $primero = $grupo->first();

                $resumen = [];

                foreach ($campos as $destino => $origen) {
                    $resumen[$destino] = $primero[$origen];
                }

                $resumen['cantidad_registros'] = $grupo->count();

                $resumen['total_ingresos'] = round(
                    $grupo->sum('valor'),
                    2
                );

                return $resumen;
            })
            ->values()
            ->toArray();
    }
}