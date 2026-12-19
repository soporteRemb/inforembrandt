<?php

namespace App\Filament\Pages;

use App\Models\PeriodoLectivo;
use App\Models\OrdenPago;
use App\Models\ConceptoCobro;

use App\Services\Financiero\Pagos\RegistrarOtrosIngresosService;
use App\Services\Financiero\Pagos\PagosService;
use App\Services\Financiero\Pagos\RegistrarPagoService;
use App\Services\Financiero\Pagos\HistorialPagosService;
use App\Services\Financiero\Pagos\DetalleReciboService;
use App\Services\Financiero\Pagos\ImpresionReciboService;
use App\Services\Financiero\Pagos\AnularOperacionPagoService;
use App\Services\Financiero\Pagos\AcuerdosPagoService;
use App\Services\Financiero\Pagos\CrearAcuerdoPagoService;
use App\Services\Financiero\Pagos\ActualizarEstadoAcuerdoPagoService;
use App\Services\Financiero\Pagos\ActualizarAcuerdoPagoService;
use App\Services\Financiero\Pagos\BuscarReciboGlobalService;
use App\Services\Financiero\Pagos\BuscarRecibosOtrosIngresosService;
use App\Services\Financiero\Pagos\ExportarArchivoPlanoBancarioService;
use App\Services\Financiero\Pagos\HistorialOperacionesBancariasService;
use App\Services\Financiero\Pagos\Bancos\LeerArchivoBancoService;
use App\Services\Financiero\Pagos\Bancos\ImportarPagosBancoService;
use App\Services\Financiero\Pagos\Bancos\IdentificarEstudianteBancoService;
use App\Services\Financiero\Pagos\Bancos\BloqueoImportacionBancoService;
use App\Services\Pagos\OrdenPagoService;
use App\Services\Financiero\Pagos\Pdf\ReciboPdfPainter;
use App\Services\Financiero\Pagos\Pdf\ReciboPdfService;
use App\Services\Financiero\Pagos\Pdf\ExtractoPdfService;


use App\Traits\HasPagePermissions;

use Filament\Pages\Page;
use Filament\Notifications\Notification;

use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;

use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

use Throwable;


class Pagos extends Page
{
    use HasPagePermissions;

    protected static ?string $viewPermission =
        'ver_pagos';



    use WithFileUploads;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Financiero';

    protected static ?string $navigationLabel = 'Pagos';

    protected static ?string $title = 'Pagos';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.pagos';

    protected static ?string $slug = 'pagos';

    /*
    |--------------------------------------------------------------------------
    | CONTEXTO ACTIVO
    |--------------------------------------------------------------------------
    */

    public ?int $sede_id = null;

    public ?int $periodo_lectivo_id = null;

    /*
    |--------------------------------------------------------------------------
    | BÚSQUEDA DEL ESTUDIANTE
    |--------------------------------------------------------------------------
    */

    #[Locked]
    public bool $modoOtrosIngresos = false;

    public string $nombrePersona = '';
    public string $documentoPersona = '';
    public string $gradoPersona = '';
    public string $cursoPersona = '';
    public ?int $conceptoOtroIngresoId = null;
    #[Locked]
    public array $conceptosOtrosIngresos = [];
    #[Locked]
    public array $personaColaOtrosIngresos = [];

    public bool $mostrarModalBuscarOtrosIngresos = false;
    public string $buscarOtrosIngresos = '';
    #[Locked]
    public array $resultadosOtrosIngresos = [];

    public string $buscarEstudiante = '';

    public array $resultadosBusqueda = [];

    public ?int $student_id = null;

    public array $estudianteSeleccionado = [];

    public array $resumenFinanciero = [
        'deuda_obligatoria' => 0,
        'penalizaciones' => 0,
        'otros_conceptos' => 0,
        'total_pendiente' => 0,
        'saldo_favor' => 0,
        'total_neto' => 0,
        'cantidad_obligaciones' => 0,
    ];

    public array $obligaciones = [];


    public string $tipoObligacionActiva = 'obligatorio';

    public array $formasPago = [];

    public ?int $movimientoSeleccionadoId = null;

    public string $mesPeriodoPago = '';

    public string $valorPago = '';

    public string $descuentoPago = '0';

    public ?int $formaPagoId = null;

    public string $porcentajeComision = '';

    public string $referenciaPago = '';

    public ?string $fechaConsignacion = null;

    public string $recibiDe = '';

    public string $detallePago = '';

    public array $colaPagos = [];

    public int $secuenciaCola = 0;

    public ?int $ultimoNumeroRecibo = null;

    public ?int $ultimaOperacionPagoId = null;

    public array $historialPagos = [];

    public string $pestanaHistorialPagos = 'recibos';

    public array $resumenHistorial = [
        'pagos' => 0,
        'descuentos' => 0,
        'total_pagado' => 0,
        'cantidad_filas' => 0,
    ];

    public string $filtroHistorialRecibo = '';

    public ?string $filtroHistorialDesde = null;

    public ?string $filtroHistorialHasta = null;

    public string $filtroHistorialEstado = '';
    public string $filtroHistorialConcepto = '';

    public bool $mostrarDetalleRecibo = false;

    public ?int $operacionDetalleReciboId = null;

    public array $detalleRecibo = [];

    public bool $mostrarModalReimpresion = false;

    public string $motivoReimpresion = '';

    public bool $mostrarModalAnulacion = false;

    public ?int $operacionAnularId = null;

    public string $motivoAnulacion = '';

    public array $acuerdosPago = [];


    public bool $mostrarModalAcuerdoPago = false;

    public string $acuerdoPersona = '';

    public string $acuerdoParentesco = '';

    public ?string $acuerdoFechaCompromiso = null;



    public string $acuerdoTexto = '';

    public array $acuerdoEvidencias = [];

    public array $acuerdoEvidenciasNuevas = [];

    public ?string $mensajeEvidencias = null;

    public string $modoModalAcuerdoPago = 'crear';

    public ?int $acuerdoPagoSeleccionadoId = null;

    public array $acuerdoEvidenciasGuardadas = [];

    public string $acuerdoEstado = 'vigente';

    public ?string $acuerdoEstadoModificadoPor = null;

    public ?string $acuerdoEstadoModificadoEn = null;

    public string $filtroAcuerdoTexto = '';

    public string $filtroAcuerdoEstado = '';

    public ?string $filtroAcuerdoDesde = null;

    public ?string $filtroAcuerdoHasta = null;

    public array $acuerdosPagoOriginales = [];

    public bool $mostrarModalBuscarRecibo = false;

    public bool $mostrarModalExportacionBancaria = false;

    public bool $mostrarModalImportacionBancaria = false;

    public $archivoImportacionBancaria = null;

    #[Locked]
    public array $vistaPreviaBancaria = [];

    #[Locked]
    public array $resultadoImportacionBancaria = [];

    #[Locked]
    public ?string $hashArchivoBancario = null;

    #[Locked]
    public array $contextoImportacionBancaria = [];

    public bool $confirmacionContextoBancario = false;

    #[Locked]
    public bool $importacionBancariaFinalizada = false;

    public string $exportacionMes = '';

    public string $exportacionAnio = '';

    public ?string $exportacionFechaVencimiento = null;

    public array $exportacionAdvertencias = [];

    public int $exportacionTotalValidos = 0;

    public bool $exportacionRequiereConfirmacion = false;

    public bool $exportacionValidada = false;

    public string $numeroReciboBusqueda = '';

    public ?string $urlExtractoGenerado = null;


    /*
    |--------------------------------------------------------------------------
    | IMPORTACIÓN DE PAGOS BANCARIOS
    |--------------------------------------------------------------------------
    */

    public function abrirModalImportacionBancaria(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->resetValidation();

        $this->archivoImportacionBancaria = null;
        $this->vistaPreviaBancaria = [];
        $this->resultadoImportacionBancaria = [];
        $this->hashArchivoBancario = null;
        $this->contextoImportacionBancaria = [];
        $this->confirmacionContextoBancario = false;
        $this->importacionBancariaFinalizada = false;

        $this->mostrarModalImportacionBancaria = true;
    }

    public function cerrarModalImportacionBancaria(): void
    {
        $this->mostrarModalImportacionBancaria = false;

        $this->archivoImportacionBancaria = null;
        $this->vistaPreviaBancaria = [];
        $this->resultadoImportacionBancaria = [];
        $this->hashArchivoBancario = null;
        $this->contextoImportacionBancaria = [];
        $this->confirmacionContextoBancario = false;
        $this->importacionBancariaFinalizada = false;

        $this->resetValidation();
    }

    public function updatedArchivoImportacionBancaria(): void
    {
        $this->vistaPreviaBancaria = [];
        $this->resultadoImportacionBancaria = [];
        $this->hashArchivoBancario = null;
        $this->contextoImportacionBancaria = [];
        $this->confirmacionContextoBancario = false;
        $this->importacionBancariaFinalizada = false;

        $this->resetValidation();
    }

    protected function obtenerContextoImportacionBancaria(): array
    {
        $sedeId = (int) session('sede_id');
        $anio = session('anio');

        $periodo = \Illuminate\Support\Facades\DB::table(
            'periodos_lectivos'
        )
            ->where('sede_id', $sedeId)
            ->when(
                $anio,
                fn ($query) => $query->where(
                    'nombre',
                    (string) $anio
                ),
                fn ($query) => $query->where(
                    'id',
                    (int) session('periodo_lectivo_id')
                )
            )
            ->first();

        $sede = \Illuminate\Support\Facades\DB::table('sedes')
            ->where('id', $sedeId)
            ->where('activa', true)
            ->first();

        if (
            ! $sede
            || ! $periodo
            || $sedeId !== (int) $this->sede_id
            || (int) $periodo->id !== (int) $this->periodo_lectivo_id
        ) {
            throw new \DomainException(
                'El contexto de sede o periodo lectivo ha cambiado. '
                . 'Actualice la pantalla antes de importar.'
            );
        }

        return [
            'sede_id' => $sedeId,
            'periodo_lectivo_id' => (int) $periodo->id,
            'sede' => $sede->nombre,
            'periodo' => $periodo->nombre,
        ];
    }

    protected function validarContextoRegistrosBancarios(
        array $lectura,
        array $contexto
    ): array {
        $identificador = app(
            IdentificarEstudianteBancoService::class
        );

        $validos = [];
        $inconsistencias = [];

        foreach ($lectura['registros'] as $registro) {
            try {
                $identificador->identificar(
                    registro: $registro,
                    sedeId: $contexto['sede_id'],
                    periodoLectivoId: $contexto['periodo_lectivo_id'],
                );

                $validos[] = $registro;

            } catch (\DomainException $e) {
                $inconsistencias[] = [
                    'fila' => $registro['fila'] ?? null,
                    'no_pago' => $registro['no_pago'] ?? '',
                    'tipo' => 'contexto',
                    'motivo' => $e->getMessage(),
                ];
            }
        }

        return [
            'validos' => $validos,
            'inconsistencias' => $inconsistencias,
        ];
    }

    public function previsualizarImportacionBancaria(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->vistaPreviaBancaria = [];
        $this->hashArchivoBancario = null;
        $this->contextoImportacionBancaria = [];
        $this->confirmacionContextoBancario = false;

        $this->validate([
            'archivoImportacionBancaria' => [
                'required',
                'file',
                'mimetypes:application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/CDFV2,application/x-ole-storage',
                'max:10240',
            ],
        ]);

        try {
            $ruta = $this->archivoImportacionBancaria
                ->getRealPath();

            $resultado = app(
                LeerArchivoBancoService::class
            )->leer($ruta);

            $contexto = $this->obtenerContextoImportacionBancaria();

            $validacion = $this->validarContextoRegistrosBancarios(
                $resultado,
                $contexto
            );

            $resultado['registros_validos_contexto'] = count(
                $validacion['validos']
            );

            $resultado['inconsistencias_contexto'] =
                $validacion['inconsistencias'];

            $resultado['inconsistencias'] = array_merge(
                $resultado['inconsistencias'] ?? [],
                $validacion['inconsistencias']
            );

            $this->contextoImportacionBancaria = $contexto;

            $this->vistaPreviaBancaria = $resultado;

            $this->hashArchivoBancario = hash_file(
                'sha256',
                $ruta
            );

            if (empty($resultado['registros'])) {
                Notification::make()
                    ->title('No se encontraron registros válidos.')
                    ->warning()
                    ->send();

                return;
            }

            Notification::make()
                ->title('Archivo bancario leído correctamente.')
                ->body(
                    'Revise los registros antes de confirmar.'
                )
                ->success()
                ->send();

        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title('No fue posible leer el archivo bancario.')
                ->body(
                    'Verifique la estructura y el formato del Excel.'
                )
                ->danger()
                ->send();
        }
    }

