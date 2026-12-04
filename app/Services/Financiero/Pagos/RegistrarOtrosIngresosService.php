<?php

namespace App\Services\Financiero\Pagos;

use App\Models\ConceptoCobro;
use App\Models\FormaPago;
use App\Models\OperacionPago;
use App\Models\PeriodoLectivo;
use App\Models\ReciboPago;
use App\Models\ReciboFormaPago;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RegistrarOtrosIngresosService
{
    public function __construct(
        protected GenerarConsecutivoReciboService $consecutivoService,
    ) {
    }

    public function registrar(
        int $sedeId,
        int $periodoLectivoId,
        array $datosPersona,
        array $colaPagos,
        string $recibidoDe,
        int $registradoPor,
        ?Carbon $fechaPago = null,
    ): array {
        $fechaPago ??= now();

        /*
        |--------------------------------------------------------------------------
        | Validar datos generales
        |--------------------------------------------------------------------------
        */

        $datosPersona = Validator::make([
            'nombre_persona' => trim((string) ($datosPersona['nombre_persona'] ?? '')),
            'documento_persona' => trim((string) ($datosPersona['documento_persona'] ?? '')),
            'grado_persona' => trim((string) ($datosPersona['grado_persona'] ?? '')),
            'curso_persona' => trim((string) ($datosPersona['curso_persona'] ?? '')),
        ], [
            'nombre_persona' => ['required', 'string', 'max:255'],
            'documento_persona' => ['required', 'string', 'max:50'],
            'grado_persona' => ['nullable', 'string', 'max:100'],
            'curso_persona' => ['nullable', 'string', 'max:100'],
        ])->validate();

        Validator::make([
            'sede_id' => $sedeId,
            'periodo_lectivo_id' => $periodoLectivoId,
            'registrado_por' => $registradoPor,
            'recibidoDe' => trim($recibidoDe),
            'colaPagos' => $colaPagos,
        ], [
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'periodo_lectivo_id' => ['required', 'integer'],
            'registrado_por' => ['required', 'integer', 'exists:users,id'],
            'recibidoDe' => ['required', 'string', 'max:180'],
            'colaPagos' => ['required', 'array', 'min:1'],
        ])->validate();

        if (! PeriodoLectivo::query()
            ->whereKey($periodoLectivoId)
            ->where('sede_id', $sedeId)
            ->exists()
        ) {
            throw ValidationException::withMessages([
                'periodo_lectivo_id' => 'El periodo lectivo no pertenece a la sede seleccionada.',
            ]);
        }

        return DB::transaction(function () use (
            $sedeId,
            $periodoLectivoId,
            $datosPersona,
            $colaPagos,
            $recibidoDe,
            $registradoPor,
            $fechaPago,
        ) {
            /*
            |--------------------------------------------------------------------------
            | Validar todas las filas antes de registrar
            |--------------------------------------------------------------------------
            */

            $filas = [];

            foreach ($colaPagos as $fila) {
                $filas[] = $this->validarFila(
                    $fila,
                    $sedeId,
                    $periodoLectivoId,
                    $recibidoDe,
                );
            }

            $subtotal = round(
                collect($filas)->sum('valor_recibido'),
                2
            );

            $totalDescuentos = round(
                collect($filas)->sum('descuento'),
                2
            );

            $totalRecibido = $subtotal;
            if (
                $subtotal > 9999999999999.99
                || $totalDescuentos > 9999999999999.99
                || $totalRecibido > 9999999999999.99
            ) {
                throw ValidationException::withMessages([
                    'colaPagos' => 'El valor acumulado supera el límite permitido para una operación.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Generar el consecutivo normal de recibos
            |--------------------------------------------------------------------------
            */

            $anio = (int) $fechaPago->year;

            $numeroRecibo = $this->consecutivoService->generar(
                sedeId: $sedeId,
                anio: $anio,
            );

            /*
            |--------------------------------------------------------------------------
            | Crear operación sin estudiante asociado
            |--------------------------------------------------------------------------
            */

            $operacion = OperacionPago::create([
                'sede_id' => $sedeId,
                'periodo_lectivo_id' => $periodoLectivoId,
                'student_id' => null,

                'nombre_persona' => $datosPersona['nombre_persona'],
                'documento_persona' => $datosPersona['documento_persona'],

                'grado_persona' => filled($datosPersona['grado_persona'])
                    ? $datosPersona['grado_persona']
                    : null,

                'curso_persona' => filled($datosPersona['curso_persona'])
                    ? $datosPersona['curso_persona']
                    : null,

                'recibido_de' => trim($recibidoDe),
                'subtotal' => $subtotal,
                'total_descuentos' => $totalDescuentos,
                'total_recibido' => $totalRecibido,
                'estado' => OperacionPago::ESTADO_CONFIRMADA,
                'registrado_por' => $registradoPor,
                'registrado_en' => $fechaPago,
            ]);

            /*
            |--------------------------------------------------------------------------
            | Crear las líneas del recibo
            |--------------------------------------------------------------------------
            */

            $recibos = [];

            foreach ($filas as $fila) {
                $valorConcepto = round(
                    $fila['valor_recibido'] + $fila['descuento'],
                    2
                );

                $recibo = ReciboPago::create([
                    'operacion_pago_id' => $operacion->id,
                    'sede_id' => $sedeId,
                    'periodo_lectivo_id' => $periodoLectivoId,
                    'student_id' => null,

                    'concepto_cobro_id' => $fila['concepto_cobro_id'],
                    'numero_recibo' => $numeroRecibo,
                    'anio' => $anio,

                    'tipo_registro' => ReciboPago::TIPO_OTROS_INGRESOS,

                    'mes' => $fila['mes'],
                    'mes_numero' => $fila['mes_numero'],

                    'valor_ordinario' => $valorConcepto,
                    'tipo_limite_extemporaneo_id' => null,
                    'valor_vigente' => $valorConcepto,
                    'penalizacion' => 0,

                    'descuento' => $fila['descuento'],
                    'valor_recibido' => $fila['valor_recibido'],

                    'valor_aplicado' => 0,
                    'saldo_favor_generado' => 0,

                    'recibido_de' => $fila['recibido_de'],
                    'detalle' => $fila['detalle'],

                    'estado' => ReciboPago::ESTADO_CONFIRMADO,
                    'recibido_por' => $registradoPor,
                    'fecha_pago' => $fechaPago,
                ]);

                /*
                |--------------------------------------------------------------------------
                | Registrar forma de pago
                |--------------------------------------------------------------------------
                */

                ReciboFormaPago::create([
                    'recibo_pago_id' => $recibo->id,
                    'forma_pago_id' => $fila['forma_pago_id'],
                    'valor' => $fila['valor_recibido'],
                    'numero_referencia' => $fila['numero_referencia'],
                    'fecha_consignacion' => $fila['fecha_consignacion'],
                    'porcentaje_comision' => $fila['porcentaje_comision'],
                    'valor_comision' => $fila['valor_comision'],
                ]);

                $recibos[] = $recibo->fresh([
                    'formasPago',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Resultado compatible con el registro normal de pagos
            |--------------------------------------------------------------------------
            */

            return [
                'operacion' => $operacion->fresh([
                    'recibos',
                ]),

                'operacion_id' => $operacion->id,
                'numero_recibo' => $numeroRecibo,
                'anio' => $anio,
                'fecha_pago' => $fechaPago,

                'cantidad_lineas' => count($recibos),
                'subtotal' => $subtotal,
                'total_descuentos' => $totalDescuentos,
                'total_recibido' => $totalRecibido,

                'total_aplicado' => 0,
                'saldo_favor_generado' => 0,

                'recibos' => $recibos,
            ];
        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Validar y normalizar una fila de la cola
    |--------------------------------------------------------------------------
    */

    private function validarFila(
        array $fila,
        int $sedeId,
        int $periodoLectivoId,
        string $recibidoDe,
    ): array {
        if (! empty($fila['movimiento_id'])) {
            throw ValidationException::withMessages([
                'colaPagos' => 'No se pueden mezclar obligaciones de estudiantes con otros ingresos.',
            ]);
        }

        $fila['descuento'] = $fila['descuento'] ?? 0;

        $fila['recibido_de'] = filled($fila['recibido_de'] ?? null)
            ? trim((string) $fila['recibido_de'])
            : trim($recibidoDe);

        Validator::make($fila, [
            'concepto_cobro_id' => ['required', 'integer'],
            'forma_pago_id' => ['required', 'integer'],
            'valor_recibido' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'descuento' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'mes_numero' => ['nullable', 'integer', 'between:1,12'],
            'recibido_de' => ['required', 'string', 'max:180'],
            'detalle' => ['nullable', 'string', 'max:500'],
            'numero_referencia' => ['nullable', 'string', 'max:150'],
            'fecha_consignacion' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();

        /*
        |--------------------------------------------------------------------------
        | Validar concepto dentro de la sede y periodo
        |--------------------------------------------------------------------------
        */

        $concepto = ConceptoCobro::query()
            ->whereKey($fila['concepto_cobro_id'])
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoLectivoId)
            ->where('activo', true)
            ->first();

        if (! $concepto) {
            throw ValidationException::withMessages([
                'colaPagos' => 'El concepto seleccionado no está disponible para la sede y periodo.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar forma de pago
        |--------------------------------------------------------------------------
        */

        $formaPago = FormaPago::query()
            ->whereKey($fila['forma_pago_id'])
            ->where('activo', true)
            ->first();

        if (! $formaPago) {
            throw ValidationException::withMessages([
                'colaPagos' => 'La forma de pago seleccionada no está disponible.',
            ]);
        }

        if (mb_strtoupper(trim($formaPago->nombre)) === 'PSE') {
            throw ValidationException::withMessages([
                'colaPagos' => 'PSE es exclusivo para pagos realizados desde el portal de acudientes.',
            ]);
        }

        if (
            $formaPago->requiere_referencia
            && blank(trim((string) ($fila['numero_referencia'] ?? '')))
        ) {
            throw ValidationException::withMessages([
                'colaPagos' => 'Debe ingresar la referencia del pago.',
            ]);
        }

        if (
            $formaPago->requiere_fecha_consignacion
            && blank($fila['fecha_consignacion'] ?? null)
        ) {
            throw ValidationException::withMessages([
                'colaPagos' => 'Debe ingresar la fecha de consignación.',
            ]);
        }

        $valorRecibido = round(
            (float) $fila['valor_recibido'],
            2
        );

        $descuento = round(
            (float) $fila['descuento'],
            2
        );

        if ($valorRecibido + $descuento > 9999999999999.99) {
            throw ValidationException::withMessages([
                'colaPagos' => 'El valor del concepto supera el máximo permitido.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Comisión bancaria
        |--------------------------------------------------------------------------
        */

        $porcentajeComision = 0;
        $valorComision = 0;

        if ($formaPago->aplica_comision_bancaria) {
            $porcentaje = str_replace(
                ',',
                '.',
                trim((string) ($fila['porcentaje_comision'] ?? ''))
            );

            if (
                ! preg_match('/^\d{1,3}(?:\.\d{1,4})?$/', $porcentaje)
                || (float) $porcentaje <= 0
                || (float) $porcentaje > 100
            ) {
                throw ValidationException::withMessages([
                    'colaPagos' => 'El porcentaje de comisión bancaria no es válido.',
                ]);
            }

            $porcentajeComision = (float) $porcentaje;

            $valorComision = round(
                $valorRecibido * $porcentajeComision / 100,
                2
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Normalizar mes opcional
        |--------------------------------------------------------------------------
        */

        $meses = [
            1 => 'ENERO',
            2 => 'FEBRERO',
            3 => 'MARZO',
            4 => 'ABRIL',
            5 => 'MAYO',
            6 => 'JUNIO',
            7 => 'JULIO',
            8 => 'AGOSTO',
            9 => 'SEPTIEMBRE',
            10 => 'OCTUBRE',
            11 => 'NOVIEMBRE',
            12 => 'DICIEMBRE',
        ];

        $mesNumero = filled($fila['mes_numero'] ?? null)
            ? (int) $fila['mes_numero']
            : null;

        return [
            'concepto_cobro_id' => $concepto->id,
            'forma_pago_id' => $formaPago->id,

            'mes' => $mesNumero !== null
                ? $meses[$mesNumero]
                : null,

            'mes_numero' => $mesNumero,

            'valor_recibido' => $valorRecibido,
            'descuento' => $descuento,

            'recibido_de' => $fila['recibido_de'],

            'detalle' => filled($fila['detalle'] ?? null)
                ? trim((string) $fila['detalle'])
                : null,

            'numero_referencia' => filled($fila['numero_referencia'] ?? null)
                ? trim((string) $fila['numero_referencia'])
                : null,

            'fecha_consignacion' => filled($fila['fecha_consignacion'] ?? null)
                ? $fila['fecha_consignacion']
                : null,

            'porcentaje_comision' => $porcentajeComision,
            'valor_comision' => $valorComision,
        ];
    }
}