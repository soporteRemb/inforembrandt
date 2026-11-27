<?php

namespace App\Services\Pagos;

use App\Models\ReciboPago;
use Illuminate\Support\Collection;

class HistorialPagosAcudienteService
{
    public function __construct(
        protected ZonaPagosService $zonaPagosService,
    ) {
    }

    protected function consultaRecibos(int $userId)
    {
        $studentIds = $this->zonaPagosService
            ->obtenerEstudiantesPermitidos($userId);

        return ReciboPago::query()
            ->whereIn('student_id', $studentIds)
            ->with([
                'student',
                'conceptoCobro',
                'formasPago.formaPago',
            ]);
    }

    public function obtenerRecibos(int $userId): Collection
    {
        return $this->consultaRecibos($userId)
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->get()
            ->groupBy('operacion_pago_id')
            ->map(
                fn (Collection $recibos) =>
                    $this->transformarRecibo($recibos)
            )
            ->values();
    }

    public function obtenerDetalle(
        int $userId,
        int $operacionId
    ): ?array {
        $recibos = $this->consultaRecibos($userId)
            ->where('operacion_pago_id', $operacionId)
            ->get();

        if ($recibos->isEmpty()) {
            return null;
        }

        return $this->transformarRecibo($recibos);
    }

    protected function nombreEstudiante($student): string
    {
        if (! $student) {
            return 'Estudiante';
        }

        return trim(implode(' ', array_filter([
            $student->primer_nombre,
            $student->segundo_nombre,
            $student->primer_apellido,
            $student->segundo_apellido,
        ])));
    }

    protected function transformarRecibo(
        Collection $recibos
    ): array {
        $primero = $recibos->first();

        $estudiantes = $recibos
            ->pluck('student')
            ->filter()
            ->unique('id')
            ->map(
                fn ($student) =>
                    $this->nombreEstudiante($student)
            )
            ->implode(', ');

        $metodos = $recibos
            ->flatMap(
                fn (ReciboPago $recibo) =>
                    $recibo->formasPago
            )
            ->map(
                fn ($forma) =>
                    $forma->formaPago?->nombre
            )
            ->filter()
            ->unique()
            ->implode(', ');

        $total = round(
            (float) $recibos->sum('valor_recibido'),
            2
        );

        $totalVigente = round(
            (float) $recibos
                ->where('estado', ReciboPago::ESTADO_CONFIRMADO)
                ->sum('valor_recibido'),
            2
        );

        $estado = $recibos->every(
            fn (ReciboPago $recibo) =>
                $recibo->estado === ReciboPago::ESTADO_ANULADO
        )
            ? ReciboPago::ESTADO_ANULADO
            : (
                $recibos->every(
                    fn (ReciboPago $recibo) =>
                        $recibo->estado === ReciboPago::ESTADO_CONFIRMADO
                )
                    ? ReciboPago::ESTADO_CONFIRMADO
                    : 'anulada_parcialmente'
            );

        return [
            'id' => (int) $primero->operacion_pago_id,

            'tipo' => 'recibo',

            'referencia' =>
                'Recibo N.º ' . $primero->numero_recibo,

            'fecha' =>
                $primero->fecha_pago?->format('d/m/Y h:i a'),

            'fecha_ordenamiento' =>
                $primero->fecha_pago?->timestamp ?? 0,

            'estudiantes' =>
                $estudiantes ?: '-',

            'metodo_pago' =>
                $metodos ?: 'Sin definir',

            'estado' => $estado,

            'subtotal' => $total,

            'total' => $total,
            'total_vigente' => $totalVigente,

            'detalles' => $recibos
                ->map(function (ReciboPago $recibo) {
                    return [
                        'id' => $recibo->id,

                        'student_id' => $recibo->student_id,

                        'estudiante' =>
                            $this->nombreEstudiante(
                                $recibo->student
                            ),

                        'concepto' =>
                            $recibo->conceptoCobro?->descripcion
                            ?? (
                                $recibo->tipo_registro
                                    === ReciboPago::TIPO_SALDO_FAVOR
                                    ? 'Saldo a favor'
                                    : 'Concepto de pago'
                            ),

                        'descripcion' => $recibo->detalle,

                        'mes' => $recibo->mes,

                        'valor_obligacion' =>
                            (float) $recibo->valor_vigente,

                        'saldo_al_seleccionar' =>
                            (float) $recibo->valor_vigente,

                        'valor_a_pagar' =>
                            (float) $recibo->valor_recibido,

                        'valor_aplicado' =>
                            (float) $recibo->valor_aplicado,

                        'descuento' =>
                            (float) $recibo->descuento,

                        'saldo_favor_generado' =>
                            (float) $recibo->saldo_favor_generado,

                        'estado' => $recibo->estado,
                    ];
                })
                ->values()
                ->toArray(),
        ];
    }
}