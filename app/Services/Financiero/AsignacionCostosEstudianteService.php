<?php

namespace App\Services\Financiero;

use App\Models\Student;
use App\Models\FichaCostoEstudiante;
use App\Models\AsignacionConcepto;
use App\Models\PensionEstudiante;
use App\Models\OtroCostoEstudiante;
use App\Models\CostoMoraEstudiante;
use App\Models\MovimientoCarteraEstudiante;
use App\Models\ReciboPago;
use App\Models\AsignacionCostosEstudiante;


use App\Services\Financiero\Pagos\HistorialPagosService;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class AsignacionCostosEstudianteService
{
    public function asignar(Student $student, bool $soloPendientes = false): string
    {
        return DB::transaction(function () use ($student, $soloPendientes) {
            $student = Student::query()->lockForUpdate()->findOrFail($student->id);
            if ($soloPendientes && $student->estado !== 'activo') {
                return 'inactivo';
            }
            if ($soloPendientes && AsignacionCostosEstudiante::where('student_id', $student->id)
                ->where('periodo_lectivo_id', $student->periodo_lectivo_id)->exists()) {
                return 'omitido';
            }
            $student->load(['course']);
            if (! $student->course || trim((string) $student->course->grado) === '') {
                return 'sin_configuracion';
            }

            $gradoEstudiante = trim((string) ($student->course?->grado ?? ''));

            $asignaciones = AsignacionConcepto::with('conceptoCobro')
                ->where('sede_id', $student->sede_id)
                ->where('periodo_lectivo_id', $student->periodo_lectivo_id)
                ->where('activo', true)
                ->where(function ($query) use ($gradoEstudiante) {
                    $query->where('grado', $gradoEstudiante)
                        ->orWhereRaw('LOWER(TRIM(grado)) = ?', ['todos']);
                })
                ->orderByRaw(
                    'CASE WHEN grado = ? THEN 0 ELSE 1 END',
                    [$gradoEstudiante]
                )
                ->orderBy('orden')
                ->get()
                ->unique('concepto_cobro_id')
                ->filter(function ($asignacion) {
                    $nombre = preg_replace('/\s+/', ' ', Str::upper(Str::ascii(trim(
                        $asignacion->conceptoCobro?->descripcion ?? ''
                    ))));

                    return in_array($nombre, [
                        'MATRICULA', 'PENSION', 'PENSIONES',
                        'PLATAFORMA DE COMUNICACION',
                        'POLIZA DE SEGURO ESTUDIANTIL',
                        'GUIAS PEDAGOGICAS',
                    ], true);
                })
                ->values();

            if ($asignaciones->isEmpty()) {
                return 'sin_configuracion';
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

            $meses = [
                2 => 'Febrero',
                3 => 'Marzo',
                4 => 'Abril',
                5 => 'Mayo',
                6 => 'Junio',
                7 => 'Julio',
                8 => 'Agosto',
                9 => 'Septiembre',
                10 => 'Octubre',
                11 => 'Noviembre',
            ];
            $movimientos = $this->movimientosActivos($student);
            $hayCambioDeGrado = $movimientos->contains(
                fn ($mov) =>
                    filled($mov->grado)
                    && trim((string) $mov->grado) !== $gradoEstudiante
            );
            if (! $soloPendientes && $hayCambioDeGrado) {
                $this->reasignarCausacionesPorGrado($student, $ficha, $asignaciones, $movimientos);
                $movimientos = $this->movimientosActivos($student);
            }
            $anterior = AsignacionCostosEstudiante::where('student_id', $student->id)
                ->where('periodo_lectivo_id', $student->periodo_lectivo_id)->first();
            $valoresPensiones = [];
            $valorMatricula = (float) ($anterior?->matricula ?? 0);
            $valorPension = 0;
            $valorCostosAcademicos = 0;
            $valorPoliza = 0;
            foreach ($asignaciones as $asignacion) {
                $descripcion = Str::upper(
                    Str::ascii(
                        trim($asignacion->conceptoCobro?->descripcion ?? '')
                    )
                );

                $descripcion = preg_replace('/\s+/', ' ', $descripcion);
                $valor = (int) $asignacion->tarifa_ordinaria;

                if (str_contains($descripcion, 'MATRICULA')) {
                    $mov = $movimientos->first(fn ($m) => $this->claseConcepto($m) === 'MATRICULA');
                    $valorMatricula = (float) ($mov?->valor ?? $valor);
                    continue;
                }

                if (str_contains($descripcion, 'PENSION')) {
                    $valorPension = $valor;

                    foreach ($meses as $numero => $mes) {
                        $pension = PensionEstudiante::firstOrNew([
                            'ficha_costo_estudiante_id' => $ficha->id,
                            'mes_numero' => $numero,
                        ]);
                        $mov = $movimientos->first(fn ($m) => $this->claseConcepto($m) === 'PENSION' && (int) $m->mes_numero === $numero);
                        $personalizado = $mov?->valor ?? ($pension->exists && $pension->modificado_manual ? $pension->valor_personalizado : $valorPension);
                        $pension->mes = $mes;
                        $pension->valor_base = $valorPension;
                        $pension->valor_personalizado = $personalizado;
                        $pension->modificado_manual = (bool) $pension->modificado_manual
                            || (! $hayCambioDeGrado && (float) $personalizado != $valorPension);
                        $pension->save();
                        $valoresPensiones[$this->columnasPensiones()[$numero]] = $personalizado;
                    }

                    continue;
                }

                if ($descripcion === 'PLATAFORMA DE COMUNICACION') {
                    $plataforma = OtroCostoEstudiante::firstOrNew([
                        'ficha_costo_estudiante_id' => $ficha->id,
                        'concepto_cobro_id' => $asignacion->concepto_cobro_id,
                    ]);

                    $modificadoManual = $plataforma->exists
                        && (bool) $plataforma->modificado_manual;

                    $plataforma->nombre_concepto =
                        $asignacion->conceptoCobro?->descripcion ?? 'Plataforma de comunicación';

                    $plataforma->valor_base = $valor;

                    if (! $modificadoManual) {
                        $plataforma->valor_personalizado = $valor;
                        $plataforma->modificado_manual = false;
                    }

                    $mov = $movimientos->first(fn ($m) => (int) $m->concepto_cobro_id === (int) $asignacion->concepto_cobro_id && $m->mes_numero === null);
                if ($mov) {
                    $plataforma->valor_personalizado = $mov->valor;
                    $plataforma->modificado_manual = $modificadoManual
                        || (! $hayCambioDeGrado && (float) $mov->valor != $valor);
                }
                $plataforma->save();

                    $valorCostosAcademicos = (float) $plataforma->valor_personalizado;

                    continue;
                }


                $otroCosto = OtroCostoEstudiante::firstOrNew([
                    'ficha_costo_estudiante_id' => $ficha->id,
                    'concepto_cobro_id' => $asignacion->concepto_cobro_id,
                ]);

                $modificadoManual = $otroCosto->exists
                    && (bool) $otroCosto->modificado_manual;

                $otroCosto->nombre_concepto =
                    $asignacion->conceptoCobro?->descripcion ?? 'Concepto';

                $otroCosto->valor_base = $valor;

                if (! $modificadoManual) {
                    $otroCosto->valor_personalizado = $valor;
                    $otroCosto->modificado_manual = false;
                }

                $mov = $movimientos->first(fn ($m) => (int) $m->concepto_cobro_id === (int) $asignacion->concepto_cobro_id && $m->mes_numero === null);
                if ($mov) {
                    $otroCosto->valor_personalizado = $mov->valor;
                    $otroCosto->modificado_manual = $modificadoManual
                        || (! $hayCambioDeGrado && (float) $mov->valor != $valor);
                }
                $otroCosto->save();

                if ($descripcion === 'POLIZA DE SEGURO ESTUDIANTIL') {
                    $valorPoliza = (float) $otroCosto->valor_personalizado;
                }
            }

            foreach ($meses as $numero => $mes) {
                CostoMoraEstudiante::firstOrCreate(
                    [
                        'ficha_costo_estudiante_id' => $ficha->id,
                        'mes_numero' => $numero,
                    ],
                    [
                        'mes' => $mes,
                        'valor_mora' => 0,
                        'modificado_manual' => false,
                    ]
                );
            }

            $valorMatricula = (float) ($movimientos->first(fn ($m) => $this->claseConcepto($m) === 'MATRICULA')?->valor ?? $valorMatricula);
            $otros = OtroCostoEstudiante::with('conceptoCobro')->where('ficha_costo_estudiante_id', $ficha->id)->get();
            foreach (['PLATAFORMA DE COMUNICACION', 'POLIZA DE SEGURO ESTUDIANTIL'] as $nombre) {
                $mov = $movimientos->first(fn ($m) => $this->claseConcepto($m) === $nombre);
                $otro = $otros->first(fn ($o) => $this->claseConcepto($o) === $nombre);
                $efectivo = (float) ($mov?->valor ?? $otro?->valor_personalizado ?? 0);
                if ($nombre === 'PLATAFORMA DE COMUNICACION') {
                    $valorCostosAcademicos = $efectivo;
                } else {
                    $valorPoliza = $efectivo;
                }
            }
            $ficha->update([
                'matricula' => $valorMatricula,
                'costos_academicos' => $valorCostosAcademicos,
                'pension_inicial' => $valorPension,
            ]);
            $this->actualizarTotalesFicha($student, $ficha, $valorPoliza);

            AsignacionCostosEstudiante::updateOrCreate(
                [
                    'student_id' => $student->id,
                    'periodo_lectivo_id' => $student->periodo_lectivo_id,
                ],
                [
                    'sede_id' => $student->sede_id,

                    'saldo_anterior' => (float) ($ficha->saldo_anterior ?? 0),

                    'matricula' => $valorMatricula,
                    'costos_academicos' => $valorCostosAcademicos,

                    ...$valoresPensiones,

                    'otros_costos_academicos' => 0,
                ]
            );

            return 'asignado';
        });
    }


    private function reasignarCausacionesPorGrado(Student $student, FichaCostoEstudiante $ficha, $asignaciones, $movimientos): void
    {
        $grado = trim((string) $student->course->grado);
        foreach ($movimientos as $original) {
            if (! filled($original->grado) || trim((string) $original->grado) === $grado) {
                continue;
            }
            $nueva = $asignaciones->firstWhere('concepto_cobro_id', $original->concepto_cobro_id);
            if (! $nueva || $nueva->tarifa_ordinaria === null || (float) $nueva->tarifa_ordinaria < 0) {
                continue;
            }
            $mov = MovimientoCarteraEstudiante::query()->lockForUpdate()->findOrFail($original->id);
            // Conservar incluso aplicaciones anuladas: pueden intervenir en consultas históricas.
            if ($mov->estado !== 'activo' || $mov->aplicacionesPago()->exists()) {
                continue;
            }
            $anterior = AsignacionConcepto::query()
                ->where('sede_id', $student->sede_id)
                ->where('periodo_lectivo_id', $student->periodo_lectivo_id)
                ->where('concepto_cobro_id', $mov->concepto_cobro_id)
                ->where('activo', true)
                ->whereIn('grado', [$mov->grado, 'todos'])
                ->orderByRaw('CASE WHEN grado = ? THEN 0 ELSE 1 END', [$mov->grado])
                ->orderBy('orden')->first();
            if (! $anterior || $anterior->tarifa_ordinaria === null
                || round((float) $mov->valor, 2) !== round((float) $anterior->tarifa_ordinaria, 2)) {
                continue;
            }
            $clase = $this->claseConcepto($original);
            if ($clase === 'PENSION') {
                $individual = PensionEstudiante::where('ficha_costo_estudiante_id', $ficha->id)
                    ->where('mes_numero', $mov->mes_numero)->first();
            } elseif ($clase !== 'MATRICULA') {
                $individual = OtroCostoEstudiante::where('ficha_costo_estudiante_id', $ficha->id)
                    ->where('concepto_cobro_id', $mov->concepto_cobro_id)->first();
            } else {
                $individual = null;
                // Matrícula no tiene indicador manual: exigir la causación ordinaria original.
                if (
                    (
                        (float) $mov->valor_personalizado !== 0.0
                        && (float) $mov->valor_personalizado !== (float) $mov->valor_base
                    )
                    || (float) $mov->valor_base !== (float) $mov->valor
                ) {
                    continue;
                }
            }
            if ($clase !== 'MATRICULA' && (! $individual || $individual->modificado_manual
                || (float) $individual->valor_personalizado !== (float) $mov->valor
                || (float) $mov->valor_personalizado !== (float) $mov->valor)) {
                continue;
            }
            $valor = (int) $nueva->tarifa_ordinaria;
            $mov->update([
                'course_id' => $student->course_id,
                'grado' => $grado,
                'valor_base' => $valor,
                'valor_personalizado' => $clase === 'MATRICULA' ? 0 : $valor,
                'valor' => $valor,
            ]);
        }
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
        if (str_contains($nombre, 'MATRICULA')) return 'MATRICULA';
        if ($nombre === 'SALDO ANTERIOR') return 'SALDO ANTERIOR';
        if (str_contains($nombre, 'PENSION')) return 'PENSION';
        return in_array($nombre, ['PLATAFORMA DE COMUNICACION', 'POLIZA DE SEGURO ESTUDIANTIL'], true) ? $nombre : 'OTRO';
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

}