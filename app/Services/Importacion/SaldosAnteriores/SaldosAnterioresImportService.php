<?php

namespace App\Services\Importacion\SaldosAnteriores;

use App\Models\Student;
use App\Models\FichaCostoEstudiante;
use App\Models\AsignacionCostosEstudiante;
use App\Models\MovimientoCarteraEstudiante;
use App\Models\ReciboPago;
use App\Services\Financiero\Pagos\CalcularValorVigenteObligacionService;
use App\Services\Financiero\Pagos\SincronizacionCarteraEstudianteService;
use App\Services\Importacion\BaseImportService;
use App\Services\Importacion\Contracts\ImportadorInterface;
use App\Services\Importacion\DTO\ResultadoImportacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaldosAnterioresImportService extends BaseImportService implements ImportadorInterface
{
    public function importar(string $path, array $opciones = []): ResultadoImportacion
    {
        $resultado = $this->nuevoResultado();

        $sedeId = (int) ($opciones['sede_id'] ?? 0);
        $periodoId = (int) ($opciones['periodo_lectivo_id'] ?? 0);

        if (! $sedeId || ! $periodoId) {
            $resultado->agregarError(
                'Debe seleccionar la sede y el periodo lectivo.'
            );

            return $resultado;
        }

        try {
            $sheet = $this->abrirHojaActiva($path);

            if (
                Str::upper($this->valor($sheet, 'A4')) !== 'CODIGO'
                || Str::upper($this->valor($sheet, 'B4')) !== 'IDENTIFICACION'
                || Str::upper($this->valor($sheet, 'F4')) !== 'SALDO'
            ) {
                $resultado->agregarError(
                    'El archivo no corresponde al formato de saldos anteriores.'
                );

                return $resultado;
            }

            $ultimaFila = $sheet->getHighestDataRow();

            for ($fila = 5; $fila <= $ultimaFila; $fila++) {

                $codigo = $this->valor($sheet, "A{$fila}");
                $documento = $this->valor($sheet, "B{$fila}");
                $saldoExcel = $sheet->getCell("F{$fila}")->getValue();

                // Ignorar filas vacías y fila de totales.
                if ($codigo === '' && $documento === '') {
                    continue;
                }

                $resultado->filasLeidas++;

                if ($codigo === '' || $documento === '') {
                    $this->agregarError(
                        $fila,
                        'El código y el documento son obligatorios.'
                    );

                    $resultado->omitidos++;
                    continue;
                }

                if (
                    ! is_numeric($saldoExcel)
                    || ! is_finite((float) $saldoExcel)
                    || (float) $saldoExcel < 0
                    || (float) $saldoExcel > 9999999999999.99
                ) {
                    $this->agregarError(
                        $fila,
                        'El saldo anterior no es válido.'
                    );

                    $resultado->omitidos++;
                    continue;
                }

                $saldo = round((float) $saldoExcel, 2);

                try {
                    DB::transaction(function () use (
                        $codigo,
                        $documento,
                        $sedeId,
                        $periodoId,
                        $saldo,
                        $fila,
                        $resultado
                    ) {
                        $estudiantes = Student::query()
                            ->where('codigo', $codigo)
                            ->where('documento', $documento)
                            ->where('sede_id', $sedeId)
                            ->where('periodo_lectivo_id', $periodoId)
                            ->lockForUpdate()
                            ->get();

                        if ($estudiantes->count() !== 1) {
                            $this->agregarError(
                                $fila,
                                "No se encontró un estudiante único para el código {$codigo} y documento {$documento} en la sede y periodo seleccionados."
                            );

                            $resultado->omitidos++;
                            return;
                        }

                        $student = $estudiantes->first();

                        $movimientos = MovimientoCarteraEstudiante::query()
                            ->with('conceptoCobro')
                            ->where('student_id', $student->id)
                            ->where('sede_id', $sedeId)
                            ->where('periodo_lectivo_id', $periodoId)
                            ->where('tipo_movimiento', 'causacion')
                            ->where('estado', 'activo')
                            ->whereNull('mes_numero')
                            ->lockForUpdate()
                            ->get()
                            ->filter(function ($movimiento) {
                                $nombre = preg_replace(
                                    '/\s+/',
                                    ' ',
                                    Str::upper(Str::ascii(trim(
                                        $movimiento->conceptoCobro?->descripcion
                                        ?? $movimiento->descripcion
                                        ?? ''
                                    )))
                                );

                                return $nombre === 'SALDO ANTERIOR';
                            });

                        if ($movimientos->count() > 1) {
                            $this->agregarError(
                                $fila,
                                "El estudiante {$codigo} tiene más de una causación activa de saldo anterior."
                            );

                            $resultado->omitidos++;
                            return;
                        }

                        $movimiento = $movimientos->first();

                        if ($movimiento) {
                            $tienePago = $movimiento->aplicacionesPago()
                                ->whereHas('reciboPago', function ($query) {
                                    $query->where(
                                        'estado',
                                        ReciboPago::ESTADO_CONFIRMADO
                                    );
                                })
                                ->exists();

                            if ($tienePago) {
                                $resultado->agregarAdvertencia(
                                    "Fila {$fila}: estudiante {$codigo}. Se conserva el saldo anterior porque tiene pagos confirmados."
                                );

                                $resultado->omitidos++;
                                return;
                            }

                            $calculo = app(
                                CalcularValorVigenteObligacionService::class
                            )->calcular($movimiento);

                            if ($calculo['tiene_tarifa_extemporanea']) {
                                $resultado->agregarAdvertencia(
                                    "Fila {$fila}: estudiante {$codigo}. Se conserva el saldo anterior porque tiene una tarifa extemporánea vigente."
                                );

                                $resultado->omitidos++;
                                return;
                            }

                            if ((float) $movimiento->valor !== $saldo) {
                                $sincronizado = $movimiento->concepto_cobro_id
                                    && app(
                                        SincronizacionCarteraEstudianteService::class
                                    )->sincronizarConcepto(
                                        $student,
                                        (int) $movimiento->concepto_cobro_id,
                                        $saldo
                                    );

                                if (! $sincronizado) {
                                    throw new \RuntimeException(
                                        'No fue posible sincronizar el saldo causado.'
                                    );
                                }
                            }
                        }

                        $ficha = FichaCostoEstudiante::firstOrCreate(
                            [
                                'student_id' => $student->id,
                                'sede_id' => $sedeId,
                                'periodo_lectivo_id' => $periodoId,
                            ],
                            [
                                'tipo_pago' => 'PRIVADO',
                                'mes_causado' => 'MARZO',
                                'saldo_anterior' => 0,
                            ]
                        );

                        $saldoPrevio = (float) $ficha->saldo_anterior;

                        $ficha->update([
                            'saldo_anterior' => $saldo,
                        ]);

                        AsignacionCostosEstudiante::query()
                            ->where('student_id', $student->id)
                            ->where('sede_id', $sedeId)
                            ->where('periodo_lectivo_id', $periodoId)
                            ->update([
                                'saldo_anterior' => $saldo,
                            ]);

                        if ($saldoPrevio === 0.0 && $saldo > 0) {
                            $resultado->creados++;
                        } else {
                            $resultado->actualizados++;
                        }
                    });
                } catch (\Throwable $e) {
                    $this->agregarError($fila, $e->getMessage());
                    $resultado->omitidos++;
                }
            }

        } catch (\Throwable $e) {
            $resultado->agregarError(
                'Error durante la importación: ' . $e->getMessage()
            );
        }

        return $resultado;
    }
}