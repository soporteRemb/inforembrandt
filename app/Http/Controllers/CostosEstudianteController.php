<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\FichaCostoEstudiante;
use App\Models\PensionEstudiante;
use App\Models\OtroCostoEstudiante;
use App\Models\MovimientoCarteraEstudiante;
use App\Models\ReciboPago;
use App\Models\AsignacionCostosEstudiante;


use App\Services\Financiero\ResumenCuentaEstudianteService;
use App\Services\Financiero\Pagos\SincronizacionCarteraEstudianteService;
use App\Services\Financiero\Pagos\HistorialPagosService;
use App\Services\Financiero\Pagos\CalcularValorVigenteObligacionService;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CostosEstudianteController extends Controller
{
    public function index(Student $student)
    {
        $student->load([
            'sede',
            'periodoLectivo',
            'course',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Datos administrativos de la ficha
        |--------------------------------------------------------------------------
        | La ficha sigue guardando tipo de pago, pagaré, observaciones y otros
        | datos administrativos, pero los valores causados se leen de cartera.
        */
        $ficha = FichaCostoEstudiante::firstOrCreate(
            [
                'student_id' => $student->id,
                'periodo_lectivo_id' => $student->periodo_lectivo_id,
            ],
            [
                'sede_id' => $student->sede_id,
                'tipo_pago' => 'PRIVADO',
                'mes_causado' => 'MARZO',
                'saldo_anterior' => 0,
                'matricula' => 0,
                'costos_academicos' => 0,
                'deudas' => 0,
                'otras_deudas' => 0,
                'abonos' => 0,
                'total_deuda' => 0,
                'pension_inicial' => 0,
                'pagare_no' => 0,
                'observaciones' => null,
            ]
        );

        $asignacionCostos = AsignacionCostosEstudiante::query()
            ->where('student_id', $student->id)
            ->where('periodo_lectivo_id', $student->periodo_lectivo_id)
            ->first();

        $otrosCostosAsignados = OtroCostoEstudiante::query()
            ->with('conceptoCobro')
            ->where('ficha_costo_estudiante_id', $ficha->id)
            ->get();

        $conceptoPlataforma = $otrosCostosAsignados->first(
            function ($otroCosto) {
                $descripcion = Str::upper(
                    Str::ascii(
                        trim($otroCosto->conceptoCobro?->descripcion ?? '')
                    )
                );

                $descripcion = preg_replace('/\s+/', ' ', $descripcion);

                return $descripcion === 'PLATAFORMA DE COMUNICACION';
            }
        );

        $conceptoPoliza = $otrosCostosAsignados->first(
            function ($otroCosto) {
                $descripcion = Str::upper(
                    Str::ascii(
                        trim($otroCosto->conceptoCobro?->descripcion ?? '')
                    )
                );

                $descripcion = preg_replace('/\s+/', ' ', $descripcion);

                return $descripcion === 'POLIZA DE SEGURO ESTUDIANTIL';
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Fuente única de valores económicos
        |--------------------------------------------------------------------------
        */
        $movimientos = MovimientoCarteraEstudiante::query()
            ->with([
                'conceptoCobro',
                'aplicacionesPago.reciboPago',
            ])
            ->where('student_id', $student->id)
            ->where('sede_id', $student->sede_id)
            ->where(
                'periodo_lectivo_id',
                $student->periodo_lectivo_id
            )
            ->where('tipo_movimiento', 'causacion')
            ->where('estado', 'activo')
            ->orderByRaw('mes_numero IS NULL')
            ->orderBy('mes_numero')
            ->orderBy('concepto_cobro_id')
            ->get()
            ->map(function (MovimientoCarteraEstudiante $movimiento) {
                /*
                * Solo bloqueamos por pagos actualmente confirmados.
                * Las aplicaciones asociadas a recibos anulados permanecen
                * como trazabilidad, pero ya no representan un pago vigente.
                */
                $movimiento->tiene_pago_confirmado =
                    $movimiento->aplicacionesPago->contains(
                        fn ($aplicacion) =>
                            $aplicacion->reciboPago?->estado
                            === ReciboPago::ESTADO_CONFIRMADO
                    );

                $movimiento->valor_pagado_confirmado =
                    $movimiento->aplicacionesPago
                        ->filter(
                            fn ($aplicacion) =>
                                $aplicacion->reciboPago?->estado
                                === ReciboPago::ESTADO_CONFIRMADO
                        )
                        ->sum(
                            fn ($aplicacion) =>
                                (float) $aplicacion->valor_aplicado
                        );

                $calculo = app(CalcularValorVigenteObligacionService::class)->calcular($movimiento);
                $movimiento->valor_vigente_ficha = $calculo['valor_vigente'];
                $movimiento->tarifa_extemporanea_ficha = $calculo['tiene_tarifa_extemporanea'];

                return $movimiento;
            });

        /*
        |--------------------------------------------------------------------------
        | Clasificar los movimientos para las tarjetas
        |--------------------------------------------------------------------------
        */

        $movimientoSaldoAnterior = $movimientos->first(
            fn ($movimiento) =>
                $this->claseConcepto($movimiento) === 'SALDO ANTERIOR'
                && $movimiento->mes_numero === null
        );
        $movimientoMatricula = $movimientos->first(
            function (MovimientoCarteraEstudiante $movimiento) {
                $descripcion = Str::upper(
                    Str::ascii(
                        $movimiento->conceptoCobro?->descripcion
                        ?? $movimiento->descripcion
                        ?? ''
                    )
                );

                return str_contains($descripcion, 'MATRICULA');
            }
        );

        $movimientoCostosAcademicos = $movimientos->first(
            function (MovimientoCarteraEstudiante $movimiento) {
                $descripcion = Str::upper(
                    Str::ascii(
                        trim(
                            $movimiento->conceptoCobro?->descripcion
                            ?? $movimiento->descripcion
                            ?? ''
                        )
                    )
                );

                $descripcion = preg_replace('/\s+/', ' ', $descripcion);

                return $descripcion === 'PLATAFORMA DE COMUNICACION';
            }
        );

        $movimientoPoliza = $movimientos->first(
            function (MovimientoCarteraEstudiante $movimiento) {
                $descripcion = Str::upper(
                    Str::ascii(
                        trim(
                            $movimiento->conceptoCobro?->descripcion
                            ?? $movimiento->descripcion
                            ?? ''
                        )
                    )
                );

                $descripcion = preg_replace('/\s+/', ' ', $descripcion);

                return $descripcion === 'POLIZA DE SEGURO ESTUDIANTIL';
            }
        );

        $movimientosPension = $movimientos
            ->filter(
                function (MovimientoCarteraEstudiante $movimiento) {
                    $descripcion = Str::upper(
                        Str::ascii(
                            $movimiento->conceptoCobro?->descripcion
                            ?? $movimiento->descripcion
                            ?? ''
                        )
                    );

                    return str_contains($descripcion, 'PENSION');
                }
            )
            ->keyBy(
                fn (MovimientoCarteraEstudiante $movimiento) =>
                    (int) $movimiento->mes_numero
            );

        $otrosMovimientos = $movimientos
            ->filter(
                function (MovimientoCarteraEstudiante $movimiento) {
                    $descripcion = Str::upper(
                        Str::ascii(
                            $movimiento->conceptoCobro?->descripcion
                            ?? $movimiento->descripcion
                            ?? ''
                        )
                    );

                    $descripcion = preg_replace('/\s+/', ' ', trim($descripcion));

                    return ! str_contains($descripcion, 'MATRICULA')
                        && ! str_contains($descripcion, 'PENSION')
                        && $descripcion !== 'PLATAFORMA DE COMUNICACION'
                        && $descripcion !== 'POLIZA DE SEGURO ESTUDIANTIL'
                        && $descripcion !== 'SALDO ANTERIOR';
                }
            )
            ->values();
        $totalOtrosMovimientos = $otrosMovimientos->sum(
            fn (MovimientoCarteraEstudiante $movimiento) =>
                (float) $movimiento->valor_vigente_ficha
        );

        $otrosCostosPendientes = $otrosCostosAsignados
            ->filter(function ($otroCosto) use ($movimientos) {
                $descripcion = Str::upper(
                    Str::ascii(
                        trim(
                            $otroCosto->conceptoCobro?->descripcion
                            ?? $otroCosto->nombre_concepto
                            ?? ''
                        )
                    )
                );

                $descripcion = preg_replace('/\s+/', ' ', $descripcion);

                if ($descripcion !== 'GUIAS PEDAGOGICAS') {
                    return false;
                }

                return ! $movimientos->contains(
                    fn ($movimiento) =>
                        (int) $movimiento->concepto_cobro_id
                        === (int) $otroCosto->concepto_cobro_id
                );
            })
            ->values();



        /*
        |--------------------------------------------------------------------------
        | Meses causados
        |--------------------------------------------------------------------------
        */
        $mesesCausados = $movimientosPension
            ->keys()
            ->map(fn ($mes) => (int) $mes)
            ->values()
            ->toArray();

        $ultimoMesCausado = app(
            ResumenCuentaEstudianteService::class
        )->obtenerUltimoMesCausado($student);

        if ($ultimoMesCausado) {
            $ficha->update([
                'mes_causado' => strtoupper($ultimoMesCausado),
            ]);

            $ficha->refresh();
        }

        /*
        |--------------------------------------------------------------------------
        | Totales provenientes de cartera
        |--------------------------------------------------------------------------
        */
        $valorMatricula =
            (float) ($movimientoMatricula?->valor_vigente_ficha ?? 0);

        $valorCostosAcademicos =
            (float) ($movimientoCostosAcademicos?->valor_vigente_ficha ?? 0);

        $valorPoliza =
            (float) ($movimientoPoliza?->valor_vigente_ficha ?? 0);

        $valorPlataformaVisible = (float) (
            $movimientoCostosAcademicos?->valor_vigente_ficha
            ?? $conceptoPlataforma?->valor_personalizado
            ?? 0
        );

        $valorPolizaVisible = (float) (
            $movimientoPoliza?->valor_vigente_ficha
            ?? $conceptoPoliza?->valor_personalizado
            ?? 0
        );

        $totalPensiones = $movimientosPension->sum(
            fn ($movimiento) => (float) $movimiento->valor_vigente_ficha
        );

        $totalOtrosCostos = $otrosMovimientos->sum(
            fn ($movimiento) => (float) $movimiento->valor_vigente_ficha
        );

        $totalOtrosCostosPendientes = $otrosCostosPendientes->sum(
            fn ($otroCosto) => (float) $otroCosto->valor_personalizado
        );

        $totalOtrosCostosAsignadosVisible =
            $totalOtrosCostos + $totalOtrosCostosPendientes;

        $totalCausado =
            (float) ($movimientoSaldoAnterior?->valor_vigente_ficha ?? 0)
            + $valorMatricula
            + $valorCostosAcademicos
            + $valorPoliza
            + $totalPensiones
            + $totalOtrosCostos;



        /*
        |--------------------------------------------------------------------------
        | Resumen de pagos realizados
        |--------------------------------------------------------------------------
        | Usa el mismo servicio del historial de la pantalla Pagos.
        | Solo muestra recibos actualmente confirmados.
        */
        $historialPagos = app(
            HistorialPagosService::class
        )->consultar(
            studentId: (int) $student->id,
            sedeId: (int) $student->sede_id,
            periodoLectivoId: (int) $student->periodo_lectivo_id,
            estado: ReciboPago::ESTADO_CONFIRMADO,
            limite: 100,
        );

        $pagosRealizados = collect(
            $historialPagos['filas'] ?? []
        );

        $totalAbonos = $pagosRealizados->sum(
            fn (array $pago) => (float) ($pago['valor_pagado'] ?? 0)
        );

        // Separar visualmente los excedentes generados en los pagos.
        $pagosRealizados = $pagosRealizados
            ->flatMap(function (array $pago) {
                $valorRecibido = (float) ($pago['valor_pagado'] ?? 0);
                $saldoFavor = (float) ($pago['saldo_favor_generado'] ?? 0);

                if ($saldoFavor <= 0) {
                    return [$pago];
                }

                $valorConcepto = max(
                    0,
                    round($valorRecibido - $saldoFavor, 2)
                );

                $filas = [];

                if ($valorConcepto > 0) {
                    $pagoConcepto = $pago;
                    $pagoConcepto['valor_pagado'] = $valorConcepto;
                    $pagoConcepto['saldo_favor_generado'] = 0;

                    $filas[] = $pagoConcepto;
                }

                $pagoSaldoFavor = $pago;
                $pagoSaldoFavor['concepto'] = 'Saldo a favor generado';
                $pagoSaldoFavor['mes'] = '';
                $pagoSaldoFavor['valor_pagado'] = $saldoFavor;
                $pagoSaldoFavor['es_saldo_favor_visual'] = true;

                $filas[] = $pagoSaldoFavor;

                return $filas;
            })
            ->values();

        $totalPensionesVisible = $totalPensiones;
        $totalOtrosCostosVisible = $totalOtrosCostos;

        $totalDeuda = $movimientos->sum(
            fn (MovimientoCarteraEstudiante $movimiento) =>
                (float) app(CalcularValorVigenteObligacionService::class)
                    ->calcular($movimiento)['saldo_pendiente']
        );

        return view('costos-estudiante.index', [
            'student' => $student,
            'ficha' => $ficha,
            'movimientoSaldoAnterior' => $movimientoSaldoAnterior,

            'movimientoMatricula' =>
                $movimientoMatricula,

            'movimientoCostosAcademicos' =>
                $movimientoCostosAcademicos,

            'movimientosPension' =>
                $movimientosPension,

            'otrosMovimientos' =>
                $otrosMovimientos,

            'mesesCausados' =>
                $mesesCausados,

            'valorMatricula' =>
                $valorMatricula,

            'valorCostosAcademicos' =>
                $valorCostosAcademicos,

            'movimientoPoliza' =>
                $movimientoPoliza,

            'conceptoPlataforma' =>
                $conceptoPlataforma,

            'conceptoPoliza' =>
                $conceptoPoliza,

            'valorPlataformaVisible' =>
                $valorPlataformaVisible,

            'valorPolizaVisible' =>
                $valorPolizaVisible,

            'otrosCostosPendientes' =>
                $otrosCostosPendientes,

            'totalOtrosCostosPendientes' =>
                $totalOtrosCostosPendientes,

            'totalOtrosCostosAsignadosVisible' =>
                $totalOtrosCostosAsignadosVisible,

            'totalPensiones' =>
                $totalPensiones,

            'totalOtrosCostos' =>
                $totalOtrosCostos,

            'totalOtrosMovimientos' =>
                $totalOtrosMovimientos,

            'totalDeuda' =>
                $totalDeuda,

            'totalAbonos' =>
                $totalAbonos,

            'pagosRealizados' =>
                $pagosRealizados,

            'asignacionCostos' =>
                $asignacionCostos,

            'totalPensionesVisible' =>
                $totalPensionesVisible,

            'totalOtrosCostosVisible' =>
                $totalOtrosCostosVisible,
        ]);
    }

    public function guardar(Request $request, Student $student)
    {
        $data = $request->validate([
            'tipo_pago' => ['nullable', 'string', 'max:50'],
            'saldo_anterior' => ['nullable', 'string'],
            'matricula' => ['nullable', 'string'],
            'costos_academicos' => ['nullable', 'string'],
            'poliza_seguro_estudiantil' => ['nullable', 'string'],
            'deudas' => ['nullable', 'string'],
            'otras_deudas' => ['nullable', 'string'],
            'abonos' => ['nullable', 'string'],
            'pension_inicial' => ['nullable', 'string'],
            'pagare_no' => ['nullable', 'string', 'max:50'],
            'observaciones' => ['nullable', 'string'],
            'pensiones' => ['nullable', 'array'],
            'otros_costos' => ['nullable', 'array'],
            'otros_movimientos' => ['nullable', 'array'],
            'pensiones.*' => ['nullable', 'string'],
            'otros_costos.*' => ['nullable', 'string'],
            'otros_movimientos.*' => ['nullable', 'string'],
        ]);

        return DB::transaction(function () use ($request, $student, $data) {
            $camposMoneda = [
                'saldo_anterior',
                'matricula',
                'costos_academicos',
                'poliza_seguro_estudiantil',
                'deudas',
                'otras_deudas',
                'abonos',
                'pension_inicial',
            ];

            foreach ($camposMoneda as $campo) {
                $limpio = preg_replace('/\D/', '', $data[$campo] ?? '0');
                $data[$campo] = number_format((float) $limpio, 2, '.', '');
            }

            $ficha = FichaCostoEstudiante::firstOrCreate(
                [
                    'student_id' => $student->id,
                    'periodo_lectivo_id' => $student->periodo_lectivo_id,
                ],
                [
                    'sede_id' => $student->sede_id,
                    'tipo_pago' => 'PRIVADO',
                    'mes_causado' => 'MARZO',
                ]
            );

            $asignacionCostos = AsignacionCostosEstudiante::query()
                ->where('student_id', $student->id)
                ->where('periodo_lectivo_id', $student->periodo_lectivo_id)
                ->first();
            $movimientos = $this->movimientosActivos($student);
            $otros = OtroCostoEstudiante::with('conceptoCobro')
                ->where('ficha_costo_estudiante_id', $ficha->id)->get();
            $sincronizador = app(SincronizacionCarteraEstudianteService::class);
            $movimientoSaldoAnterior = $movimientos->first(
                fn ($m) =>
                    $this->claseConcepto($m) === 'SALDO ANTERIOR'
                    && $m->mes_numero === null
            );

            $valorSaldoAnterior = (float) (
                $movimientoSaldoAnterior?->valor
                ?? $ficha->saldo_anterior
                ?? 0
            );

            if ($request->has('saldo_anterior') && ! $this->tieneTarifaExtemporanea($movimientoSaldoAnterior)) {
                $valorSaldoAnterior = (float) $data['saldo_anterior'];

                if ($movimientoSaldoAnterior) {
                    $valorSaldoAnterior = $this->actualizarMovimiento(
                        $student,
                        $movimientoSaldoAnterior,
                        $valorSaldoAnterior,
                        $sincronizador
                    );
                }
            }

            $data['saldo_anterior'] = $valorSaldoAnterior;
            $campos = [
                'matricula' => 'MATRICULA',
                'costos_academicos' => 'PLATAFORMA DE COMUNICACION',
                'poliza_seguro_estudiantil' => 'POLIZA DE SEGURO ESTUDIANTIL',
            ];
            foreach ($campos as $campo => $nombre) {
                $mov = $movimientos->first(fn ($m) => $this->claseConcepto($m) === $nombre);
                $otro = $otros->first(fn ($o) => $this->claseConcepto($o) === $nombre);
                $previo = (float) ($mov?->valor ?? $otro?->valor_personalizado
                    ?? ($campo === 'matricula' ? $asignacionCostos?->matricula : 0) ?? 0);
                $valor = $previo;
                if ($request->has($campo) && ! $this->tieneTarifaExtemporanea($mov) && ($mov || $otro || ($campo === 'matricula' && $asignacionCostos))) {
                    $valor = (float) $data[$campo];
                    if ($mov) {
                        $valor = $this->actualizarMovimiento($student, $mov, $valor, $sincronizador);
                    }
                    if ($otro) {
                        $this->guardarPersonalizado($otro, $valor);
                    }
                }
                $data[$campo] = $valor;
            }
            $valoresAsignados = [
                'saldo_anterior' => $data['saldo_anterior'],
                'matricula' => $data['matricula'],
                'costos_academicos' => $data['costos_academicos'],
            ];
            foreach ($this->columnasPensiones() as $mes => $columna) {
                if (! array_key_exists($mes, $data['pensiones'] ?? [])) {
                    continue;
                }
                $pension = PensionEstudiante::where('ficha_costo_estudiante_id', $ficha->id)
                    ->where('mes_numero', $mes)->first();
                $mov = $movimientos->first(fn ($m) => $this->claseConcepto($m) === 'PENSION' && (int) $m->mes_numero === $mes);
                if ((! $pension && ! $mov) || $this->tieneTarifaExtemporanea($mov)) {
                    continue;
                }
                $valor = $this->convertirMonedaAFloat($data['pensiones'][$mes]);
                if ($mov) {
                    if (! $this->tienePagoConfirmado($mov)) {
                        $sincronizador->sincronizarPension($student, $mes, $valor);
                    }
                    $valor = (float) $mov->refresh()->valor;
                }
                if ($pension) {
                    $this->guardarPersonalizado($pension, $valor);
                }
                $valoresAsignados[$columna] = $valor;
            }
            if ($asignacionCostos) {
                $asignacionCostos->update($valoresAsignados);
            }
            foreach ($data['otros_costos'] ?? [] as $id => $valor) {
                $otro = $otros->firstWhere('id', (int) $id);
                if (! $otro || preg_replace('/\s+/', ' ', Str::upper(Str::ascii(trim(
                    $otro->conceptoCobro?->descripcion ?? $otro->nombre_concepto ?? ''
                )))) !== 'GUIAS PEDAGOGICAS'
                    || $movimientos->contains(fn ($m) => (int) $m->concepto_cobro_id === (int) $otro->concepto_cobro_id)) {
                    continue;
                }
                $this->guardarPersonalizado($otro, $this->convertirMonedaAFloat($valor));
            }
            foreach ($data['otros_movimientos'] ?? [] as $id => $valor) {
                $mov = $movimientos->firstWhere('id', (int) $id);
                if (! $mov || $this->tieneTarifaExtemporanea($mov) || $this->claseConcepto($mov) !== 'OTRO' || $mov->mes_numero !== null
                    || ! $mov->concepto_cobro_id || $mov->tipo_concepto !== 'no_obligatorio') {
                    continue;
                }
                $efectivo = $this->actualizarMovimiento($student, $mov, $this->convertirMonedaAFloat($valor), $sincronizador);
                $otro = $otros->firstWhere('concepto_cobro_id', $mov->concepto_cobro_id);
                if ($otro) {
                    $this->guardarPersonalizado($otro, $efectivo);
                }
            }
            $ficha->update([
                'tipo_pago' => $data['tipo_pago'] ?? 'PRIVADO',
                'saldo_anterior' => $data['saldo_anterior'],
                'matricula' => $data['matricula'],
                'costos_academicos' => $data['costos_academicos'],
                'pension_inicial' => $data['pension_inicial'],
                'pagare_no' => $data['pagare_no'] ?? null,
                'observaciones' => $data['observaciones'] ?? null,
            ]);
            $this->actualizarTotalesFicha($student, $ficha, (float) $data['poliza_seguro_estudiantil']);

            return redirect()
                ->route('costos.estudiante', $student)
                ->with('success', 'Costos actualizados correctamente.');
        });
    }




    public function asignarCostos(Student $student)
    {
        $resultado = app(\App\Services\Financiero\AsignacionCostosEstudianteService::class)->asignar($student);

        return redirect()->route('costos.estudiante', $student)->with(
            'success',
            $resultado === 'asignado'
                ? 'Costos asignados correctamente.'
                : 'No se asignaron costos: el grado no tiene configuración.'
        );
    }

    private function movimientosActivos(Student $student)
    {
        return MovimientoCarteraEstudiante::with(['conceptoCobro', 'aplicacionesPago.reciboPago'])
            ->where('student_id', $student->id)
            ->where('sede_id', $student->sede_id)
            ->where('periodo_lectivo_id', $student->periodo_lectivo_id)
            ->where('tipo_movimiento', 'causacion')->where('estado', 'activo')->get();
    }

    private function claseConcepto($registro): string
    {
        $nombre = preg_replace('/\s+/', ' ', Str::upper(Str::ascii(trim(
            $registro->conceptoCobro?->descripcion ?? $registro->nombre_concepto ?? $registro->descripcion ?? ''
        ))));
        if ($nombre === 'SALDO ANTERIOR') return 'SALDO ANTERIOR';
        if (str_contains($nombre, 'MATRICULA')) return 'MATRICULA';
        if (str_contains($nombre, 'PENSION')) return 'PENSION';
        return in_array($nombre, ['PLATAFORMA DE COMUNICACION', 'POLIZA DE SEGURO ESTUDIANTIL'], true) ? $nombre : 'OTRO';
    }

    private function tieneTarifaExtemporanea(?MovimientoCarteraEstudiante $mov): bool
    {
        return $mov !== null && app(CalcularValorVigenteObligacionService::class)
            ->calcular($mov)['tiene_tarifa_extemporanea'];
    }

    private function tienePagoConfirmado(MovimientoCarteraEstudiante $mov): bool
    {
        return $mov->aplicacionesPago()->whereHas('reciboPago', fn ($q) => $q->where('estado', ReciboPago::ESTADO_CONFIRMADO))->exists();
    }

    private function actualizarMovimiento(Student $student, MovimientoCarteraEstudiante $mov, float $valor, SincronizacionCarteraEstudianteService $sincronizador): float
    {
        if (! $this->tienePagoConfirmado($mov) && $mov->concepto_cobro_id && $mov->mes_numero === null) {
            $sincronizador->sincronizarConcepto(student: $student, conceptoCobroId: (int) $mov->concepto_cobro_id, nuevoValor: $valor);
        }
        return (float) $mov->refresh()->valor;
    }

    private function guardarPersonalizado($registro, float $valor): void
    {
        if ((float) $registro->valor_personalizado === $valor && $registro->valor_personalizado !== null) return;
        $registro->update(['valor_personalizado' => $valor, 'modificado_manual' => $valor != (float) $registro->valor_base]);
    }

    private function columnasPensiones(): array
    {
        return [2 => 'pension_febrero', 3 => 'pension_marzo', 4 => 'pension_abril', 5 => 'pension_mayo', 6 => 'pension_junio', 7 => 'pension_julio', 8 => 'pension_agosto', 9 => 'pension_septiembre', 10 => 'pension_octubre', 11 => 'pension_noviembre'];
    }

    private function actualizarTotalesFicha(Student $student, FichaCostoEstudiante $ficha, float $poliza): void
    {
        $movimientos = $this->movimientosActivos($student);
        $deudas = $movimientos->filter(fn ($m) => $this->claseConcepto($m) === 'PENSION')->keyBy('mes_numero')->sum('valor');
        $otras = $movimientos->filter(fn ($m) => $this->claseConcepto($m) === 'OTRO')->sum('valor');
        $historial = app(HistorialPagosService::class)->consultar(studentId: (int) $student->id, sedeId: (int) $student->sede_id, periodoLectivoId: (int) $student->periodo_lectivo_id, estado: ReciboPago::ESTADO_CONFIRMADO, limite: 100);
        $abonos = collect($historial['filas'] ?? [])->sum(fn ($p) => (float) ($p['valor_pagado'] ?? 0));
        $mes = app(ResumenCuentaEstudianteService::class)->obtenerUltimoMesCausado($student);
        $ficha->update([
            'deudas' => $deudas, 'otras_deudas' => $otras, 'abonos' => $abonos,
            'mes_causado' => $mes ? strtoupper($mes) : $ficha->mes_causado,
            'total_deuda' => max(0, (float) $ficha->saldo_anterior + (float) $ficha->matricula + (float) $ficha->costos_academicos + $poliza + $deudas + $otras - $abonos),
        ]);
    }

    private function convertirMonedaAFloat(mixed $valor): float
    {
        if ($valor === null || trim((string) $valor) === '') {
            return 0;
        }

        $valorLimpio = str_replace(
            ['$', ' ', '.'],
            '',
            (string) $valor
        );

        $valorLimpio = str_replace(',', '.', $valorLimpio);

        return max(0, round((float) $valorLimpio, 2));
    }

}