    public function confirmarImportacionBancaria(): void
    {
        abort_unless(static::canAccess(), 403);

        if (
            ! $this->mostrarModalImportacionBancaria
            || $this->importacionBancariaFinalizada
            || ! $this->hashArchivoBancario
            || empty($this->vistaPreviaBancaria['registros'])
        ) {
            return;
        }

        $this->validate([
            'archivoImportacionBancaria' => [
                'required',
                'file',
                'mimetypes:application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/CDFV2,application/x-ole-storage',
                'max:10240',
            ],
        ]);

        if (! empty($this->colaPagos)) {
            Notification::make()
                ->title('Existen pagos manuales en la cola.')
                ->body(
                    'Finalice o retire esos pagos antes de importar.'
                )
                ->warning()
                ->send();

            return;
        }

        try {
            $ruta = $this->archivoImportacionBancaria
                ->getRealPath();

            if (
                hash_file('sha256', $ruta)
                !== $this->hashArchivoBancario
            ) {
                $this->vistaPreviaBancaria = [];
                $this->hashArchivoBancario = null;

                Notification::make()
                    ->title('El archivo bancario ha cambiado.')
                    ->body('Debe generar nuevamente la vista previa.')
                    ->warning()
                    ->send();

                return;
            }

            $contexto = $this->obtenerContextoImportacionBancaria();

            if ($contexto !== $this->contextoImportacionBancaria) {
                $this->vistaPreviaBancaria = [];
                $this->hashArchivoBancario = null;
                $this->contextoImportacionBancaria = [];
                $this->confirmacionContextoBancario = false;

                Notification::make()
                    ->title('El contexto de importación ha cambiado.')
                    ->body('Debe generar nuevamente la vista previa.')
                    ->warning()
                    ->send();

                return;
            }

            // Leer nuevamente el archivo original.
            $lectura = app(
                LeerArchivoBancoService::class
            )->leer($ruta);

            $validacion = $this->validarContextoRegistrosBancarios(
                $lectura,
                $contexto
            );

            if (
                $validacion['inconsistencias']
                !== ($this->vistaPreviaBancaria['inconsistencias_contexto'] ?? [])
            ) {
                $this->vistaPreviaBancaria = [];
                $this->hashArchivoBancario = null;
                $this->contextoImportacionBancaria = [];
                $this->confirmacionContextoBancario = false;

                Notification::make()
                    ->title('Las condiciones de importación han cambiado.')
                    ->body('Genere nuevamente la vista previa.')
                    ->warning()
                    ->send();

                return;
            }

            if (
                ! empty($validacion['inconsistencias'])
                && ! $this->confirmacionContextoBancario
            ) {
                Notification::make()
                    ->title('Debe confirmar el periodo lectivo.')
                    ->warning()
                    ->send();

                return;
            }

            /*
            |--------------------------------------------------------------------------
            | Procesar importación bancaria bajo bloqueo exclusivo
            |--------------------------------------------------------------------------
            */

            $resultado = app(
                BloqueoImportacionBancoService::class
            )->ejecutar(
                sedeId: $contexto['sede_id'],
                accion: function () use ($contexto, $validacion) {
                    $servicioHistorial = app(
                        HistorialOperacionesBancariasService::class
                    );

                    $historial = $servicioHistorial->iniciarImportacion(
                        sedeId: $contexto['sede_id'],
                        periodoLectivoId: $contexto['periodo_lectivo_id'],
                        usuario: auth()->user(),
                        nombreArchivo: $this->archivoImportacionBancaria
                            ->getClientOriginalName(),
                    );

                    try {
                        $resultado = app(
                            ImportarPagosBancoService::class
                        )->importar(
                            registros: $validacion['validos'],
                            registradoPor: (int) auth()->id(),
                            sedeId: $contexto['sede_id'],
                            periodoLectivoId: $contexto['periodo_lectivo_id'],
                            historialId: $historial->id,
                        );
                    } catch (Throwable $e) {
                        try {
                            $servicioHistorial->finalizarImportacion(
                                historialId: $historial->id,
                                interrumpida: true,
                            );
                        } catch (Throwable $errorHistorial) {
                            report($errorHistorial);
                        }

                        throw $e;
                    }

                    $servicioHistorial->finalizarImportacion(
                        historialId: $historial->id,
                    );

                    return $resultado;
                }
            );

            $resultado['inconsistencias'] = array_merge(
                $validacion['inconsistencias'],
                $resultado['inconsistencias']
            );

            $resultado['omitidos'] += count(
                $validacion['inconsistencias']
            );

            $inconsistenciasLectura = collect(
                $lectura['inconsistencias'] ?? []
            )->map(fn ($registro) => [
                'fila' => $registro['fila'] ?? null,
                'no_pago' => $registro['no_pago'] ?? '',
                'tipo' => 'lectura',
                'motivo' => $registro['motivo'],
            ])->all();

            $resultado['inconsistencias'] = array_merge(
                $inconsistenciasLectura,
                $resultado['inconsistencias']
            );

            $resultado['omitidos'] += count(
                $inconsistenciasLectura
            );

            $resultado['cantidad_registros'] =
                $lectura['filas_leidas'];

            $this->resultadoImportacionBancaria = $resultado;

            $this->importacionBancariaFinalizada = true;

            $this->hashArchivoBancario = null;

            $this->archivoImportacionBancaria = null;

            $notificacion = Notification::make()
                ->title('Importación bancaria finalizada.')
                ->body(
                    'Procesados: ' . $resultado['procesados']
                    . ' | Duplicados: ' . $resultado['duplicados']
                    . ' | Omitidos: ' . $resultado['omitidos']
                );

            if (
                $resultado['omitidos'] > 0
                || $resultado['duplicados'] > 0
            ) {
                $notificacion->warning();
            } else {
                $notificacion->success();
            }

            $notificacion->send();

        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title('La importación fue interrumpida.')
                ->body(
                    'Algunos pagos podrían haberse guardado. '
                    . 'Puede volver a importar el archivo sin '
                    . 'duplicar los pagos registrados.'
                )
                ->danger()
                ->send();

            return;
        }

        if ($this->student_id) {
            try {
                $this->seleccionarEstudiante(
                    (int) $this->student_id
                );
            } catch (Throwable $e) {
                report($e);

                Notification::make()
                    ->title('Actualice la información del estudiante.')
                    ->warning()
                    ->send();
            }
        }
    }

    public function abrirModalExportacionBancaria(): void
    {
        $this->resetValidation();

        $this->exportacionMes = mb_strtoupper(
            now()->locale('es')->translatedFormat('F')
        );

        $this->exportacionAnio = (string) (session('anio') ?? now()->year);

        $this->exportacionFechaVencimiento = null;

        $this->exportacionAdvertencias = [];
        $this->exportacionTotalValidos = 0;
        $this->exportacionRequiereConfirmacion = false;

        $this->mostrarModalExportacionBancaria = true;

        $this->exportacionValidada = false;
    }

    public function cerrarModalExportacionBancaria(): void
    {
        $this->mostrarModalExportacionBancaria = false;

        $this->resetValidation();
    }


    public function validarExportacionBancaria(): void
    {
        $this->validate([
            'exportacionMes' => [
                'required',
                'in:ENERO,FEBRERO,MARZO,ABRIL,MAYO,JUNIO,JULIO,AGOSTO,SEPTIEMBRE,OCTUBRE,NOVIEMBRE,DICIEMBRE',
            ],
            'exportacionAnio' => [
                'required',
                'integer',
                'between:2000,2100',
            ],
            'exportacionFechaVencimiento' => [
                'required',
                'date_format:Y-m-d',
            ],
        ]);

        $this->exportacionAdvertencias = [];
        $this->exportacionTotalValidos = 0;
        $this->exportacionRequiereConfirmacion = false;

        $this->exportacionValidada = false;

        if (!$this->sede_id || !$this->periodo_lectivo_id) {
            Notification::make()
                ->title('No se encontró una sede o periodo lectivo activo.')
                ->danger()
                ->send();

            return;
        }

        $resultado = app(
            ExportarArchivoPlanoBancarioService::class
        )->validarEstudiantes(
            (int) $this->sede_id,
            (int) $this->periodo_lectivo_id
        );

        $this->exportacionAdvertencias = $resultado['omitibles'];
        $this->exportacionTotalValidos = $resultado['total_validos'];

        if ($resultado['total_validos'] === 0) {
            Notification::make()
                ->title('No hay estudiantes válidos para exportar.')
                ->body('Revise los datos de los estudiantes y sus deudores económicos.')
                ->warning()
                ->send();

            return;
        }

        if ($resultado['total_omitibles'] > 0) {
            $this->exportacionRequiereConfirmacion = true;

            Notification::make()
                ->title('Se encontraron estudiantes con información incompleta.')
                ->body('Revise las advertencias antes de continuar.')
                ->warning()
                ->send();

            return;
        }

        $this->exportacionValidada = true;

        Notification::make()
            ->title('Validación bancaria exitosa.')
            ->body(
                "Se encontraron {$resultado['total_validos']} estudiantes válidos para exportar."
            )
            ->success()
            ->send();
    }

