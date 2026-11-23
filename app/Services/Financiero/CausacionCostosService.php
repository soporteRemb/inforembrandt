<?php

namespace App\Services\Financiero;

use App\Models\AsignacionConcepto;
use App\Models\ConceptoCobro;
use App\Models\AsignacionCostosEstudiante;
use App\Models\FichaCostoEstudiante;
use App\Models\MovimientoCarteraEstudiante;
use App\Models\OtroCostoEstudiante;
use App\Models\PensionEstudiante;
use App\Models\Student;
use Illuminate\Support\Str;

class CausacionCostosService
{
    public function calcularResumen(
        ?int $sedeId,
        ?int $periodoLectivoId,
        ?string $grado,
        ?int $conceptoCobroId,
        ?int $mesNumero = null,
        ?int $courseId = null,
        ?array $studentIds = null,
        ?float $valorBaseManual = null,
    ): array {
        $resumen = [
            'estudiantes' => 0,
            'omitidos' => 0,
            'sin_tarifa' => 0,
            'tarifa_base' => 0,
            'tarifa_variable' => $grado === 'todos',
            'valor_base_total' => 0,
            'personalizados' => 0,
            'diferencia_personalizados' => 0,
            'total_causar' => 0,
        ];

        if (! $sedeId || ! $periodoLectivoId || ! $grado || ! $conceptoCobroId) {
            return $resumen;
        }

        $concepto = ConceptoCobro::where('sede_id', $sedeId)->where('periodo_lectivo_id', $periodoLectivoId)->where('activo', true)->find($conceptoCobroId);
        if (! $concepto) { return $resumen; }

        $grados = $grado === 'todos'
            ? Student::query()->where('estado', 'activo')
                ->where('sede_id', $sedeId)
                ->where(
                    'periodo_lectivo_id',
                    $periodoLectivoId
                )
                ->whereHas('course')
                ->with('course:id,grado')
                ->get()
                ->pluck('course.grado')
                ->filter()
                ->unique()
                ->values()
                ->toArray()
            : [$grado];

        foreach ($grados as $gradoActual) {
            $asignacion = AsignacionConcepto::query()->with('conceptoCobro')
                ->where('sede_id', $sedeId)
                ->where(
                    'periodo_lectivo_id',
                    $periodoLectivoId
                )
                ->where(
                    'concepto_cobro_id',
                    $conceptoCobroId
                )
                ->where('activo', true)
                ->where(function ($query) use ($gradoActual) {
                        $query->where('grado', $gradoActual)
                            ->orWhereRaw('LOWER(TRIM(grado)) = ?', ['todos']);
                    })
                ->orderByRaw(
                    "CASE WHEN grado = ? THEN 0 ELSE 1 END",
                    [$gradoActual]
                )
                ->first();

            $valorBaseGrado = $asignacion ? ($valorBaseManual ?? $asignacion->tarifa_ordinaria) : null;
            if ($grado !== 'todos') {
                $resumen['tarifa_base'] = (float) ($valorBaseGrado ?? 0);
            }

            $estudiantes = Student::query()->where('estado', 'activo')
                ->where('sede_id', $sedeId)
                ->where(
                    'periodo_lectivo_id',
                    $periodoLectivoId
                )
                ->whereHas(
                    'course',
                    function ($query) use (
                        $gradoActual,
                        $courseId
                    ) {
                        $query->where(
                            'grado',
                            $gradoActual
                        );

                        if ($courseId) {
                            $query->whereKey($courseId);
                        }
                    }
                )
                ->when(
                    is_array($studentIds),
                    function ($query) use ($studentIds) {
                        $query->whereIn(
                            'id',
                            array_map('intval', $studentIds)
                        );
                    }
                )
                ->get();

            $estudiantesCausados = MovimientoCarteraEstudiante::query()
                ->where('sede_id', $sedeId)
                ->where('periodo_lectivo_id', $periodoLectivoId)
                ->where('concepto_cobro_id', $conceptoCobroId)
                ->where('mes_numero', $mesNumero)
                ->where('tipo_movimiento', 'causacion')
                ->where('estado', 'activo')
                ->whereIn('student_id', $estudiantes->pluck('id')->all())
                ->pluck('student_id')
                ->flip();

            foreach ($estudiantes as $student) {
                if ($estudiantesCausados->has($student->id)) {
                    $resumen['omitidos']++;
                    continue;
                }

                $valores = $this->resolverValores($student, $concepto, $mesNumero, $valorBaseGrado);
                if ($valores === null) {
                    $resumen['omitidos']++;
                    $resumen['sin_tarifa']++;
                    continue;
                }
                [$base, $valorPersonalizado, $valorFinal] = $valores;

                $resumen['estudiantes']++;
                $resumen['valor_base_total'] += $base;
                $resumen['total_causar'] += $valorFinal;

                if ($valorPersonalizado !== null && $valorPersonalizado != $base) {
                    $resumen['personalizados']++;
                    $resumen['diferencia_personalizados'] += ($valorPersonalizado - $base);
                }
            }
        }

        return $resumen;
    }
    /** Resolver el mismo valor para la vista previa y la creación. */
    public function resolverValores(Student $student, ConceptoCobro $concepto, ?int $mesNumero, $tarifa): ?array
    {
        $base = $tarifa !== null ? round((float) $tarifa, 2) : null;
        $individual = null;
        $ficha = FichaCostoEstudiante::where('student_id', $student->id)
            ->where('periodo_lectivo_id', $student->periodo_lectivo_id)->first();
        $nombre = Str::upper(Str::ascii($concepto->descripcion ?? ''));

        if (trim($nombre) === 'SALDO ANTERIOR' && $mesNumero === null) {
            $saldoAnterior = (float) ($ficha?->saldo_anterior ?? 0);

            if ($saldoAnterior <= 0) {
                return null;
            }

            return [0.0, $saldoAnterior, $saldoAnterior];
        }

        if (str_contains($nombre, 'MATRICULA') && $mesNumero === null) {
            $asignacionIndividual = AsignacionCostosEstudiante::where('student_id', $student->id)
                ->where('sede_id', $student->sede_id)->where('periodo_lectivo_id', $student->periodo_lectivo_id)->first();
            // Sin indicador manual, un cero de matrícula puede ser el valor predeterminado.
            if ((float) ($asignacionIndividual?->matricula ?? 0) > 0) {
                $individual = (float) $asignacionIndividual->matricula;
            } elseif ((float) ($ficha?->matricula ?? 0) > 0) {
                $individual = (float) $ficha->matricula;
            }
        } elseif ($ficha) {
            $registro = $mesNumero
                ? PensionEstudiante::where('ficha_costo_estudiante_id', $ficha->id)->where('mes_numero', $mesNumero)->first()
                : OtroCostoEstudiante::where('ficha_costo_estudiante_id', $ficha->id)->where('concepto_cobro_id', $concepto->id)->first();
            if ($registro) {
                $individual = $registro->valor_personalizado !== null ? (float) $registro->valor_personalizado : null;
                $base ??= $registro->valor_base !== null ? (float) $registro->valor_base : null;
            }
        }

        $base ??= $individual;
        if ($base === null || $base < 0 || ($individual !== null && $individual < 0)) { return null; }
        return [$base, $individual, $individual ?? $base];
    }
}