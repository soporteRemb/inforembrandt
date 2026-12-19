<?php

namespace App\Services\Financiero\Pagos\Bancos;

use App\Models\FormaPago;
use App\Models\PagoBancario;
use App\Models\HistorialOperacionBancaria;
use App\Models\MovimientoCarteraEstudiante;
use App\Services\Financiero\Pagos\RegistrarPagoService;
use App\Services\Financiero\Pagos\CarteraEstudianteService;
use App\Services\Financiero\Pagos\CalcularValorVigenteObligacionService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class ConciliarPagoBancoService
{
    public function __construct(
        protected IdentificarEstudianteBancoService $identificador,
        protected CarteraEstudianteService $cartera,
        protected CalcularValorVigenteObligacionService $calculador,
        protected RegistrarPagoService $registrador,
        protected RegistrarSaldoFavorBancoService $registradorSaldoFavor,
    ) {
    }

    public function conciliar(
        array $registro,
        int $registradoPor,
        int $sedeId,
        int $periodoLectivoId,
        ?int $historialId = null
    ): array {
        return DB::transaction(function () use (
            $registro,
            $registradoPor,
            $sedeId,
            $periodoLectivoId,
            $historialId
        ) {

            /*
            |--------------------------------------------------------------------------
            | Validar historial de importación bancaria
            |--------------------------------------------------------------------------
            */

            $historial = null;

            if ($historialId !== null) {
                $historial = HistorialOperacionBancaria::query()
                    ->whereKey($historialId)
                    ->where('sede_id', $sedeId)
                    ->where(
                        'periodo_lectivo_id',
                        $periodoLectivoId
                    )
                    ->where('usuario_id', $registradoPor)
                    ->where(
                        'tipo_operacion',
                        HistorialOperacionBancaria::IMPORTACION
                    )
                    ->where(
                        'estado',
                        HistorialOperacionBancaria::ESTADO_PROCESANDO
                    )
                    ->lockForUpdate()
                    ->first();

                if (! $historial) {
                    throw new DomainException(
                        'La importación bancaria no es válida '
                        . 'o ya no se encuentra en procesamiento.'
                    );
                }
            }
            /*
            |--------------------------------------------------------------------------
            | Validar datos bancarios y duplicados
            |--------------------------------------------------------------------------
            */

            $noPago = trim((string) $registro['no_pago']);
            $fechaPago = Carbon::parse($registro['fecha']);
            $fechaRegistro = now();
            $total = $this->centavos($registro['total']);

            if ($noPago === '' || $total <= 0) {
                throw new DomainException(
                    'El pago bancario no contiene datos válidos.'
                );
            }

            if ($fechaPago->isFuture()) {
                throw new DomainException(
                    'La fecha del pago bancario es futura.'
                );
            }

            if (
                PagoBancario::query()
                    ->where('no_pago_vigente', $noPago)
                    ->exists()
            ) {
                throw new DomainException(
                    'El NoPago ya fue importado anteriormente.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Identificar estudiante y contexto financiero
            |--------------------------------------------------------------------------
            */

            $estudiante = $this->identificador->identificar(
                registro: $registro,
                sedeId: $sedeId,
                periodoLectivoId: $periodoLectivoId,
            );

            $studentId = (int) $estudiante->id;
            $sedeId = (int) $estudiante->sede_id;
            $periodoId = (int) $estudiante->periodo_lectivo_id;

            DB::table('students')
                ->where('id', $studentId)
                ->lockForUpdate()
                ->first();

            if (
                PagoBancario::query()
                    ->where('no_pago_vigente', $noPago)
                    ->exists()
            ) {
                throw new DomainException(
                    'El NoPago ya fue importado anteriormente.'
                );
            }

            $formaPago = FormaPago::query()
                ->where('nombre', 'PSE')
                ->where('activo', true)
                ->first();

            if (! $formaPago) {
                throw new DomainException(
                    'No existe una forma de pago PSE activa.'
                );
            }

            $recibidoDe = trim(
                ($registro['nombre_cliente'] ?? '')
                . ' '
                . ($registro['apellido_cliente'] ?? '')
            );

            if ($recibidoDe === '') {
                $recibidoDe = 'PAGO BANCARIO';
            }

            /*
            |--------------------------------------------------------------------------
            | Bloquear movimientos financieros
            |--------------------------------------------------------------------------
            */

            $movimientos = MovimientoCarteraEstudiante::query()
                ->where('student_id', $studentId)
                ->where('sede_id', $sedeId)
                ->where('periodo_lectivo_id', $periodoId)
                ->where('tipo_movimiento', 'causacion')
                ->where('estado', 'activo')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /*
            |--------------------------------------------------------------------------
            | Obtener órdenes pendientes
            |--------------------------------------------------------------------------
            */

            $ordenes = DB::table('ordenes_pago as o')
                ->whereIn('o.estado', [
                    'pendiente',
                    'procesando',
                ])
                ->whereExists(function ($query) use (
                    $studentId,
                    $sedeId,
                    $periodoId
                ) {
                    $query->selectRaw('1')
                        ->from('ordenes_pago_detalles as d')
                        ->whereColumn(
                            'd.orden_pago_id',
                            'o.id'
                        )
                        ->where('d.student_id', $studentId)
                        ->where('d.sede_id', $sedeId)
                        ->where(
                            'd.periodo_lectivo_id',
                            $periodoId
                        )
                        ->where('d.estado', 'pendiente');
                })
                ->orderBy('o.created_at')
                ->orderBy('o.id')
                ->lockForUpdate()
                ->get();

            if ($ordenes->contains('estado', 'procesando')) {
                throw new DomainException(
                    'El estudiante tiene una orden digital en procesamiento.'
                );
            }

            $ordenes = $ordenes
                ->filter(fn ($orden) =>
                    $orden->metodo_pago === 'pse'
                )
                ->values();

            $detalles = DB::table('ordenes_pago_detalles')
                ->whereIn(
                    'orden_pago_id',
                    $ordenes->pluck('id')
                )
                ->where('student_id', $studentId)
                ->where('sede_id', $sedeId)
                ->where('periodo_lectivo_id', $periodoId)
                ->where('estado', 'pendiente')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /*
            |--------------------------------------------------------------------------
            | Consultar cartera histórica y actual
            |--------------------------------------------------------------------------
            */

            $carteraActual = $this->cartera
                ->obtenerObligaciones(
                    studentId: $studentId,
                    sedeId: $sedeId,
                    periodoLectivoId: $periodoId,
                )
                ->keyBy('id');

            $carteraHistorica = $carteraActual;

            $ordenesAplicables = $ordenes
                ->filter(fn ($orden) =>
                    Carbon::parse($orden->created_at)->lte($fechaPago)
                )
                ->values();

            $detallesAplicables = $detalles
                ->whereIn(
                    'orden_pago_id',
                    $ordenesAplicables->pluck('id')
                )
                ->values();

            $pendiente = $total;
            $cola = [];
            $distribucion = [];
            $detallesActualizar = [];

            /*
            |--------------------------------------------------------------------------
            | Distribuir según órdenes pendientes
            |--------------------------------------------------------------------------
            */

            if ($detallesAplicables->isNotEmpty()) {
                foreach ($ordenesAplicables as $orden) {
                    if ($pendiente <= 0) {
                        break;
                    }

                    $detallesOrden = $detallesAplicables
                        ->where('orden_pago_id', $orden->id)
                        ->sortBy(function ($detalle) use (
                            $carteraActual
                        ) {
                            $obligacion = $carteraActual->get(
                                $detalle->movimiento_cartera_estudiante_id
                            );

                            return [
                                ! ($obligacion['obligatorio'] ?? false),
                                $detalle->id,
                            ];
                        })
                        ->values();

                    foreach ($detallesOrden as $detalle) {
                        $movimientoId = (int)
                            $detalle->movimiento_cartera_estudiante_id;

                        $actual = $carteraActual->get(
                            $movimientoId
                        );

                        $historica = $carteraHistorica->get(
                            $movimientoId
                        );

                        $saldoActual = $this->centavos(
                            $actual['saldo_pendiente'] ?? 0
                        );

                        $saldoHistorico = $this->centavos(
                            $historica['saldo_pendiente'] ?? 0
                        );

                        if ($saldoActual !== $saldoHistorico) {
                            throw new DomainException(
                                'La obligación de la orden '
                                . $orden->referencia
                                . ' presenta diferencias entre '
                                . 'el saldo histórico y el actual.'
                            );
                        }

                        if ($saldoActual <= 0) {
                            $detallesActualizar[$detalle->id] = [
                                'estado' => 'cancelado',
                                'movimiento_id' => $movimientoId,
                            ];

                            continue;
                        }

                        if ($pendiente <= 0) {
                            $detallesActualizar[$detalle->id] = [
                                'estado' => 'cancelado',
                                'movimiento_id' => $movimientoId,
                            ];

                            continue;
                        }

                        if (! $movimientos->has($movimientoId)) {
                            throw new DomainException(
                                'Una obligación seleccionada '
                                . 'ya no se encuentra activa.'
                            );
                        }

                        if (isset($distribucion[$movimientoId])) {
                            throw new DomainException(
                                'La misma obligación aparece '
                                . 'en varias órdenes pendientes.'
                            );
                        }

                        $valorSeleccionado = $this->centavos(
                            $detalle->valor_a_pagar
                        );

                        $objetivo = min(
                            $saldoActual,
                            $valorSeleccionado
                        );

                        if ($objetivo <= 0) {
                            throw new DomainException(
                                'Una orden contiene un importe inválido.'
                            );
                        }

                        $valor = min($pendiente, $objetivo);

                        $cola[] = $this->prepararFila(
                            $actual,
                            $valor,
                            $formaPago->id,
                            $fechaPago,
                            $noPago
                        );

                        $distribucion[$movimientoId] = $valor;

                        $detallesActualizar[$detalle->id] = [
                            'estado' => $valor >= $objetivo
                                ? 'confirmado'
                                : 'parcial',
                            'movimiento_id' => $movimientoId,
                        ];

                        $pendiente -= $valor;
                    }
                }
            } else {
                /*
                |--------------------------------------------------------------------------
                | Sin órdenes: utilizar prioridad de cartera
                |--------------------------------------------------------------------------
                */

                foreach ($carteraHistorica as $movimientoId => $historica) {
                    if ($pendiente <= 0) {
                        break;
                    }

                    $actual = $carteraActual->get(
                        $movimientoId
                    );

                    $saldoActual = $this->centavos(
                        $actual['saldo_pendiente'] ?? 0
                    );

                    $saldoHistorico = $this->centavos(
                        $historica['saldo_pendiente'] ?? 0
                    );

                    if (
                        $saldoActual !== $saldoHistorico
                        || ! $movimientos->has($movimientoId)
                    ) {
                        throw new DomainException(
                            'Existen diferencias entre la cartera '
                            . 'histórica y la cartera actual.'
                        );
                    }

                    if ($saldoActual <= 0) {
                        continue;
                    }

                    $valor = min(
                        $pendiente,
                        $saldoActual
                    );

                    $cola[] = $this->prepararFila(
                        $actual,
                        $valor,
                        $formaPago->id,
                        $fechaPago,
                        $noPago
                    );

                    $distribucion[$movimientoId] = $valor;

                    $pendiente -= $valor;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Distribuir excedentes entre las demás obligaciones pendientes
            |--------------------------------------------------------------------------
            */

            if ($pendiente > 0 && $detallesAplicables->isNotEmpty()) {
                foreach ($carteraHistorica as $movimientoId => $historica) {
                    if ($pendiente <= 0) {
                        break;
                    }

                    $actual = $carteraActual->get($movimientoId);

                    $saldoActual = $this->centavos(
                        $actual['saldo_pendiente'] ?? 0
                    );

                    $saldoHistorico = $this->centavos(
                        $historica['saldo_pendiente'] ?? 0
                    );

                    if (
                        $saldoActual !== $saldoHistorico
                        || ! $movimientos->has($movimientoId)
                    ) {
                        throw new DomainException(
                            'Existen diferencias entre la cartera '
                            . 'histórica y la cartera actual.'
                        );
                    }

                    $valorDistribuido = $distribucion[$movimientoId] ?? 0;

                    $saldoRestante = $saldoActual - $valorDistribuido;

                    if ($saldoRestante <= 0) {
                        continue;
                    }

                    $valor = min($pendiente, $saldoRestante);

                    $nuevoValorDistribuido = $valorDistribuido + $valor;

                    if ($valorDistribuido > 0) {
                        foreach ($cola as $indice => $fila) {
                            if ((int) $fila['movimiento_id'] === (int) $movimientoId) {
                                $cola[$indice]['valor_recibido'] =
                                    $nuevoValorDistribuido / 100;

                                break;
                            }
                        }
                    } else {
                        $cola[] = $this->prepararFila(
                            $actual,
                            $valor,
                            $formaPago->id,
                            $fechaPago,
                            $noPago
                        );
                    }

                    $distribucion[$movimientoId] = $nuevoValorDistribuido;

                    $pendiente -= $valor;
                }
            }

            /*
            |--------------------------------------------------------------------------
            |  Sincronizar detalles de órdenes con la distribución final
            |--------------------------------------------------------------------------
            */

            foreach ($detalles as $detalle) {
                $movimientoId = (int)
                    $detalle->movimiento_cartera_estudiante_id;

                $valorAplicado = $distribucion[$movimientoId] ?? 0;

                if ($valorAplicado <= 0) {
                    continue;
                }

                $obligacion = $carteraActual->get($movimientoId);

                $saldoActual = $this->centavos(
                    $obligacion['saldo_pendiente'] ?? 0
                );

                $detallesActualizar[$detalle->id] = [
                    'estado' => $valorAplicado >= $saldoActual
                        ? 'confirmado'
                        : 'parcial',
                    'movimiento_id' => $movimientoId,
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Liberar detalles pendientes de órdenes posteriores afectadas
            |--------------------------------------------------------------------------
            */

            $ordenesPosteriores = $ordenes
                ->whereNotIn('id', $ordenesAplicables->pluck('id'));

            foreach ($ordenesPosteriores as $orden) {
                $detallesOrden = $detalles
                    ->where('orden_pago_id', $orden->id);

                $ordenAfectada = $detallesOrden->contains(
                    fn ($detalle) =>
                        ($distribucion[
                            (int) $detalle->movimiento_cartera_estudiante_id
                        ] ?? 0) > 0
                );

                if (! $ordenAfectada) {
                    continue;
                }

                foreach ($detallesOrden as $detalle) {
                    if (isset($detallesActualizar[$detalle->id])) {
                        continue;
                    }

                    $detallesActualizar[$detalle->id] = [
                        'estado' => 'cancelado',
                        'movimiento_id' => (int)
                            $detalle->movimiento_cartera_estudiante_id,
                    ];
                }
            }
            /*
            |--------------------------------------------------------------------------
            | Registrar operación financiera
            |--------------------------------------------------------------------------
            */

            $excedente = $pendiente;

            if ($cola === []) {
                $resultado = $this->registradorSaldoFavor
                    ->registrar(
                        sedeId: $sedeId,
                        periodoLectivoId: $periodoId,
                        studentId: $studentId,
                        formaPagoId: $formaPago->id,
                        valor: $total / 100,
                        recibidoDe: $recibidoDe,
                        registradoPor: $registradoPor,
                        fechaPago: $fechaRegistro,
                        noPago: $noPago,
                        fechaBancaria: $fechaPago,
                    );
            } else {
                if ($excedente > 0) {
                    $ultimo = array_key_last($cola);

                    $movimientoId = $cola[$ultimo]['movimiento_id'];

                    $saldoUltimo = $this->centavos(
                        $carteraActual->get($movimientoId)
                            ['saldo_pendiente']
                    );

                    if (
                        $distribucion[$movimientoId]
                        !== $saldoUltimo
                    ) {
                        throw new DomainException(
                            'El excedente no puede registrarse '
                            . 'sin afectar el importe seleccionado.'
                        );
                    }

                    $cola[$ultimo]['valor_recibido'] =
                        (
                            $distribucion[$movimientoId]
                            + $excedente
                        ) / 100;
                }

                $resultado = $this->registrador->registrar(
                    sedeId: $sedeId,
                    periodoLectivoId: $periodoId,
                    studentId: $studentId,
                    colaPagos: $cola,
                    recibidoDe: $recibidoDe,
                    registradoPor: $registradoPor,
                    fechaPago: $fechaRegistro,
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar resultado financiero real
            |--------------------------------------------------------------------------
            */

            $aplicaciones = collect($resultado['recibos'])
                ->flatMap(fn ($recibo) =>
                    $recibo->aplicaciones
                )
                ->keyBy('movimiento_cartera_estudiante_id');

            foreach ($distribucion as $movimientoId => $valor) {
                $aplicacion = $aplicaciones->get(
                    $movimientoId
                );

                if (
                    ! $aplicacion
                    || $this->centavos(
                        $aplicacion->valor_aplicado
                    ) !== $valor
                ) {
                    throw new DomainException(
                        'La aplicación financiera no coincide '
                        . 'con la distribución preparada.'
                    );
                }
            }

            if (
                $this->centavos($resultado['total_recibido'])
                    !== $total
                || $this->centavos($resultado['total_aplicado'])
                    !== array_sum($distribucion)
                || $this->centavos(
                    $resultado['saldo_favor_generado']
                ) !== $excedente
            ) {
                throw new DomainException(
                    'Los totales financieros no coinciden '
                    . 'con el pago bancario.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Capturar estado anterior de las órdenes digitales
            |--------------------------------------------------------------------------
            */

            $trazabilidadOrdenes = [];

            if (
                $historial !== null
                && $detallesActualizar !== []
            ) {
                $ordenesTrazabilidad = $detalles
                    ->filter(fn ($detalle) =>
                        isset($detallesActualizar[$detalle->id])
                    )
                    ->pluck('orden_pago_id')
                    ->unique()
                    ->sort()
                    ->values();

                foreach ($ordenesTrazabilidad as $ordenId) {
                    $ordenAnterior = DB::table('ordenes_pago')
                        ->where('id', $ordenId)
                        ->lockForUpdate()
                        ->first();

                    $detallesAnteriores = DB::table(
                        'ordenes_pago_detalles'
                    )
                        ->where('orden_pago_id', $ordenId)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    $trazabilidadOrdenes[$ordenId] = [
                        'estado_anterior' => [
                            'orden' => $ordenAnterior,
                            'detalles' => $detallesAnteriores->all(),
                        ],
                    ];
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Actualizar detalles de órdenes
            |--------------------------------------------------------------------------
            */

            foreach ($detallesActualizar as $detalleId => $datos) {
                $aplicacion = $aplicaciones->get(
                    $datos['movimiento_id']
                );

                DB::table('ordenes_pago_detalles')
                    ->where('id', $detalleId)
                    ->where('student_id', $studentId)
                    ->where('estado', 'pendiente')
                    ->update([
                        'estado' => $datos['estado'],
                        'aplicacion_pago_id' => $aplicacion?->id,
                        'updated_at' => now(),
                    ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Actualizar encabezados sin afectar otros estudiantes
            |--------------------------------------------------------------------------
            */

            $ordenesAfectadas = $detalles
                ->filter(fn ($detalle) =>
                    isset($detallesActualizar[$detalle->id])
                )
                ->pluck('orden_pago_id')
                ->unique();

            foreach ($ordenesAfectadas as $ordenId) {
                $estados = DB::table('ordenes_pago_detalles')
                    ->where('orden_pago_id', $ordenId)
                    ->lockForUpdate()
                    ->pluck('estado');

                if ($estados->contains('pendiente')) {
                    continue;
                }

                $confirmada = $estados->every(
                    fn ($estado) => $estado === 'confirmado'
                );

                DB::table('ordenes_pago')
                    ->where('id', $ordenId)
                    ->update([
                        'estado' => $confirmada
                            ? 'confirmada'
                            : 'parcial',
                        'confirmada_en' => $confirmada
                            ? $fechaRegistro
                            : null,
                        'updated_at' => now(),
                    ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Conservar los datos originales del banco
            |--------------------------------------------------------------------------
            */

            $pagoBancario = PagoBancario::create([
                'operacion_pago_id' => $resultado['operacion_id'],
                'historial_operacion_bancaria_id' => $historialId,
                'id_banco' => $registro['id_banco'],
                'no_pago' => $noPago,
                'fecha' => $fechaPago,
                'total' => $registro['total'],
                'id_cliente' => $registro['id_cliente'],
                'nombre_cliente' =>
                    $registro['nombre_cliente'] ?? null,
                'apellido_cliente' =>
                    $registro['apellido_cliente'] ?? null,
                'campo1' => $registro['campo1'],
                'campo2' => $registro['campo2'],
            ]);

            /*
            |--------------------------------------------------------------------------
            | Guardar trazabilidad de las órdenes digitales
            |--------------------------------------------------------------------------
            */

            foreach ($trazabilidadOrdenes as $ordenId => $datos) {
                $ordenPosterior = DB::table('ordenes_pago')
                    ->where('id', $ordenId)
                    ->lockForUpdate()
                    ->first();

                $detallesPosteriores = DB::table(
                    'ordenes_pago_detalles'
                )
                    ->where('orden_pago_id', $ordenId)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $estadoPosterior = [
                    'orden' => $ordenPosterior,
                    'detalles' => $detallesPosteriores->all(),
                ];

                DB::table(
                    'pagos_bancarios_ordenes_trazabilidad'
                )->insert([
                    'pago_bancario_id' =>
                        $pagoBancario->id,

                    'orden_pago_id' =>
                        $ordenId,

                    'estado_anterior' => json_encode(
                        $datos['estado_anterior'],
                        JSON_THROW_ON_ERROR
                    ),

                    'estado_posterior' => json_encode(
                        $estadoPosterior,
                        JSON_THROW_ON_ERROR
                    ),

                    'created_at' => now(),
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Actualizar totales de la importación
            |--------------------------------------------------------------------------
            */

            if ($historial !== null) {
                $historial->increment('cantidad_registros');

                $historial->increment(
                    'total_importado',
                    $pagoBancario->total
                );
            }

            return [
                'pago_bancario_id' => $pagoBancario->id,
                'no_pago' => $noPago,
                'student_id' => $studentId,
                'sede_id' => $sedeId,
                'periodo_lectivo_id' => $periodoId,
                'operacion_id' => $resultado['operacion_id'],
                'numero_recibo' => $resultado['numero_recibo'],
                'total_recibido' => $resultado['total_recibido'],
                'total_aplicado' => $resultado['total_aplicado'],
                'saldo_favor_generado' =>
                    $resultado['saldo_favor_generado'],
                'distribucion' => array_map(
                    fn ($valor) => $valor / 100,
                    $distribucion
                ),
                'ordenes_afectadas' =>
                    $ordenesAfectadas->values()->all(),
            ];
        }, 3);
    }

    protected function prepararFila(
        array $obligacion,
        int $valor,
        int $formaPagoId,
        Carbon $fechaPago,
        string $noPago
    ): array {
        return [
            'movimiento_id' => $obligacion['id'],
            'concepto_cobro_id' =>
                $obligacion['concepto_cobro_id'] ?? null,
            'concepto' => $obligacion['concepto'],
            'mes' => $obligacion['mes'] ?? null,
            'mes_numero' => $obligacion['mes_numero'] ?? null,
            'valor_original' =>
                $obligacion['valor_original'],
            'valor_vigente' =>
                $obligacion['valor_vigente'],
            'saldo_anterior' =>
                $obligacion['saldo_pendiente'],
            'tipo_limite_extemporaneo_id' =>
                $obligacion['tipo_limite_extemporaneo_id'] ?? null,
            'valor_recibido' => $valor / 100,
            'descuento' => 0,
            'forma_pago_id' => $formaPagoId,
            'numero_referencia' => $noPago,
            'fecha_consignacion' => $fechaPago->toDateString(),
            'detalle' => 'Pago bancario NoPago ' . $noPago,
        ];
    }

    protected function centavos($valor): int
    {
        return (int) round((float) $valor * 100);
    }
}