    public function generarExportacionBancaria(
        bool $omitirInvalidos = false
    ): \Symfony\Component\HttpFoundation\StreamedResponse|null {
        $this->validate([
            'exportacionMes' => [
                'required',
                'in:ENERO,FEBRERO,MARZO,ABRIL,MAYO,JUNIO,JULIO,AGOSTO,SEPTIEMBRE,OCTUBRE,NOVIEMBRE,DICIEMBRE',
            ],
            'exportacionAnio' => [
                'required',
                'integer',
                'between:2000,2100',
            ],
            'exportacionFechaVencimiento' => [
                'required',
                'date_format:Y-m-d',
            ],
        ]);

        if (!$this->sede_id || !$this->periodo_lectivo_id) {
            Notification::make()
                ->title('No se encontró una sede o periodo lectivo activo.')
                ->danger()
                ->send();

            return null;
        }

        $servicio = app(ExportarArchivoPlanoBancarioService::class);

        // Revalidar siempre antes de reservar consecutivos.
        $validacion = $servicio->validarEstudiantes(
            (int) $this->sede_id,
            (int) $this->periodo_lectivo_id
        );

        $this->exportacionAdvertencias = $validacion['omitibles'];
        $this->exportacionTotalValidos = $validacion['total_validos'];

        if ($validacion['total_validos'] === 0) {
            $this->exportacionRequiereConfirmacion = false;

            Notification::make()
                ->title('No hay estudiantes válidos para exportar.')
                ->warning()
                ->send();

            return null;
        }

        if (
            $validacion['total_omitibles'] > 0
            && !$omitirInvalidos
        ) {
            $this->exportacionRequiereConfirmacion = true;

            Notification::make()
                ->title('Debe confirmar la omisión de estudiantes.')
                ->warning()
                ->send();

            return null;
        }

        try {
            $resultado = $servicio->generarTxt(
                (int) $this->sede_id,
                (int) $this->periodo_lectivo_id,
                $this->exportacionMes,
                (int) $this->exportacionAnio,
                $this->exportacionFechaVencimiento,
                $omitirInvalidos
            );

            if (!$resultado['generado']) {
                $this->exportacionRequiereConfirmacion =
                    $resultado['requiere_confirmacion'];

                $this->exportacionAdvertencias =
                    $resultado['validacion']['omitibles'];

                $this->exportacionTotalValidos =
                    $resultado['validacion']['total_validos'];

                return null;
            }

            // Registrar únicamente archivos bancarios generados.
            try {
                app(HistorialOperacionesBancariasService::class)
                    ->registrarExportacion(
                        sedeId: (int) $this->sede_id,
                        periodoLectivoId: (int) $this->periodo_lectivo_id,
                        usuario: auth()->user(),
                        nombreArchivo: $resultado['nombre_archivo'],
                        cantidadRegistros: (int) $resultado['total_registros'],
                    );
            } catch (Throwable $e) {
                report($e);
            }

            $this->mostrarModalExportacionBancaria = false;
            $this->exportacionRequiereConfirmacion = false;

            Notification::make()
                ->title('Archivo bancario generado correctamente.')
                ->body(
                    "Se generaron {$resultado['total_registros']} registros."
                )
                ->success()
                ->send();

            return response()->streamDownload(
                function () use ($resultado) {
                    echo $resultado['contenido'];
                },
                $resultado['nombre_archivo'],
                [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                ]
            );
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title('No fue posible generar el archivo bancario.')
                ->body('Revise el registro de errores del sistema.')
                ->danger()
                ->send();

            return null;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CARGA INICIAL
    |--------------------------------------------------------------------------
    */

    public function mount(): void
    {
        $this->sede_id = (int) session('sede_id');

        $anioActivo = session('anio');

        $this->periodo_lectivo_id = null;

        /*
        |--------------------------------------------------------------------------
        | Resolver el periodo lectivo desde el contexto real de la sesión
        |--------------------------------------------------------------------------
        |
        | La pantalla de Pagos debe trabajar exactamente con la sede y el año
        | con los que inició sesión el usuario.
        |
        | Ejemplo:
        | Rembrandt 2026 → periodo Rembrandt 2026
        |
        | Nunca debe tomar simplemente el periodo más reciente, porque podrían
        | existir periodos futuros como 2027.
        */
        if ($this->sede_id && $anioActivo) {
            $this->periodo_lectivo_id = PeriodoLectivo::query()
                ->where('sede_id', $this->sede_id)
                ->where('nombre', (string) $anioActivo)
                ->value('id');
        }

        /*
        |--------------------------------------------------------------------------
        | Compatibilidad con sesiones que ya guarden directamente el periodo
        |--------------------------------------------------------------------------
        */
        if (
            ! $this->periodo_lectivo_id
            && session('periodo_lectivo_id')
        ) {
            $this->periodo_lectivo_id = (int) session(
                'periodo_lectivo_id'
            );
        }

        $this->formasPago = app(PagosService::class)
            ->obtenerFormasPagoActivas()
            ->map(fn ($forma) => [
                'id' => $forma->id,
                'nombre' => $forma->nombre,
                'requiere_referencia' => (bool) $forma->requiere_referencia,
                'requiere_fecha_consignacion' => (bool) $forma->requiere_fecha_consignacion,
                'aplica_comision_bancaria' => (bool) $forma->aplica_comision_bancaria,
            ])
            ->values()
            ->toArray();

        $this->formaPagoId = $this->formasPago[0]['id'] ?? null;
    }

    /*
    |--------------------------------------------------------------------------
    | BÚSQUEDA EN TIEMPO REAL
    |--------------------------------------------------------------------------
    */

    public function updatedBuscarEstudiante(): void
    {
        if ($this->modoOtrosIngresos) {
            return;
        }

        $termino = trim($this->buscarEstudiante);

        if (
            mb_strlen($termino) < 2
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            $this->resultadosBusqueda = [];

            return;
        }

        $estudiantes = app(PagosService::class)
            ->cartera()
            ->buscarEstudiantes(
                sedeId: $this->sede_id,
                periodoLectivoId: $this->periodo_lectivo_id,
                termino: $termino,
            );

        $this->resultadosBusqueda = $estudiantes
            ->map(function ($student) {
                $nombreCompleto = trim(
                    ($student->primer_nombre ?? '') . ' ' .
                    ($student->segundo_nombre ?? '') . ' ' .
                    ($student->primer_apellido ?? '') . ' ' .
                    ($student->segundo_apellido ?? '')
                );

                return [
                    'id' => $student->id,
                    'nombre' => $nombreCompleto,
                    'documento' => $student->documento ?: '-',
                    'codigo' => $student->codigo ?: '-',
                    'curso' => $student->course?->curso
                        ?? $student->course?->descripcion
                        ?? '-',
                    'grado' => $student->course?->grado
                        ?? $student->ultimo_grado
                        ?? '-',
                    'estado' => $student->estado ?: '-',
                ];
            })
            ->values()
            ->toArray();
    }

    /*
    |--------------------------------------------------------------------------
    | SELECCIONAR ESTUDIANTE
    |--------------------------------------------------------------------------
    */

    public function seleccionarEstudiante(int $studentId): void
    {
        if ($this->modoOtrosIngresos) {
            return;
        }
        if (! $this->sede_id || ! $this->periodo_lectivo_id) {
            return;
        }

        $this->colaPagos = [];
        $this->secuenciaCola = 0;
        $this->recibiDe = '';
        $this->detallePago = '';

        $student = app(PagosService::class)
            ->cartera()
            ->obtenerEstudiante(
                studentId: $studentId,
                sedeId: $this->sede_id,
                periodoLectivoId: $this->periodo_lectivo_id,
            );

        if (! $student) {
            $this->limpiarEstudiante();

            return;
        }

        $nombreCompleto = trim(
            ($student->primer_nombre ?? '') . ' ' .
            ($student->segundo_nombre ?? '') . ' ' .
            ($student->primer_apellido ?? '') . ' ' .
            ($student->segundo_apellido ?? '')
        );

        $iniciales = mb_strtoupper(
            mb_substr($student->primer_nombre ?? '', 0, 1) .
            mb_substr($student->primer_apellido ?? '', 0, 1)
        );

        $acudiente = $student->guardians
            ->firstWhere('pivot.estado', 'activo')
            ?? $student->guardians->first();

        $this->student_id = $student->id;

        $this->estudianteSeleccionado = [
            'id' => $student->id,
            'nombre' => $nombreCompleto,
            'iniciales' => $iniciales ?: 'ES',
            'documento' => $student->documento ?: '-',
            'tipo_documento' => $student->tipo_documento ?: '-',
            'codigo' => $student->codigo ?: '-',
            'foto' => $student->foto,
            'grado' => $student->course?->grado
                ?? $student->ultimo_grado
                ?? '-',
            'curso' => $student->course?->curso
                ?? $student->course?->descripcion
                ?? '-',
            'jornada' => $student->course?->jornada ?? 'Completa',
            'estado' => $student->estado ?: '-',
            'acudiente' => $acudiente?->nombre ?? '',
            'parentesco' => $acudiente?->parentesco
                ?? $acudiente?->pivot?->tipo
                ?? '',
        ];

        $this->limpiarFormularioPago();

        $this->resumenFinanciero = app(PagosService::class)
            ->cartera()
            ->obtenerResumen(
                studentId: $student->id,
                sedeId: $this->sede_id,
                periodoLectivoId: $this->periodo_lectivo_id,
            );

        $obligaciones = app(PagosService::class)
            ->cartera()
            ->obtenerObligaciones(
                studentId: $student->id,
                sedeId: $this->sede_id,
                periodoLectivoId: $this->periodo_lectivo_id,
            );

        $this->obligaciones = $obligaciones
            ->map(function (array $obligacion) {
                return [
                    ...$obligacion,

                    'fecha_vencimiento_formateada' => $obligacion['fecha_vencimiento']
                        ? \Carbon\Carbon::parse($obligacion['fecha_vencimiento'])->format('d/m/Y')
                        : 'Sin definir',

                    'mes_mostrado' => $obligacion['mes'] ?? '',
                ];
            })
            ->values()
            ->toArray();

        $this->tipoObligacionActiva = 'obligatorio';
        $this->buscarEstudiante = $nombreCompleto;

        $this->resultadosBusqueda = [];

        $this->cargarHistorialPagos(
            app(HistorialPagosService::class)
        );

        $this->cargarAcuerdosPago(
            app(AcuerdosPagoService::class)
        );
    }



    public function updatedMovimientoSeleccionadoId($movimientoId): void
    {
        if (! $movimientoId) {
            $this->limpiarFormularioPago();

            return;
        }

        $obligacion = collect($this->obligaciones)
            ->firstWhere('id', (int) $movimientoId);

        if (! $obligacion) {
            $this->limpiarFormularioPago();

            return;
        }

        $this->movimientoSeleccionadoId = (int) $movimientoId;

        $this->mesPeriodoPago = $obligacion['mes'] ?? '';

        $this->valorPago = $this->formatearMonedaVisual(
            $obligacion['saldo_pendiente'] ?? 0
        );

        $this->descuentoPago = '0';
    }

    public function getObligacionSeleccionadaProperty(): ?array
    {
        if (! $this->movimientoSeleccionadoId) {
            return null;
        }

        return collect($this->obligaciones)
            ->firstWhere('id', $this->movimientoSeleccionadoId);
    }

    public function getFormaPagoSeleccionadaProperty(): ?array
    {
        if (! $this->formaPagoId) {
            return null;
        }

        return collect($this->formasPago)
            ->firstWhere('id', $this->formaPagoId);
    }

    public function getAplicaComisionBancariaProperty(): bool
    {
        return (bool) (
            $this->formaPagoSeleccionada['aplica_comision_bancaria'] ?? false
        );
    }

    public function getPorcentajeComisionNumericoProperty(): float
    {
        $porcentaje = str_replace(
            ',',
            '.',
            trim($this->porcentajeComision)
        );

        return is_numeric($porcentaje)
            ? (float) $porcentaje
            : 0;
    }

    public function getValorComisionProperty(): float
    {
        if (! $this->aplicaComisionBancaria) {
            return 0;
        }

        return round(
            $this->totalTransaccion
            * $this->porcentajeComisionNumerico / 100,
            2
        );
    }

    public function updatedFormaPagoId(): void
    {
        $this->porcentajeComision = '';
    }

    public function getTotalTransaccionProperty(): float
    {
        $valor = $this->convertirMonedaAFloat($this->valorPago);
        $descuento = $this->convertirMonedaAFloat($this->descuentoPago);

        return max(0, round($valor - $descuento, 2));
    }

    private function convertirMonedaAFloat(string|int|float|null $valor): float
    {
        if ($valor === null || $valor === '') {
            return 0;
        }

        $limpio = preg_replace('/[^\d]/', '', (string) $valor);

        return (float) ($limpio ?: 0);
    }

    private function limpiarFormularioPago(): void
    {
        $this->movimientoSeleccionadoId = null;
        $this->mesPeriodoPago = '';
        $this->valorPago = '';
        $this->descuentoPago = '0';
        $this->referenciaPago = '';
        $this->fechaConsignacion = null;
        $this->detallePago = '';
        $this->porcentajeComision = '';
    }

    public function cambiarTipoObligacion(string $tipo): void
    {
        if (! in_array($tipo, ['obligatorio', 'no_obligatorio'], true)) {
            return;
        }

        $this->tipoObligacionActiva = $tipo;
    }

    public function getObligacionesObligatoriasProperty(): array
    {
        return collect($this->obligaciones)
            ->where('obligatorio', true)
            ->values()
            ->toArray();
    }

    public function getObligacionesNoObligatoriasProperty(): array
    {
        return collect($this->obligaciones)
            ->where('obligatorio', false)
            ->values()
            ->toArray();
    }

    public function getObligacionesVisiblesProperty(): array
    {
        return $this->tipoObligacionActiva === 'obligatorio'
            ? $this->obligacionesObligatorias
            : $this->obligacionesNoObligatorias;
    }

    public function getTotalObligacionesVisiblesProperty(): float
    {
        return (float) collect($this->obligacionesVisibles)
            ->sum('saldo_pendiente');
    }
    /*
    |--------------------------------------------------------------------------
    | LIMPIAR ESTUDIANTE
    |--------------------------------------------------------------------------
    */

    public function limpiarEstudiante(): void
    {
        if ($this->modoOtrosIngresos) {
            return;
        }
        $this->student_id = null;
        $this->estudianteSeleccionado = [];
        $this->buscarEstudiante = '';
        $this->resultadosBusqueda = [];
        $this->obligaciones = [];
        $this->tipoObligacionActiva = 'obligatorio';

        $this->colaPagos = [];
        $this->secuenciaCola = 0;
        $this->recibiDe = '';
        $this->detallePago = '';

        $this->ultimoNumeroRecibo = null;
        $this->ultimaOperacionPagoId = null;
        $this->filtroHistorialConcepto = '';

        $this->limpiarFormularioPago();

        $this->resumenFinanciero = [
            'deuda_obligatoria' => 0,
            'penalizaciones' => 0,
            'otros_conceptos' => 0,
            'total_pendiente' => 0,
            'saldo_favor' => 0,
            'total_neto' => 0,
            'cantidad_obligaciones' => 0,
        ];

        $this->historialPagos = [];

        $this->resumenHistorial = [
            'pagos' => 0,
            'descuentos' => 0,
            'total_pagado' => 0,
            'cantidad_filas' => 0,
        ];

        $this->filtroHistorialRecibo = '';
        $this->filtroHistorialDesde = null;
        $this->filtroHistorialHasta = null;
        $this->filtroHistorialEstado = '';
        $this->acuerdosPago = [];
        $this->acuerdosPagoOriginales = [];

        $this->filtroAcuerdoTexto = '';
        $this->filtroAcuerdoEstado = '';
        $this->filtroAcuerdoDesde = null;
        $this->filtroAcuerdoHasta = null;
    }

    public function getSubtotalColaProperty(): float
    {
        return (float) collect($this->colaPagos)
            ->sum('valor_recibido');
    }

    public function getDescuentosColaProperty(): float
    {
        return (float) collect($this->colaPagos)
            ->sum('descuento');
    }

    public function getTotalAplicadoColaProperty(): float
    {
        return (float) collect($this->colaPagos)
            ->sum('valor_aplicado');
    }

    public function getSaldoFavorGeneradoColaProperty(): float
    {
        return (float) collect($this->colaPagos)
            ->sum('saldo_favor_generado');
    }

    public function getPuedeConfirmarColaProperty(): bool
    {
        if ($this->modoOtrosIngresos) {
            return $this->personaColaOtrosIngresos !== []
                && $this->personaOtrosIngresos() === $this->personaColaOtrosIngresos
                && count($this->colaPagos) > 0
                && $this->subtotalCola > 0;
        }

        return $this->student_id !== null
            && count($this->colaPagos) > 0
            && $this->subtotalCola > 0;
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getValorPagoNumericoProperty(): float
    {
        return $this->convertirMonedaAFloat($this->valorPago);
    }

    public function getDescuentoPagoNumericoProperty(): float
    {
        return $this->convertirMonedaAFloat($this->descuentoPago);
    }

    public function updatedValorPago($valor): void
    {
        $this->valorPago = $this->formatearMonedaVisual($valor);
    }

    public function updatedDescuentoPago($valor): void
    {
        $this->descuentoPago = $this->formatearMonedaVisual($valor);
    }

    private function formatearMonedaVisual(string|int|float|null $valor): string
    {
        $numero = $this->convertirMonedaAFloat($valor);

        return number_format($numero, 0, ',', '.');
    }

    /*
    |--------------------------------------------------------------------------
    | OTROS INGRESOS
    |--------------------------------------------------------------------------
    */

    public function cambiarModoOtrosIngresos(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! empty($this->colaPagos)) {
            Notification::make()->title('Finalice o retire los pagos de la cola antes de cambiar de modo.')->warning()->send();
            return;
        }

        $this->cerrarModalBuscarOtrosIngresos();
        $activar = ! $this->modoOtrosIngresos;
        if ($activar) {
            try {
                $this->obtenerContextoImportacionBancaria();
            } catch (Throwable $e) {
                Notification::make()->title('Actualice el contexto de sede y periodo lectivo.')->warning()->send();
                return;
            }
        }

        $this->modoOtrosIngresos = false;
        $this->limpiarEstudiante();
        $this->nombrePersona = '';
        $this->documentoPersona = '';
        $this->gradoPersona = '';
        $this->cursoPersona = '';
        $this->conceptoOtroIngresoId = null;
        $this->personaColaOtrosIngresos = [];
        $this->conceptosOtrosIngresos = [];
        $this->modoOtrosIngresos = $activar;
        $this->resetValidation();

        $this->formasPago = app(PagosService::class)->obtenerFormasPagoActivas()
            ->filter(fn ($forma) => ! $activar || mb_strtoupper(trim($forma->nombre)) !== 'PSE')
            ->map(fn ($forma) => [
                'id' => $forma->id,
                'nombre' => $forma->nombre,
                'requiere_referencia' => (bool) $forma->requiere_referencia,
                'requiere_fecha_consignacion' => (bool) $forma->requiere_fecha_consignacion,
                'aplica_comision_bancaria' => (bool) $forma->aplica_comision_bancaria,
            ])->values()->toArray();
        $this->formaPagoId = $this->formasPago[0]['id'] ?? null;

        if ($activar) {
            $this->conceptosOtrosIngresos = ConceptoCobro::query()
                ->where('sede_id', $this->sede_id)
                ->where('periodo_lectivo_id', $this->periodo_lectivo_id)
                ->where('activo', true)->orderBy('codigo')->orderBy('id')
                ->get(['id', 'codigo', 'descripcion'])->toArray();
        }
    }

    public function abrirModalBuscarOtrosIngresos(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! $this->modoOtrosIngresos || ! empty($this->colaPagos)) {
            return;
        }

        $this->buscarOtrosIngresos = '';
        $this->resultadosOtrosIngresos = [];
        $this->mostrarModalBuscarOtrosIngresos = true;
    }

    public function cerrarModalBuscarOtrosIngresos(): void
    {
        $this->mostrarModalBuscarOtrosIngresos = false;
        $this->buscarOtrosIngresos = '';
        $this->resultadosOtrosIngresos = [];
    }

    public function updatedBuscarOtrosIngresos(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resultadosOtrosIngresos = [];

        if (! $this->modoOtrosIngresos || ! $this->mostrarModalBuscarOtrosIngresos) {
            return;
        }

        $termino = trim($this->buscarOtrosIngresos);
        if ($termino === '' || mb_strlen($termino) > 255) {
            return;
        }

        try {
            $contexto = $this->obtenerContextoImportacionBancaria();
            $this->resultadosOtrosIngresos = app(BuscarRecibosOtrosIngresosService::class)
                ->buscar($termino, $contexto['sede_id'], $contexto['periodo_lectivo_id']);
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('No fue posible buscar los recibos.')->warning()->send();
        }
    }

    public function verReciboOtrosIngresos(int $operacionPagoId): void
    {
        abort_unless(static::canAccess(), 403);

        if (! $this->modoOtrosIngresos || ! $this->mostrarModalBuscarOtrosIngresos
            || ! empty($this->colaPagos)
            || ! collect($this->resultadosOtrosIngresos)->contains('operacion_pago_id', $operacionPagoId)) {
            return;
        }

        try {
            $contexto = $this->obtenerContextoImportacionBancaria();
            $detalle = app(DetalleReciboService::class)->consultar(
                operacionPagoId: $operacionPagoId,
                studentId: null,
                sedeId: $contexto['sede_id'],
                periodoLectivoId: $contexto['periodo_lectivo_id'],
            );

            if (! ($detalle['es_otros_ingresos'] ?? false)) {
                return;
            }

            $this->detalleRecibo = $detalle;
            $this->operacionDetalleReciboId = $operacionPagoId;
            $this->cerrarModalBuscarOtrosIngresos();
            $this->mostrarDetalleRecibo = true;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('No fue posible abrir el recibo.')->danger()->send();
        }
    }

    protected function personaOtrosIngresos(): array
    {
        return [
            'nombre_persona' => trim($this->nombrePersona),
            'documento_persona' => trim($this->documentoPersona),
            'grado_persona' => trim($this->gradoPersona),
            'curso_persona' => trim($this->cursoPersona),
        ];
    }

    public function getMesesOtrosIngresosProperty(): array
    {
        return [1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL', 5 => 'MAYO', 6 => 'JUNIO', 7 => 'JULIO', 8 => 'AGOSTO', 9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'];
    }

    protected function puedeAdicionarOtroIngreso(): bool
    {
        $persona = $this->personaOtrosIngresos();
        $forma = $this->formaPagoSeleccionada;
        $porcentaje = str_replace(',', '.', trim($this->porcentajeComision));

        return $this->student_id === null
            && $persona['nombre_persona'] !== '' && $persona['documento_persona'] !== ''
            && (empty($this->colaPagos) || $persona === $this->personaColaOtrosIngresos)
            && collect($this->conceptosOtrosIngresos)->contains('id', $this->conceptoOtroIngresoId)
            && ($this->mesPeriodoPago === '' || in_array($this->mesPeriodoPago, $this->mesesOtrosIngresos, true))
            && trim($this->recibiDe) !== '' && $this->totalTransaccion > 0
            && $this->valorPagoNumerico <= 9999999999999.99
            && $forma && mb_strtoupper(trim($forma['nombre'])) !== 'PSE'
            && (! $forma['requiere_referencia'] || trim($this->referenciaPago) !== '')
            && (! $forma['requiere_fecha_consignacion'] || filled($this->fechaConsignacion))
            && (! $this->aplicaComisionBancaria || (preg_match('/^\d{1,3}(?:\.\d{1,4})?$/', $porcentaje) && (float) $porcentaje > 0 && (float) $porcentaje <= 100));
    }

    protected function adicionarOtroIngreso(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->puedeAdicionarOtroIngreso()) {
            Notification::make()->title('Complete los datos requeridos y conserve la misma persona de la cola.')->warning()->send();
            return;
        }
        $this->validate([
            'nombrePersona' => 'required|string|max:255',
            'documentoPersona' => 'required|string|max:50',
            'gradoPersona' => 'nullable|string|max:100',
            'cursoPersona' => 'nullable|string|max:100',
            'recibiDe' => 'required|string|max:180',
            'detallePago' => 'nullable|string|max:500',
            'referenciaPago' => 'nullable|string|max:150',
            'fechaConsignacion' => 'nullable|date_format:Y-m-d',
        ]);
        $concepto = collect($this->conceptosOtrosIngresos)->firstWhere('id', $this->conceptoOtroIngresoId);
        $mes = array_search($this->mesPeriodoPago, $this->mesesOtrosIngresos, true);
        $this->personaColaOtrosIngresos = $this->personaOtrosIngresos();
        $this->colaPagos[] = [
            'fila_id' => ++$this->secuenciaCola,
            'tipo_registro' => 'otros_ingresos',
            'movimiento_id' => null,
            'concepto_cobro_id' => $concepto['id'],
            'concepto' => $concepto['descripcion'],
            'mes' => $this->mesPeriodoPago,
            'mes_numero' => $mes === false ? null : $mes,
            'valor_original' => $this->valorPagoNumerico,
            'valor_vigente' => $this->valorPagoNumerico,
            'aumento_extemporaneo' => 0,
            'tipo_limite_extemporaneo_id' => null,
            'tipo_limite_texto' => null,
            'fecha_vencimiento_aplicada' => null,
            'saldo_anterior' => 0,
            'descuento' => $this->descuentoPagoNumerico,
            'valor_recibido' => $this->totalTransaccion,
            'valor_aplicado' => 0,
            'saldo_posterior' => 0,
            'saldo_favor_generado' => 0,
            'forma_pago_id' => $this->formaPagoId,
            'forma_pago' => $this->formaPagoSeleccionada['nombre'],
            'porcentaje_comision' => $this->aplicaComisionBancaria ? $this->porcentajeComisionNumerico : 0,
            'valor_comision' => $this->valorComision,
            'numero_referencia' => trim($this->referenciaPago),
            'fecha_consignacion' => $this->fechaConsignacion,
            'recibido_de' => trim($this->recibiDe),
            'detalle' => trim($this->detallePago),
        ];
        $this->conceptoOtroIngresoId = null;
        $this->limpiarTransaccionDespuesDeAdicionar();
        Notification::make()->title('Pago adicionado a la cola.')->success()->send();
    }

    protected function confirmarOtrosIngresos(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->puedeConfirmarCola || $this->student_id !== null || ! auth()->id()
            || ! collect($this->colaPagos)->every(fn ($fila) => ($fila['tipo_registro'] ?? null) === 'otros_ingresos' && empty($fila['movimiento_id']))) {
            Notification::make()->title('Revise la persona y los pagos de la cola.')->warning()->send();
            return;
        }
        try {
            $contexto = $this->obtenerContextoImportacionBancaria();
            $resultado = app(RegistrarOtrosIngresosService::class)->registrar(
                sedeId: $contexto['sede_id'],
                periodoLectivoId: $contexto['periodo_lectivo_id'],
                datosPersona: $this->personaColaOtrosIngresos,
                colaPagos: $this->colaPagos,
                recibidoDe: $this->colaPagos[0]['recibido_de'],
                registradoPor: (int) auth()->id(),
                fechaPago: now(),
            );
        } catch (ValidationException $e) {
            Notification::make()->title('No fue posible registrar los pagos.')->body(collect($e->errors())->flatten()->first())->warning()->send();
            return;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('No fue posible registrar los pagos.')->danger()->send();
            return;
        }
        $this->limpiarColaPagos();
        $this->nombrePersona = $this->documentoPersona = $this->gradoPersona = $this->cursoPersona = '';
        $this->ultimoNumeroRecibo = (int) $resultado['numero_recibo'];
        $this->ultimaOperacionPagoId = (int) $resultado['operacion_id'];
        $this->resetValidation();
        $this->abrirDetalleRecibo(
            $this->ultimaOperacionPagoId,
            app(DetalleReciboService::class),
        );
        Notification::make()->title('Otros ingresos registrados correctamente.')->body('Recibo N.º ' . $this->ultimoNumeroRecibo . ' · Total recibido: $' . number_format($resultado['total_recibido'], 0, ',', '.'))->success()->send();
    }

    public function getPuedeAdicionarPagoProperty(): bool
    {
        if ($this->modoOtrosIngresos) {
            return $this->puedeAdicionarOtroIngreso();
        }
        if (! $this->student_id) {
            return false;
        }

        if (! $this->movimientoSeleccionadoId) {
            return false;
        }

        if (! $this->formaPagoId) {
            return false;
        }

        if (trim($this->recibiDe) === '') {
            return false;
        }

        if ($this->valorPagoNumerico <= 0) {
            return false;
        }

        if ($this->descuentoPagoNumerico < 0) {
            return false;
        }

        if ($this->totalTransaccion <= 0) {
            return false;
        }

        $formaPago = $this->formaPagoSeleccionada;

        if (! $formaPago) {
            return false;
        }

        if ($this->aplicaComisionBancaria) {
            $porcentaje = str_replace(
                ',',
                '.',
                trim($this->porcentajeComision)
            );

            if (
                ! preg_match('/^\d{1,3}(?:\.\d{1,4})?$/', $porcentaje)
                || (float) $porcentaje <= 0
                || (float) $porcentaje > 100
            ) {
                return false;
            }
        }

        /*
        Por decisión funcional de la primera versión, la referencia de
        consignación y la fecha NO bloquean el registro del pago.


        if (
            ($formaPago['requiere_referencia'] ?? false)
            && trim($this->referenciaPago) === ''
        ) {
            return false;
        }

        if (
            ($formaPago['requiere_fecha_consignacion'] ?? false)
            && empty($this->fechaConsignacion)
        ) {
            return false;
        }*/

        return true;
    }

    public function adicionarPagoCola(): void
    {
        if ($this->modoOtrosIngresos) {
            $this->adicionarOtroIngreso();
            return;
        }
        if (! $this->puedeAdicionarPago) {
            Notification::make()
                ->title('Información incompleta.')
                ->body('Complete los datos requeridos antes de adicionar el pago.')
                ->warning()
                ->send();

            return;
        }

        $obligacion = $this->obligacionSeleccionada;

        if (! $obligacion) {
            Notification::make()
                ->title('Seleccione una obligación válida.')
                ->warning()
                ->send();

            return;
        }

        $saldoOriginal = (float) ($obligacion['saldo_pendiente'] ?? 0);

        /*
        * Descontamos lo que ya se haya aplicado a esta misma obligación
        * dentro de la cola actual.
        */
        $cubiertoEnCola = (float) collect($this->colaPagos)
            ->where('movimiento_id', (int) $obligacion['id'])
            ->sum('valor_aplicado');

        $saldoDisponible = max(
            0,
            round($saldoOriginal - $cubiertoEnCola, 2)
        );

        if ($saldoDisponible <= 0) {
            Notification::make()
                ->title('La obligación ya está cubierta en la cola.')
                ->body('Elimine o edite el pago existente antes de adicionar otro.')
                ->warning()
                ->send();

            return;
        }

        $valorRecibido = $this->totalTransaccion;
        $descuento = $this->descuentoPagoNumerico;

        if ($descuento > $saldoDisponible) {
            Notification::make()
                ->title('Descuento no válido.')
                ->body('El descuento no puede superar el saldo pendiente de la obligación.')
                ->warning()
                ->send();

            return;
        }

        /*
        * El descuento también reduce la deuda, aunque no es dinero recibido.
        */
        $valorCubierto = $valorRecibido + $descuento;

        $valorAplicado = min(
            $saldoDisponible,
            $valorCubierto
        );

        /*
        * El dinero que exceda lo necesario queda como saldo a favor general.
        */
        $dineroNecesario = max(
            0,
            $saldoDisponible - $descuento
        );

        $saldoFavorGenerado = max(
            0,
            round($valorRecibido - $dineroNecesario, 2)
        );

        $formaPago = $this->formaPagoSeleccionada;

        $this->secuenciaCola++;

        $this->colaPagos[] = [
            'fila_id' => $this->secuenciaCola,
            'movimiento_id' => (int) $obligacion['id'],
            'concepto_cobro_id' => $obligacion['concepto_cobro_id'] ?? null,

            'valor_original' => (float) (
                $obligacion['valor_original']
                ?? $obligacion['valor_base']
                ?? 0
            ),

            'valor_vigente' => (float) (
                $obligacion['valor_vigente']
                ?? $obligacion['valor_causado']
                ?? 0
            ),

            'aumento_extemporaneo' => (float) (
                $obligacion['aumento_extemporaneo']
                ?? 0
            ),

            'tipo_limite_extemporaneo_id' =>
                $obligacion['tipo_limite_extemporaneo_id']
                ?? null,

            'tipo_limite_texto' =>
                $obligacion['tipo_limite_texto']
                ?? null,

            'fecha_vencimiento_aplicada' =>
                $obligacion['fecha_vencimiento_aplicada']
                ?? null,

            'concepto' => $obligacion['concepto'],
            'mes' => $obligacion['mes'] ?? '',
            'mes_numero' => $obligacion['mes_numero'] ?? null,

            'saldo_anterior' => $saldoDisponible,
            'descuento' => $descuento,
            'valor_recibido' => $valorRecibido,
            'valor_aplicado' => $valorAplicado,
            'saldo_posterior' => max(
                0,
                round($saldoDisponible - $valorAplicado, 2)
            ),
            'saldo_favor_generado' => $saldoFavorGenerado,

            'forma_pago_id' => $this->formaPagoId,
            'forma_pago' => $formaPago['nombre'] ?? 'Sin definir',
            'porcentaje_comision' => $this->aplicaComisionBancaria
                ? $this->porcentajeComisionNumerico
                : 0,

            'valor_comision' => $this->valorComision,
            'numero_referencia' => trim($this->referenciaPago),
            'fecha_consignacion' => $this->fechaConsignacion,

            'recibido_de' => trim($this->recibiDe),
            'detalle' => trim($this->detallePago),
        ];

        $this->limpiarTransaccionDespuesDeAdicionar();

        Notification::make()
            ->title('Pago adicionado a la cola.')
            ->success()
            ->send();
    }

    private function limpiarTransaccionDespuesDeAdicionar(): void
    {
        $this->movimientoSeleccionadoId = null;
        $this->mesPeriodoPago = '';
        $this->valorPago = '';
        $this->descuentoPago = '0';
        $this->referenciaPago = '';
        $this->fechaConsignacion = null;
        $this->detallePago = '';
        $this->porcentajeComision = '';

        unset(
            $this->obligacionSeleccionada,
            $this->valorPagoNumerico,
            $this->descuentoPagoNumerico,
            $this->porcentajeComisionNumerico,
            $this->valorComision,
            $this->totalTransaccion,
            $this->puedeAdicionarPago,
        );
    }

    public function eliminarPagoCola(int $filaId): void
    {
        $this->colaPagos = collect($this->colaPagos)
            ->reject(fn (array $fila) => $fila['fila_id'] === $filaId)
            ->values()
            ->toArray();

        if ($this->modoOtrosIngresos && empty($this->colaPagos)) {
            $this->personaColaOtrosIngresos = [];
        }
    }

    public function limpiarColaPagos(): void
    {
        $this->personaColaOtrosIngresos = [];
        $this->conceptoOtroIngresoId = null;
        $this->colaPagos = [];
        $this->secuenciaCola = 0;

        /*
        * Se cancela completamente la transacción actual.
        */
        $this->recibiDe = '';
        $this->detallePago = '';

        $this->limpiarFormularioPago();

        unset(
            $this->subtotalCola,
            $this->descuentosCola,
            $this->totalAplicadoCola,
            $this->saldoFavorGeneradoCola,
            $this->puedeConfirmarCola,
        );
    }

    public function confirmarPagos(
        RegistrarPagoService $registrarPagoService
    ): void {
        if ($this->modoOtrosIngresos) {
            $this->confirmarOtrosIngresos();
            return;
        }
        if (collect($this->colaPagos)->contains(fn ($fila) => ($fila['tipo_registro'] ?? null) === 'otros_ingresos')) {
            Notification::make()->title('No se pueden mezclar tipos de pago.')->warning()->send();
            return;
        }
        if (! $this->puedeConfirmarCola) {
            Notification::make()
                ->title('No hay pagos para confirmar.')
                ->body('Adicione al menos un pago válido a la cola.')
                ->warning()
                ->send();

            return;
        }

        if (! $this->student_id) {
            Notification::make()
                ->title('Seleccione un estudiante.')
                ->warning()
                ->send();

            return;
        }

        $usuarioId = auth()->id();

        if (! $usuarioId) {
            Notification::make()
                ->title('No se encontró el usuario de la sesión.')
                ->danger()
                ->send();

            return;
        }

        try {
            $resultado = $registrarPagoService->registrar(
                sedeId: (int) $this->sede_id,
                periodoLectivoId: (int) $this->periodo_lectivo_id,
                studentId: (int) $this->student_id,
                colaPagos: $this->colaPagos,
                recibidoDe: $this->recibiDe,
                registradoPor: (int) $usuarioId,
                fechaPago: now(),
            );

            /*
            |--------------------------------------------------------------------------
            | Guardar referencias antes de limpiar la atención
            |--------------------------------------------------------------------------
            */
            $operacionPagoId = (int) $resultado['operacion_id'];
            $numeroRecibo = (int) $resultado['numero_recibo'];
            $studentId = (int) $this->student_id;

            $this->ultimoNumeroRecibo = $numeroRecibo;
            $this->ultimaOperacionPagoId = $operacionPagoId;

            /*
            |--------------------------------------------------------------------------
            | Limpiar la atención confirmada
            |--------------------------------------------------------------------------
            */
            $this->colaPagos = [];
            $this->secuenciaCola = 0;

            $this->resetValidation();

            unset(
                $this->subtotalCola,
                $this->descuentosCola,
                $this->totalAplicadoCola,
                $this->saldoFavorGeneradoCola,
                $this->puedeConfirmarCola,
            );

            $this->limpiarFormularioPago();



            /*
            |--------------------------------------------------------------------------
            | Recargar cartera del estudiante
            |--------------------------------------------------------------------------
            | Al volver a consultar:
            | - las obligaciones pagadas completamente desaparecen;
            | - los abonos parciales permanecen con su nuevo saldo;
            | - los saldos a favor generados aparecen en el resumen;
            | - el historial incluye el recibo recién registrado.
            */
            $this->seleccionarEstudiante($studentId);

            /*
            * La operación anterior terminó. La próxima atención comienza
            * sin conservar la persona de quien se recibió el dinero.
            */
            $this->recibiDe = '';
            $this->detallePago = '';

            /*
            * seleccionarEstudiante() puede limpiar propiedades de la atención.
            * Restauramos la referencia del recibo recién confirmado.
            */
            $this->ultimoNumeroRecibo = $numeroRecibo;
            $this->ultimaOperacionPagoId = $operacionPagoId;

            /*
            |--------------------------------------------------------------------------
            | Abrir automáticamente el detalle del recibo recién generado
            |--------------------------------------------------------------------------
            */
            $this->abrirDetalleRecibo(
                $operacionPagoId,
                app(DetalleReciboService::class),
            );

            Notification::make()
                ->title('Pagos registrados correctamente.')
                ->body(
                    'Recibo N.º '
                    . $numeroRecibo
                    . ' · Total recibido: $'
                    . number_format(
                        $resultado['total_recibido'],
                        0,
                        ',',
                        '.'
                    )
                )
                ->success()
                ->send();
        } catch (ValidationException $exception) {
            $mensaje = collect($exception->errors())
                ->flatten()
                ->first();

            Notification::make()
                ->title('No fue posible registrar los pagos.')
                ->body($mensaje ?: 'Revise la información de la cola.')
                ->warning()
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Ocurrió un error al registrar los pagos.')
                ->body(
                    'No se guardó ninguna parte de la operación. '
                    . 'Revise el registro del sistema.'
                )
                ->danger()
                ->send();
        }
    }

    public function pendienteObligacionEnCola(int $movimientoId): float
    {
        $obligacion = collect($this->obligaciones)
            ->firstWhere('id', $movimientoId);

        if (! $obligacion) {
            return 0;
        }

        $saldoOriginal = (float) ($obligacion['saldo_pendiente'] ?? 0);

        $totalCubiertoEnCola = (float) collect($this->colaPagos)
            ->where('movimiento_id', $movimientoId)
            ->sum('valor_aplicado');

        return max(
            0,
            round($saldoOriginal - $totalCubiertoEnCola, 2)
        );
    }

    public function esUltimaFilaDeObligacion(int $filaId, int $movimientoId): bool
    {
        $ultimaFila = collect($this->colaPagos)
            ->where('movimiento_id', $movimientoId)
            ->last();

        return (int) ($ultimaFila['fila_id'] ?? 0) === $filaId;
    }

    public function cambiarPestanaHistorialPagos(string $pestana): void
    {
        if (in_array($pestana, ['recibos', 'ordenes'], true)) {
            $this->pestanaHistorialPagos = $pestana;
        }
    }

    public function getOrdenesPagoProperty(): array
    {
        if (
            ! static::canAccess()
            || ! $this->student_id
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            return [];
        }

        return OrdenPago::query()
            ->whereHas('detalles', function ($query) {
                $query
                    ->where('student_id', $this->student_id)
                    ->where('sede_id', $this->sede_id)
                    ->where('periodo_lectivo_id', $this->periodo_lectivo_id);
            })
            ->with(['detalles', 'usuarioCancelacion'])
            ->latest()
            ->orderByDesc('id')
            ->get()
            ->map(function (OrdenPago $orden) {
                return [
                    'id' => $orden->id,
                    'referencia' => $orden->referencia,
                    'fecha' => $orden->created_at?->format('d/m/Y h:i a'),
                    'metodo_pago' => strtoupper($orden->metodo_pago),
                    'total' => (float) $orden->total,
                    'estado' => $orden->estado,

                    'origen_cancelacion' => $orden->origen_cancelacion,

                    'usuario_cancelacion' => $orden->usuarioCancelacion?->name,

                    'fecha_cancelacion' => $orden->cancelada_en?->format('d/m/Y h:i:s a'),

                    'varios_estudiantes' => $orden->detalles
                        ->pluck('student_id')
                        ->unique()
                        ->count() > 1,

                    'cancelable' =>
                        $orden->estado === 'pendiente'
                        && $orden->confirmada_en === null
                        && $orden->detalles->isNotEmpty()
                        && $orden->detalles->every(
                            fn ($detalle) =>
                                $detalle->estado === 'pendiente'
                                && $detalle->aplicacion_pago_id === null
                        ),
                ];
            })
            ->toArray();
    }

    public function cancelarOrdenPago(int $ordenId): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $contexto = $this->obtenerContextoImportacionBancaria();

            app(OrdenPagoService::class)->cancelarOrden(
                ordenId: $ordenId,
                studentId: (int) $this->student_id,
                sedeId: $contexto['sede_id'],
                periodoLectivoId: $contexto['periodo_lectivo_id'],
            );

            Notification::make()
                ->title('Orden de pago cancelada')
                ->body('Las obligaciones podrán seleccionarse nuevamente en el portal del acudiente.')
                ->success()
                ->send();

        } catch (ValidationException $exception) {
            Notification::make()
                ->title('No fue posible cancelar la orden')
                ->body(
                    collect($exception->errors())
                        ->flatten()
                        ->first()
                )
                ->warning()
                ->send();

        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('No fue posible cancelar la orden')
                ->danger()
                ->send();
        }
    }

    public function cargarHistorialPagos(
        HistorialPagosService $historialPagosService
    ): void {
        if (
            ! $this->student_id
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            $this->historialPagos = [];

            $this->resumenHistorial = [
                'pagos' => 0,
                'descuentos' => 0,
                'total_pagado' => 0,
                'cantidad_filas' => 0,
            ];

            return;
        }

        $resultado = $historialPagosService->consultar(
            studentId: (int) $this->student_id,
            sedeId: (int) $this->sede_id,
            periodoLectivoId: (int) $this->periodo_lectivo_id,
            numeroRecibo: $this->filtroHistorialRecibo,
            concepto: $this->filtroHistorialConcepto,
            fechaDesde: $this->filtroHistorialDesde,
            fechaHasta: $this->filtroHistorialHasta,
            estado: $this->filtroHistorialEstado,
        );

        $this->historialPagos = $resultado['filas'];

        $this->resumenHistorial = $resultado['resumen'];
    }

    public function updatedFiltroHistorialRecibo(): void
    {
        $this->cargarHistorialPagos(
            app(HistorialPagosService::class)
        );
    }

    public function updatedFiltroHistorialDesde(): void
    {
        $this->cargarHistorialPagos(
            app(HistorialPagosService::class)
        );
    }

    public function updatedFiltroHistorialHasta(): void
    {
        $this->cargarHistorialPagos(
            app(HistorialPagosService::class)
        );
    }

    public function updatedFiltroHistorialEstado(): void
    {
        $this->cargarHistorialPagos(
            app(HistorialPagosService::class)
        );
    }

    public function updatedFiltroHistorialConcepto(): void
    {
        $this->cargarHistorialPagos(
            app(HistorialPagosService::class)
        );
    }

    public function abrirDetalleRecibo(
        int $operacionPagoId,
        DetalleReciboService $detalleReciboService,
    ): void {
        if (
            (! $this->student_id && ! $this->modoOtrosIngresos)
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            return;
        }

        try {
            $this->detalleRecibo = $detalleReciboService->consultar(
                operacionPagoId: $operacionPagoId,
                studentId: $this->modoOtrosIngresos
                    ? null
                    : (int) $this->student_id,
                sedeId: (int) $this->sede_id,
                periodoLectivoId: (int) $this->periodo_lectivo_id,
            );

            $this->operacionDetalleReciboId = $operacionPagoId;
            $this->mostrarDetalleRecibo = true;
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('No fue posible abrir el recibo.')
                ->body('La información del recibo no está disponible.')
                ->danger()
                ->send();
        }
    }

    public function reciboRequiereCartaCompleta(): bool
    {
        if (empty($this->detalleRecibo)) {
            return false;
        }

        return app(ReciboPdfPainter::class)
            ->requiereCartaCompleta($this->detalleRecibo);
    }

    public function reciboSuperaCartaCompleta(): bool
    {
        if (empty($this->detalleRecibo)) {
            return false;
        }

        return app(ReciboPdfPainter::class)
            ->superaCartaCompleta($this->detalleRecibo);
    }

    public function cerrarDetalleRecibo(): void
    {
        $this->mostrarDetalleRecibo = false;
        $this->operacionDetalleReciboId = null;
        $this->detalleRecibo = [];
    }


    protected function obtenerStudentIdReciboImpresion(): ?int
    {
        abort_unless(static::canAccess(), 403);

        $contexto = $this->obtenerContextoImportacionBancaria();

        $operacion = \App\Models\OperacionPago::query()
            ->whereKey($this->operacionDetalleReciboId)
            ->where('sede_id', $contexto['sede_id'])
            ->where('periodo_lectivo_id', $contexto['periodo_lectivo_id'])
            ->firstOrFail();

        if (
            $operacion->student_id === null
            && $operacion->recibos()->where(
                'tipo_registro',
                \App\Models\ReciboPago::TIPO_OTROS_INGRESOS
            )->exists()
        ) {
            return null;
        }

        if (
            ! $this->student_id
            || (int) $operacion->student_id !== (int) $this->student_id
        ) {
            throw ValidationException::withMessages([
                'impresion' => 'El recibo no corresponde al estudiante seleccionado.',
            ]);
        }

        return (int) $operacion->student_id;
    }

    public function imprimirRecibo(
        ReciboPdfService $reciboPdfService,
        DetalleReciboService $detalleReciboService,
    ): void {
        if (
            ! $this->operacionDetalleReciboId
            || (
                ! $this->student_id
                && ! ($this->detalleRecibo['es_otros_ingresos'] ?? false)
            )
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            Notification::make()
                ->title('No se encontró el recibo.')
                ->warning()
                ->send();

            return;
        }

        $usuarioId = auth()->id();

        if (! $usuarioId) {
            Notification::make()
                ->title('No se encontró el usuario de la sesión.')
                ->danger()
                ->send();

            return;
        }

        try {
            $studentId = $this->obtenerStudentIdReciboImpresion();

            /*
            |--------------------------------------------------------------------------
            | Generar PDF y registrar impresión original
            |--------------------------------------------------------------------------
            */
            $resultado = $reciboPdfService->generarOriginal(
                operacionPagoId: (int) $this->operacionDetalleReciboId,
                studentId: $studentId,
                sedeId: (int) $this->sede_id,
                periodoLectivoId: (int) $this->periodo_lectivo_id,
                generadoPor: (int) $usuarioId,
            );

            /*
            |--------------------------------------------------------------------------
            | Recargar el detalle
            |--------------------------------------------------------------------------
            | Esto actualiza:
            | - historial de impresión;
            | - usuario;
            | - fecha y hora;
            | - botón Imprimir → Reimprimir.
            */
            $this->detalleRecibo = $detalleReciboService->consultar(
                operacionPagoId: (int) $this->operacionDetalleReciboId,
                studentId: $studentId,
                sedeId: (int) $this->sede_id,
                periodoLectivoId: (int) $this->periodo_lectivo_id,
            );

            /*
            |--------------------------------------------------------------------------
            | Abrir PDF en una pestaña nueva
            |--------------------------------------------------------------------------
            */
            $this->dispatch(
                'abrir-pdf-recibo',
                url: $resultado['url'],
            );

            Notification::make()
                ->title('Recibo generado correctamente.')
                ->body(
                    'Impresión original del recibo N.º '
                    . $resultado['identificador']
                )
                ->success()
                ->send();
        } catch (ValidationException $exception) {
            $mensaje = collect($exception->errors())
                ->flatten()
                ->first();

            Notification::make()
                ->title('No fue posible imprimir el recibo.')
                ->body(
                    $mensaje
                        ?: 'Revise la información del recibo.'
                )
                ->warning()
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Ocurrió un error al generar el recibo.')
                ->body(
                    'No se registró la impresión. '
                    . 'Revise el registro del sistema.'
                )
                ->danger()
                ->send();
        }
    }

    public function abrirModalReimpresion(): void
    {
        $this->motivoReimpresion = '';
        $this->mostrarModalReimpresion = true;
    }

    public function cerrarModalReimpresion(): void
    {
        $this->mostrarModalReimpresion = false;
        $this->motivoReimpresion = '';
    }

    public function reimprimirRecibo(
        ReciboPdfService $reciboPdfService,
        DetalleReciboService $detalleReciboService,
    ): void {
        if (
            ! $this->operacionDetalleReciboId
            || (
                ! $this->student_id
                && ! ($this->detalleRecibo['es_otros_ingresos'] ?? false)
            )
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            Notification::make()
                ->title('No se encontró el recibo.')
                ->warning()
                ->send();

            return;
        }

        $usuarioId = auth()->id();

        if (! $usuarioId) {
            Notification::make()
                ->title('No se encontró el usuario de la sesión.')
                ->danger()
                ->send();

            return;
        }

        try {
            $studentId = $this->obtenerStudentIdReciboImpresion();

            /*
            |--------------------------------------------------------------------------
            | Generar PDF de reimpresión y registrar R#
            |--------------------------------------------------------------------------
            */
            $resultado = $reciboPdfService->generarReimpresion(
                operacionPagoId: (int) $this->operacionDetalleReciboId,
                studentId: $studentId,
                sedeId: (int) $this->sede_id,
                periodoLectivoId: (int) $this->periodo_lectivo_id,
                generadoPor: (int) $usuarioId,
                motivo: $this->motivoReimpresion,
            );

            /*
            |--------------------------------------------------------------------------
            | Recargar detalle e historial
            |--------------------------------------------------------------------------
            */
            $this->detalleRecibo = $detalleReciboService->consultar(
                operacionPagoId: (int) $this->operacionDetalleReciboId,
                studentId: $studentId,
                sedeId: (int) $this->sede_id,
                periodoLectivoId: (int) $this->periodo_lectivo_id,
            );

            /*
            |--------------------------------------------------------------------------
            | Cerrar modal
            |--------------------------------------------------------------------------
            */
            $this->cerrarModalReimpresion();

            /*
            |--------------------------------------------------------------------------
            | Abrir PDF generado
            |--------------------------------------------------------------------------
            */
            $this->dispatch(
                'abrir-pdf-recibo',
                url: $resultado['url'],
            );

            Notification::make()
                ->title('Reimpresión generada correctamente.')
                ->body(
                    'Documento '
                    . $resultado['identificador']
                )
                ->success()
                ->send();
        } catch (ValidationException $exception) {
            $mensaje = collect($exception->errors())
                ->flatten()
                ->first();

            Notification::make()
                ->title('No fue posible reimprimir el recibo.')
                ->body(
                    $mensaje
                        ?: 'Revise la información del recibo.'
                )
                ->warning()
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Ocurrió un error al generar la reimpresión.')
                ->body(
                    'No se registró la reimpresión. '
                    . 'Revise el registro del sistema.'
                )
                ->danger()
                ->send();
        }
    }


    public function actualizarDetalleReciboDespuesDeImpresion(
        DetalleReciboService $detalleReciboService,
    ): void {
        if (
            ! $this->mostrarDetalleRecibo
            || ! $this->operacionDetalleReciboId
            || (
                ! $this->student_id
                && ! ($this->detalleRecibo['es_otros_ingresos'] ?? false)
            )
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            return;
        }

        try {
            $studentId = $this->obtenerStudentIdReciboImpresion();

            $this->detalleRecibo = $detalleReciboService->consultar(
                operacionPagoId: (int) $this->operacionDetalleReciboId,
                studentId: $studentId,
                sedeId: (int) $this->sede_id,
                periodoLectivoId: (int) $this->periodo_lectivo_id,
            );

            /*
            * Si la reimpresión fue generada desde el modal,
            * lo cerramos al regresar desde el PDF.
            */
            $this->mostrarModalReimpresion = false;
            $this->motivoReimpresion = '';
        } catch (\Throwable $exception) {
            report($exception);
        }
    }




    public function abrirModalAnulacion(
        int $operacionPagoId
    ): void {
        abort_unless(static::canAccess(), 403);

        if ($operacionPagoId <= 0) {
            return;
        }

        $this->operacionAnularId = $operacionPagoId;
        $this->motivoAnulacion = '';
        $this->mostrarModalAnulacion = true;
    }



    public function cerrarModalAnulacion(): void
    {
        $this->mostrarModalAnulacion = false;
        $this->operacionAnularId = null;
        $this->motivoAnulacion = '';

        $this->resetValidation([
            'motivoAnulacion',
        ]);
    }



    public function anularOperacionPago(
        AnularOperacionPagoService $anularOperacionPagoService,
        DetalleReciboService $detalleReciboService,
    ): void {
        abort_unless(static::canAccess(), 403);

        if (
            ! $this->operacionAnularId
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            Notification::make()
                ->title('No se encontró la operación.')
                ->warning()
                ->send();

            return;
        }

        $usuarioId = auth()->id();

        if (! $usuarioId) {
            Notification::make()
                ->title('No se encontró el usuario de la sesión.')
                ->danger()
                ->send();

            return;
        }

        try {
            /*
            |--------------------------------------------------------------------------
            | Validar contexto e identificar la operación
            |--------------------------------------------------------------------------
            */

            $contexto = $this->obtenerContextoImportacionBancaria();

            $operacion = \App\Models\OperacionPago::query()
                ->whereKey($this->operacionAnularId)
                ->where('sede_id', $contexto['sede_id'])
                ->where(
                    'periodo_lectivo_id',
                    $contexto['periodo_lectivo_id']
                )
                ->firstOrFail();

            $esOtrosIngresos =
                $operacion->student_id === null
                && $operacion->recibos()->where(
                    'tipo_registro',
                    \App\Models\ReciboPago::TIPO_OTROS_INGRESOS
                )->exists();

            if (
                ! $esOtrosIngresos
                && (
                    ! $this->student_id
                    || (int) $operacion->student_id
                        !== (int) $this->student_id
                )
            ) {
                throw ValidationException::withMessages([
                    'operacion' =>
                        'El recibo no corresponde al estudiante seleccionado.',
                ]);
            }

            $studentId = $esOtrosIngresos
                ? null
                : (int) $this->student_id;

            /*
            |--------------------------------------------------------------------------
            | Ejecutar la anulación
            |--------------------------------------------------------------------------
            */

            $resultado = $anularOperacionPagoService->anular(
                operacionPagoId: (int) $this->operacionAnularId,
                studentId: $studentId,
                sedeId: $contexto['sede_id'],
                periodoLectivoId: $contexto['periodo_lectivo_id'],
                anuladoPor: (int) $usuarioId,
                motivo: $this->motivoAnulacion,
            );

        } catch (ValidationException $exception) {
            $mensaje = collect($exception->errors())
                ->flatten()
                ->first();

            Notification::make()
                ->title('No fue posible anular el pago.')
                ->body(
                    $mensaje
                        ?: 'Revise la información de la operación.'
                )
                ->warning()
                ->persistent()
                ->send();

            return;

        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Ocurrió un error al anular el pago.')
                ->body(
                    'Revise el registro del sistema.'
                )
                ->danger()
                ->send();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Actualizar la pantalla después de la anulación
        |--------------------------------------------------------------------------
        */

        $operacionAnuladaId = (int) $resultado['operacion_id'];

        $detalleEstabaAbierto =
            $this->mostrarDetalleRecibo
            && (int) $this->operacionDetalleReciboId
                === $operacionAnuladaId;

        $this->cerrarModalAnulacion();

        try {
            /*
            |--------------------------------------------------------------------------
            | Recargar cartera únicamente para pagos de estudiantes
            |--------------------------------------------------------------------------
            */

            if (! $esOtrosIngresos) {
                $this->seleccionarEstudiante($studentId);
            } elseif ($this->mostrarModalBuscarOtrosIngresos) {
                $this->updatedBuscarOtrosIngresos();
            }

            /*
            |--------------------------------------------------------------------------
            | Restaurar y actualizar el detalle anulado
            |--------------------------------------------------------------------------
            */

            if ($detalleEstabaAbierto) {
                $this->operacionDetalleReciboId =
                    $operacionAnuladaId;

                $this->detalleRecibo =
                    $detalleReciboService->consultar(
                        operacionPagoId: $operacionAnuladaId,
                        studentId: $studentId,
                        sedeId: $contexto['sede_id'],
                        periodoLectivoId: $contexto['periodo_lectivo_id'],
                    );

                $this->mostrarDetalleRecibo = true;
            }

        } catch (Throwable $exception) {
            report($exception);

            $this->cerrarDetalleRecibo();

            Notification::make()
                ->title('El pago fue anulado correctamente.')
                ->body(
                    'Actualice la pantalla para consultar '
                    . 'la información del recibo.'
                )
                ->warning()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title('Pago anulado correctamente.')
            ->body(
                'Recibo N.º '
                . $resultado['numero_recibo']
                . (
                    $esOtrosIngresos
                        ? '. La anulación quedó registrada.'
                        : '. La cartera del estudiante fue actualizada.'
                )
            )
            ->success()
            ->send();
    }



    public function cargarAcuerdosPago(
        AcuerdosPagoService $acuerdosPagoService
    ): void {
        if (
            ! $this->student_id
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            $this->acuerdosPagoOriginales = [];
            $this->acuerdosPago = [];

            return;
        }

        $this->acuerdosPagoOriginales =
            $acuerdosPagoService
                ->listar(
                    studentId:
                        (int) $this->student_id,

                    sedeId:
                        (int) $this->sede_id,

                    periodoLectivoId:
                        (int) $this->periodo_lectivo_id,
                )
                ->values()
                ->toArray();

        $this->aplicarFiltrosAcuerdos();
    }


    public function abrirModalAcuerdoPago(): void
    {
        if (! $this->student_id) {
            Notification::make()
                ->title('Seleccione un estudiante.')
                ->warning()
                ->send();

            return;
        }

        $this->limpiarFormularioAcuerdo();

        $this->modoModalAcuerdoPago = 'crear';
        $this->acuerdoPagoSeleccionadoId = null;
        $this->acuerdoEvidenciasGuardadas = [];

        $this->acuerdoPersona = trim(
            (string) (
                $this->estudianteSeleccionado['acudiente']
                ?? ''
            )
        );

        $this->acuerdoParentesco = trim(
            (string) (
                $this->estudianteSeleccionado['parentesco']
                ?? ''
            )
        );

        $this->mostrarModalAcuerdoPago = true;
        $this->acuerdoEstado = 'vigente';
        $this->acuerdoEstadoModificadoPor = null;
        $this->acuerdoEstadoModificadoEn = null;
    }

    public function cerrarModalAcuerdoPago(): void
    {
        $this->mostrarModalAcuerdoPago = false;

        $this->limpiarFormularioAcuerdo();
    }

    private function limpiarFormularioAcuerdo(): void
    {
        $this->acuerdoPersona = '';
        $this->acuerdoParentesco = '';
        $this->acuerdoFechaCompromiso = null;

        $this->acuerdoTexto = '';
        $this->acuerdoEvidencias = [];
        $this->acuerdoEvidenciasNuevas = [];

        $this->modoModalAcuerdoPago = 'crear';
        $this->acuerdoPagoSeleccionadoId = null;
        $this->acuerdoEvidenciasGuardadas = [];
        $this->mensajeEvidencias = null;
        $this->acuerdoEstado = 'vigente';

        $this->resetValidation([
            'acuerdoPersona',
            'acuerdoParentesco',
            'acuerdoFechaCompromiso',
            'acuerdoValorComprometido',
            'acuerdoTexto',
            'acuerdoEvidencias',
            'acuerdoEvidencias.*',
        ]);
    }

    public function guardarAcuerdoPago(
        CrearAcuerdoPagoService $crearAcuerdoPagoService,
        AcuerdosPagoService $acuerdosPagoService,
    ): void {
        if (
            ! $this->student_id
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            Notification::make()
                ->title('No se encontró el contexto del estudiante.')
                ->warning()
                ->send();

            return;
        }

        $datos = $this->validate([
            'acuerdoPersona' => [
                'required',
                'string',
                'max:255',
            ],

            'acuerdoParentesco' => [
                'nullable',
                'string',
                'max:100',
            ],

            'acuerdoFechaCompromiso' => [
                'required',
                'date',
            ],



            'acuerdoTexto' => [
                'required',
                'string',
                'max:2000',
            ],

            'acuerdoEvidencias' => [
                'array',
                'max:3',
            ],

            'acuerdoEvidencias.*' => [
                'file',
                'max:10240',
                'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx',
            ],
        ], [
            'acuerdoPersona.required' =>
                'Indique la persona que realiza el acuerdo.',

            'acuerdoFechaCompromiso.required' =>
                'Seleccione la fecha de compromiso.',

            'acuerdoTexto.required' =>
                'Escriba el contenido del acuerdo.',

            'acuerdoEvidencias.max' =>
                'Puede adjuntar máximo 3 evidencias.',

            'acuerdoEvidencias.*.max' =>
                'Cada archivo puede pesar máximo 10 MB.',

            'acuerdoEvidencias.*.mimes' =>
                'Formato de evidencia no permitido.',
        ]);

        $usuarioId = auth()->id();

        if (! $usuarioId) {
            Notification::make()
                ->title('No se encontró el usuario de la sesión.')
                ->danger()
                ->send();

            return;
        }

        try {
            $crearAcuerdoPagoService->crear(
                studentId: (int) $this->student_id,
                sedeId: (int) $this->sede_id,
                periodoLectivoId:
                    (int) $this->periodo_lectivo_id,

                personaAcuerdo:
                    $datos['acuerdoPersona'],

                parentesco:
                    $datos['acuerdoParentesco'] ?: null,

                fechaCompromiso:
                    $datos['acuerdoFechaCompromiso'],

                valorComprometido: null,

                textoAcuerdo:
                    $datos['acuerdoTexto'],

                registradoPor:
                    (int) $usuarioId,

                evidencias:
                    $datos['acuerdoEvidencias'] ?? [],
            );

            $this->cerrarModalAcuerdoPago();

            $this->cargarAcuerdosPago(
                $acuerdosPagoService
            );

            Notification::make()
                ->title('Acuerdo registrado correctamente.')
                ->success()
                ->send();
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('No fue posible registrar el acuerdo.')
                ->body(
                    'No se guardó ninguna información. '
                    . 'Revise el registro del sistema.'
                )
                ->danger()
                ->send();
        }
    }


    public function agregarEvidenciasAcuerdo(
        array $archivos
    ): void {
        $actuales = collect($this->acuerdoEvidencias);

        $nuevos = collect($archivos)
            ->filter()
            ->reject(function ($archivo) use ($actuales) {
                return $actuales->contains(function ($actual) use ($archivo) {
                    return $actual->getClientOriginalName()
                        === $archivo->getClientOriginalName()
                        && $actual->getSize()
                        === $archivo->getSize();
                });
            });

        $this->acuerdoEvidencias = $actuales
            ->concat($nuevos)
            ->take(3)
            ->values()
            ->all();
    }

    public function updatedAcuerdoEvidenciasNuevas(): void
    {
        $this->mensajeEvidencias = null;

        $actuales = collect($this->acuerdoEvidencias);

        $nuevos = collect($this->acuerdoEvidenciasNuevas)
            ->filter()
            ->reject(function ($archivo) use ($actuales) {
                return $actuales->contains(function ($actual) use ($archivo) {
                    return $actual->getClientOriginalName()
                            === $archivo->getClientOriginalName()
                        && $actual->getSize()
                            === $archivo->getSize();
                });
            });

        $cantidadDisponible = max(
            0,
            3 - $actuales->count()
        );

        $this->mensajeEvidencias = null;

        if ($nuevos->count() > $cantidadDisponible) {

            $this->mensajeEvidencias =
                'Máximo 3 evidencias por acuerdo.';

            $nuevos = $nuevos->take(
                $cantidadDisponible
            );

        }

        $this->acuerdoEvidencias = $actuales
            ->concat($nuevos)
            ->take(3)
            ->values()
            ->all();

        $this->acuerdoEvidenciasNuevas = [];
    }

    public function eliminarEvidenciaTemporal(int $indice): void
    {
        unset($this->acuerdoEvidencias[$indice]);

        $this->acuerdoEvidencias = array_values(
            $this->acuerdoEvidencias
        );

        // Si vuelve a haber espacio disponible, desaparece el aviso.
        if (count($this->acuerdoEvidencias) < 3) {
            $this->mensajeEvidencias = null;
        }
    }

    public function verAcuerdoPago(int $acuerdoId): void
    {
        $acuerdo = collect($this->acuerdosPago)
            ->firstWhere('id', $acuerdoId);

        if (! $acuerdo) {
            Notification::make()
                ->title('No se encontró el acuerdo.')
                ->warning()
                ->send();

            return;
        }

        $this->limpiarFormularioAcuerdo();

        $this->modoModalAcuerdoPago = 'ver';
        $this->acuerdoPagoSeleccionadoId = $acuerdoId;

        $this->acuerdoPersona =
            (string) ($acuerdo['persona_acuerdo'] ?? '');

        $this->acuerdoParentesco =
            (string) ($acuerdo['parentesco'] ?? '');

        $this->acuerdoFechaCompromiso =
            $acuerdo['fecha_iso'] ?? null;

        $this->acuerdoTexto =
            (string) ($acuerdo['texto_acuerdo'] ?? '');

        $this->acuerdoEvidenciasGuardadas =
            $acuerdo['evidencias'] ?? [];



        $this->acuerdoEstado =
            (string) ($acuerdo['estado'] ?? 'vigente');

        $this->acuerdoEstadoModificadoPor =
            $acuerdo['estado_modificado_por'] ?? null;

        $this->acuerdoEstadoModificadoEn =
            $acuerdo['estado_modificado_en'] ?? null;


        $this->mostrarModalAcuerdoPago = true;
    }



    public function guardarEstadoAcuerdoPago(
        ActualizarEstadoAcuerdoPagoService $servicio,
        AcuerdosPagoService $acuerdosPagoService,
    ): void {
        if (
            ! $this->acuerdoPagoSeleccionadoId
            || ! $this->student_id
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            Notification::make()
                ->title('No se encontró el acuerdo.')
                ->warning()
                ->send();

            return;
        }

        $estadoValido = in_array(
            $this->acuerdoEstado,
            [
                'vigente',
                'cumplido',
                'incumplido',
                'vencido',
                'anulado',
            ],
            true
        );

        if (! $estadoValido) {
            Notification::make()
                ->title('Seleccione un estado válido.')
                ->warning()
                ->send();

            return;
        }

        $usuarioId = auth()->id();

        if (! $usuarioId) {
            Notification::make()
                ->title('No se encontró el usuario de la sesión.')
                ->danger()
                ->send();

            return;
        }

        try {
            $servicio->actualizar(
                acuerdoId:
                    (int) $this->acuerdoPagoSeleccionadoId,

                studentId:
                    (int) $this->student_id,

                sedeId:
                    (int) $this->sede_id,

                periodoLectivoId:
                    (int) $this->periodo_lectivo_id,

                estado:
                    $this->acuerdoEstado,

                modificadoPor:
                    (int) $usuarioId,
            );

            $acuerdoId =
                (int) $this->acuerdoPagoSeleccionadoId;

            $this->cargarAcuerdosPago(
                $acuerdosPagoService
            );

            /*
            |--------------------------------------------------------------------------
            | Volver a cargar el acuerdo actualizado en el mismo modal
            |--------------------------------------------------------------------------
            */
            $this->verAcuerdoPago($acuerdoId);

            Notification::make()
                ->title('Estado actualizado correctamente.')
                ->success()
                ->send();
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $mensaje = collect($exception->errors())
                ->flatten()
                ->first();

            Notification::make()
                ->title('No fue posible actualizar el estado.')
                ->body(
                    $mensaje
                        ?: 'Revise la información del acuerdo.'
                )
                ->warning()
                ->send();
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Ocurrió un error al actualizar el estado.')
                ->danger()
                ->send();
        }
    }




    public function abrirModalEditarAcuerdoPago(
        int $acuerdoId
    ): void {
        $acuerdo = collect($this->acuerdosPago)
            ->firstWhere('id', $acuerdoId);

        if (! $acuerdo) {
            Notification::make()
                ->title('No se encontró el acuerdo.')
                ->warning()
                ->send();

            return;
        }

        if (($acuerdo['estado'] ?? '') !== 'vigente') {
            Notification::make()
                ->title('El acuerdo ya no se puede editar.')
                ->body(
                    'Solo los acuerdos vigentes permiten modificaciones.'
                )
                ->warning()
                ->send();

            return;
        }

        $this->limpiarFormularioAcuerdo();

        $this->modoModalAcuerdoPago = 'editar';
        $this->acuerdoPagoSeleccionadoId = $acuerdoId;

        $this->acuerdoPersona =
            (string) ($acuerdo['persona_acuerdo'] ?? '');

        $this->acuerdoParentesco =
            (string) ($acuerdo['parentesco'] ?? '');

        $this->acuerdoFechaCompromiso =
            $acuerdo['fecha_iso'] ?? null;

        $this->acuerdoTexto =
            (string) ($acuerdo['texto_acuerdo'] ?? '');

        $this->acuerdoEstado =
            (string) ($acuerdo['estado'] ?? 'vigente');

        $this->acuerdoEstadoModificadoPor =
            $acuerdo['estado_modificado_por'] ?? null;

        $this->acuerdoEstadoModificadoEn =
            $acuerdo['estado_modificado_en'] ?? null;

        $this->acuerdoEvidenciasGuardadas =
            $acuerdo['evidencias'] ?? [];

        $this->mostrarModalAcuerdoPago = true;
    }



    public function actualizarAcuerdoPago(
        ActualizarAcuerdoPagoService $servicio,
        AcuerdosPagoService $acuerdosPagoService,
    ): void {
        if (
            ! $this->acuerdoPagoSeleccionadoId
            || ! $this->student_id
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            return;
        }

        $datos = $this->validate([
            'acuerdoPersona' => [
                'required',
                'string',
                'max:255',
            ],

            'acuerdoParentesco' => [
                'nullable',
                'string',
                'max:100',
            ],

            'acuerdoFechaCompromiso' => [
                'required',
                'date',
            ],

            'acuerdoTexto' => [
                'required',
                'string',
                'max:2000',
            ],
        ]);

        try {
            $servicio->actualizar(
                acuerdoId:
                    (int) $this->acuerdoPagoSeleccionadoId,

                studentId:
                    (int) $this->student_id,

                sedeId:
                    (int) $this->sede_id,

                periodoLectivoId:
                    (int) $this->periodo_lectivo_id,

                personaAcuerdo:
                    $datos['acuerdoPersona'],

                parentesco:
                    $datos['acuerdoParentesco'] ?: null,

                fechaCompromiso:
                    $datos['acuerdoFechaCompromiso'],

                textoAcuerdo:
                    $datos['acuerdoTexto'],
            );

            $this->cargarAcuerdosPago(
                $acuerdosPagoService
            );

            $this->cerrarModalAcuerdoPago();

            Notification::make()
                ->title('Acuerdo actualizado correctamente.')
                ->success()
                ->send();
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('No fue posible actualizar el acuerdo.')
                ->danger()
                ->send();
        }
    }

    public function aplicarFiltrosAcuerdos(): void
    {
        $texto = mb_strtolower(
            trim($this->filtroAcuerdoTexto)
        );

        $this->acuerdosPago = collect(
            $this->acuerdosPagoOriginales
        )
            ->filter(function (array $acuerdo) use ($texto) {
                if ($texto === '') {
                    return true;
                }

                $contenido = mb_strtolower(
                    implode(' ', [
                        $acuerdo['persona_acuerdo'] ?? '',
                        $acuerdo['texto_acuerdo'] ?? '',
                        $acuerdo['parentesco'] ?? '',
                    ])
                );

                return str_contains(
                    $contenido,
                    $texto
                );
            })
            ->when(
                $this->filtroAcuerdoEstado !== '',
                fn ($coleccion) =>
                    $coleccion->where(
                        'estado',
                        $this->filtroAcuerdoEstado
                    )
            )
            ->filter(function (array $acuerdo) {
                $fecha = $acuerdo['fecha_iso'] ?? null;

                if (! $fecha) {
                    return true;
                }

                if (
                    $this->filtroAcuerdoDesde
                    && $fecha < $this->filtroAcuerdoDesde
                ) {
                    return false;
                }

                if (
                    $this->filtroAcuerdoHasta
                    && $fecha > $this->filtroAcuerdoHasta
                ) {
                    return false;
                }

                return true;
            })
            ->sortByDesc(
                fn (array $acuerdo) =>
                    sprintf(
                        '%s-%010d',
                        $acuerdo['fecha_iso'] ?? '0000-00-00',
                        $acuerdo['id'] ?? 0
                    )
            )
            ->values()
            ->all();
    }
    public function updatedFiltroAcuerdoTexto(): void
    {
        $this->aplicarFiltrosAcuerdos();
    }

    public function updatedFiltroAcuerdoEstado(): void
    {
        $this->aplicarFiltrosAcuerdos();
    }

    public function updatedFiltroAcuerdoDesde(): void
    {
        $this->aplicarFiltrosAcuerdos();
    }

    public function updatedFiltroAcuerdoHasta(): void
    {
        $this->aplicarFiltrosAcuerdos();
    }


    public function abrirModalBuscarRecibo(): void
    {
        $this->numeroReciboBusqueda = '';

        $this->resetValidation(
            'numeroReciboBusqueda'
        );

        $this->mostrarModalBuscarRecibo = true;
    }

    public function cerrarModalBuscarRecibo(): void
    {
        $this->mostrarModalBuscarRecibo = false;
        $this->numeroReciboBusqueda = '';

        $this->resetValidation(
            'numeroReciboBusqueda'
        );
    }

    public function buscarReciboParaImprimir(
        BuscarReciboGlobalService $buscarReciboService,
        DetalleReciboService $detalleReciboService,
    ): void {
        if ($this->modoOtrosIngresos) {
            Notification::make()->title('Salga del modo Otros ingresos para buscar recibos.')->warning()->send();
            return;
        }

        $datos = $this->validate(
            [
                'numeroReciboBusqueda' => [
                    'required',
                    'string',
                    'max:30',
                ],
            ],
            [
                'numeroReciboBusqueda.required' =>
                    'Ingrese el número del recibo.',
            ]
        );

        if (
            ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            Notification::make()
                ->title('No se encontró el contexto de trabajo.')
                ->body(
                    'No fue posible identificar la sede y el periodo lectivo activos.'
                )
                ->danger()
                ->send();

            return;
        }

        $resultado = $buscarReciboService->buscar(
            numeroRecibo:
                (string) $datos['numeroReciboBusqueda'],

            sedeId:
                (int) $this->sede_id,

            periodoLectivoId:
                (int) $this->periodo_lectivo_id,
        );

        if (! $resultado) {
            Notification::make()
                ->title('Recibo no encontrado.')
                ->body(
                    'No existe un recibo con ese número en la sede y el periodo lectivo activos.'
                )
                ->warning()
                ->send();

            return;
        }

        if ($resultado['es_otros_ingresos'] ?? false) {
            try {
                $this->detalleRecibo = $detalleReciboService->consultar(
                    operacionPagoId: (int) $resultado['operacion_pago_id'],
                    studentId: null,
                    sedeId: (int) $this->sede_id,
                    periodoLectivoId: (int) $this->periodo_lectivo_id,
                );

                $this->operacionDetalleReciboId =
                    (int) $resultado['operacion_pago_id'];

                $this->cerrarModalBuscarRecibo();

                $this->mostrarDetalleRecibo = true;
            } catch (Throwable $exception) {
                report($exception);

                Notification::make()
                    ->title('No fue posible abrir el recibo.')
                    ->body('La información del recibo no está disponible.')
                    ->danger()
                    ->send();
            }

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Cargar automáticamente el estudiante asociado al recibo
        |--------------------------------------------------------------------------
        */
        $this->seleccionarEstudiante(
            (int) $resultado['student_id']
        );

        /*
        |--------------------------------------------------------------------------
        | Cerrar el buscador y abrir el resumen existente
        |--------------------------------------------------------------------------
        */
        $this->cerrarModalBuscarRecibo();

        $this->abrirDetalleRecibo(
            operacionPagoId:
                (int) $resultado['operacion_pago_id'],

            detalleReciboService:
                $detalleReciboService,
        );
    }

    public function generarExtracto(
        ExtractoPdfService $extractoPdfService,
    ): void {
        if (
            ! $this->student_id
            || ! $this->sede_id
            || ! $this->periodo_lectivo_id
        ) {
            Notification::make()
                ->title('Seleccione un estudiante.')
                ->body(
                    'Debe seleccionar un estudiante para generar el extracto de cartera.'
                )
                ->warning()
                ->send();

            return;
        }

        $usuarioId = auth()->id();

        if (! $usuarioId) {
            Notification::make()
                ->title('No se encontró el usuario de la sesión.')
                ->danger()
                ->send();

            return;
        }

        try {
            $resultado = $extractoPdfService->generar(
                studentId: (int) $this->student_id,
                sedeId: (int) $this->sede_id,
                periodoLectivoId: (int) $this->periodo_lectivo_id,
                generadoPor: (int) $usuarioId,
            );

            $url = (string) (
                $resultado['url']
                ?? ''
            );

            if ($url === '') {
                throw new \RuntimeException(
                    'El servicio no devolvió la URL del extracto.'
                );
            }

            $this->urlExtractoGenerado = $url;

            $this->js("
                window.open('{$url}', '_blank');
            ");

            Notification::make()
                ->title('Extracto generado correctamente.')
                ->success()
                ->send();
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('No fue posible generar el extracto.')
                ->body(
                    'Revise la información financiera del estudiante e intente nuevamente.'
                )
                ->danger()
                ->send();
        }
    }

}