<?php

namespace App\Filament\Pages;

use App\Models\RangoDesempenoNota;
use App\Models\Eps;
use App\Models\Jornada;
use App\Models\TipoLimiteExtemporaneo;
use App\Models\FormaPago;
use App\Models\PeriodoLectivo;
use App\Models\AdministrativoInstitucional;
use App\Models\Sede;

use App\Services\Estudiantes\PromocionEstudiantesService;
use App\Services\PreMatriculas\ConfiguracionMatriculaService;

use App\Traits\HasPagePermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;


use Filament\Notifications\Notification;
use Filament\Pages\Page;

class OtrosParametros extends Page
{
    use HasPagePermissions;

    protected static ?string $viewPermission =
        'ver_otros_parametros';



    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationLabel = 'Otros Parámetros';

    protected static ?string $navigationGroup = 'Configuración';

    protected static ?int $navigationSort = 50;

    protected static string $view = 'filament.pages.otros-parametros';

    public string $buscarParametro = '';

    public array $rangos = [];

    public array $eps = [];
    public array $jornadas = [];
    public array $administrativos = [];
    public array $tiposLimite = [];
    public array $formasPago = [];
    public string $proximoConsecutivoBancario = '';

    /*
    |--------------------------------------------------------------------------
    | Promoción de estudiantes
    |--------------------------------------------------------------------------
    */

    public string $promocionPeriodoOrigen = '';
    public string $promocionPeriodoDestino = '';

    public string $promocionJornada = '__todas__';

    public string $promocionGradoOrigen = '__todos__';
    public string $promocionGradoDestino = '__todos__';

    public array $promocionPeriodos = [];
    public array $promocionJornadas = [];
    public array $promocionGradosOrigen = [];
    public array $promocionGradosDestino = [];

    public array $promocionEquivalencias = [];
    public array $promocionResumen = [];
    public array $promocionResultado = [];

    /*
    |--------------------------------------------------------------------------
    | Configuración del periodo de matrículas
    |--------------------------------------------------------------------------
    */

    public array $sedesMatricula = [];

    public array $periodosMatriculaDisponibles = [];

    public ?int $sedeMatricula = null;

    public ?int $periodoMatriculaDestino = null;

    public ?string $periodoMatriculaOrigenNombre = null;

    public ?string $periodoMatriculaDestinoNombre = null;

    public bool $periodoMatriculaConfigurado = false;


    public function mount(): void
    {
        $this->cargarRangos();
        $this->cargarEps();
        $this->cargarJornadas();
        $this->cargarAdministrativos();
        $this->cargarConfiguracionMatricula();
        $this->cargarTiposLimite();
        $this->cargarFormasPago();

        if (auth()->user()?->hasAnyRole(['superadmin', 'admin', 'sistemas'])) {
            $this->cargarConsecutivoBancario();
        }

        $this->cargarPromocionEstudiantes();
    }

    public function cargarRangos(): void
    {
        if (RangoDesempenoNota::count() === 0) {
            RangoDesempenoNota::insert([
                ['nombre' => 'Bajo', 'desde' => 0, 'hasta' => 59, 'orden' => 1, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['nombre' => 'Básico', 'desde' => 60, 'hasta' => 79, 'orden' => 2, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['nombre' => 'Alto', 'desde' => 80, 'hasta' => 94, 'orden' => 3, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['nombre' => 'Superior', 'desde' => 95, 'hasta' => 100, 'orden' => 4, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        $this->rangos = RangoDesempenoNota::query()
            ->orderBy('orden')
            ->get()
            ->map(fn ($rango) => [
                'id' => $rango->id,
                'nombre' => $rango->nombre,
                'desde' => $rango->desde,
                'hasta' => $rango->hasta,
                'activo' => (bool) $rango->activo,
            ])
            ->toArray();

        $this->rangos = RangoDesempenoNota::query()
            ->orderBy('orden')
            ->get()
            ->map(fn ($rango) => [
                'id' => $rango->id,
                'nombre' => $rango->nombre,
                'convencion' => $rango->convencion,
                'descripcion_convencion' => $rango->descripcion_convencion,
                'desde' => $rango->desde,
                'hasta' => $rango->hasta,
                'activo' => (bool) $rango->activo,
            ])
            ->toArray();
    }

    public function guardarRangos(): void
{
    foreach ($this->rangos as $rango) {

            if (empty(trim($rango['nombre']))) {
                Notification::make()
                    ->title('Todos los rangos deben tener nombre')
                    ->danger()
                    ->send();

                return;
            }

            if (mb_strlen(trim($rango['descripcion_convencion'] ?? '')) > 70) {
                Notification::make()
                    ->title('La descripción de la convención no puede superar los 70 caracteres.')
                    ->danger()
                    ->send();

                return;
            }
            
            RangoDesempenoNota::where('id', $rango['id'])->update([
                'nombre' => trim($rango['nombre']),
                'convencion' => trim($rango['convencion']),
                'descripcion_convencion' => trim($rango['descripcion_convencion']),
                'desde' => $rango['desde'],
                'hasta' => $rango['hasta'],
                'activo' => $rango['activo'] ?? true,
            ]);
        }

        $this->cargarRangos();

        Notification::make()
            ->title('Rangos guardados correctamente')
            ->success()
            ->send();
    }

    public function cargarEps(): void
    {
        $this->eps = Eps::query()
            ->orderBy('nombre')
            ->get()
            ->map(fn ($eps) => [
                'id' => $eps->id,
                'nombre' => $eps->nombre,
                'activo' => (bool) $eps->activo,
            ])
            ->toArray();
    }

    public function agregarEps(): void
    {
        $this->eps[] = [
            'id' => null,
            'nombre' => '',
            'activo' => true,
        ];
    }

    public function guardarEps(): void
    {
        foreach ($this->eps as $item) {
            $nombre = trim($item['nombre'] ?? '');

            if ($nombre === '') {
                continue;
            }

            Eps::updateOrCreate(
                ['id' => $item['id'] ?? null],
                [
                    'nombre' => $nombre,
                    'activo' => (bool) ($item['activo'] ?? true),
                ]
            );
        }

        $this->cargarEps();

        Notification::make()
            ->title('EPS guardadas correctamente')
            ->success()
            ->send();
    }

    public function cargarAdministrativos(): void
    {
        $nombres = AdministrativoInstitucional::query()
            ->pluck('nombre', 'cargo');

        $this->administrativos = [];

        foreach (AdministrativoInstitucional::cargos() as $cargo => $label) {
            $this->administrativos[$cargo] =
                (string) ($nombres[$cargo] ?? '');
        }
    }

    public function guardarAdministrativos(): void
    {
        abort_unless(static::canAccess(), 403);

        $reglas = [];

        foreach (AdministrativoInstitucional::cargos() as $cargo => $label) {
            $reglas["administrativos.{$cargo}"] = [
                'nullable',
                'string',
                'max:200',
            ];
        }

        $this->validate($reglas);

        DB::transaction(function () {

            foreach (AdministrativoInstitucional::cargos() as $cargo => $label) {

                $nombre = trim(
                    $this->administrativos[$cargo] ?? ''
                );

                AdministrativoInstitucional::updateOrCreate(
                    ['cargo' => $cargo],
                    ['nombre' => $nombre !== '' ? $nombre : null]
                );
            }
        });

        $this->cargarAdministrativos();

        Notification::make()
            ->title('Administrativos guardados correctamente')
            ->success()
            ->send();
    }

    /*
    |--------------------------------------------------------------------------
    | Configuración del periodo de matrículas
    |--------------------------------------------------------------------------
    */

    protected function cargarConfiguracionMatricula(): void
    {
        $usuario = auth()->user();

        abort_unless(static::canAccess(), 403);

        $consulta = $usuario->isAdmin()
            ? Sede::query()
            : $usuario->sedes();

        $this->sedesMatricula = $consulta
            ->where('sedes.activa', true)
            ->orderBy('sedes.nombre')
            ->pluck('sedes.nombre', 'sedes.id')
            ->toArray();

        $sedeActual = (int) session('sede_id');

        $this->sedeMatricula = array_key_exists(
            $sedeActual,
            $this->sedesMatricula
        )
            ? $sedeActual
            : array_key_first($this->sedesMatricula);

        $this->cargarPeriodosMatricula();
    }

    protected function validarAccesoSedeMatricula(): void
    {
        abort_unless(static::canAccess(), 403);

        abort_unless(
            $this->sedeMatricula
            && auth()->user()->canAccessSede(
                $this->sedeMatricula
            )
            && Sede::query()
                ->whereKey($this->sedeMatricula)
                ->where('activa', true)
                ->exists(),
            403
        );
    }

    public function updatedSedeMatricula(): void
    {
        $this->resetValidation();

        $this->cargarPeriodosMatricula();
    }

    protected function cargarPeriodosMatricula(): void
    {
        $this->periodosMatriculaDisponibles = [];
        $this->periodoMatriculaDestino = null;
        $this->periodoMatriculaOrigenNombre = null;
        $this->periodoMatriculaDestinoNombre = null;
        $this->periodoMatriculaConfigurado = false;

        if (! $this->sedeMatricula) {
            return;
        }

        $this->validarAccesoSedeMatricula();

        $servicio = app(
            ConfiguracionMatriculaService::class
        );

        $this->periodosMatriculaDisponibles =
            $servicio->obtenerPeriodosDisponibles(
                $this->sedeMatricula
            );

        $configuracion = $servicio->obtenerConfiguracion(
            $this->sedeMatricula
        );

        if (! $configuracion) {
            return;
        }

        $this->periodoMatriculaDestino =
            (int) $configuracion->periodo_destino_id;

        $this->actualizarVistaPeriodosMatricula();
    }

    public function updatedPeriodoMatriculaDestino(): void
    {
        $this->resetValidation('periodoMatriculaDestino');

        $this->actualizarVistaPeriodosMatricula();
    }

    protected function actualizarVistaPeriodosMatricula(): void
    {
        $this->periodoMatriculaOrigenNombre = null;
        $this->periodoMatriculaDestinoNombre = null;
        $this->periodoMatriculaConfigurado = false;

        if (
            ! $this->sedeMatricula
            || ! $this->periodoMatriculaDestino
        ) {
            return;
        }

        $this->validarAccesoSedeMatricula();

        $servicio = app(
            ConfiguracionMatriculaService::class
        );

        try {
            $periodos = $servicio->validarPeriodos(
                $this->sedeMatricula,
                $this->periodoMatriculaDestino
            );
        } catch (ValidationException $exception) {
            $this->addError(
                'periodoMatriculaDestino',
                $exception->validator->errors()->first()
            );

            return;
        }

        $this->periodoMatriculaOrigenNombre =
            (string) $periodos['origen']->nombre;

        $this->periodoMatriculaDestinoNombre =
            (string) $periodos['destino']->nombre;

        $configuracion = $servicio->obtenerConfiguracion(
            $this->sedeMatricula
        );

        $this->periodoMatriculaConfigurado =
            $configuracion
            && (int) $configuracion->periodo_destino_id
                === $this->periodoMatriculaDestino;
    }

    public function guardarPeriodoMatricula(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->validate(
            [
                'sedeMatricula' => [
                    'required',
                    'integer',
                ],
                'periodoMatriculaDestino' => [
                    'required',
                    'integer',
                ],
            ],
            [
                'sedeMatricula.required' =>
                    'Seleccione una sede.',
                'periodoMatriculaDestino.required' =>
                    'Seleccione el periodo destino de matrículas.',
            ]
        );

        $this->validarAccesoSedeMatricula();

        app(ConfiguracionMatriculaService::class)
            ->guardarConfiguracion(
                $this->sedeMatricula,
                $this->periodoMatriculaDestino
            );

        $this->cargarPeriodosMatricula();

        Notification::make()
            ->title('Periodo de matrículas guardado')
            ->body(
                'La configuración se aplicará a los nuevos formularios de pre-matrícula.'
            )
            ->success()
            ->send();
    }

    public function cargarJornadas(): void
    {
        if (Jornada::count() === 0) {
            Jornada::create([
                'nombre' => 'Completa',
                'activo' => true,
            ]);
        }

        $this->jornadas = Jornada::query()
            ->orderBy('nombre')
            ->get()
            ->map(fn ($jornada) => [
                'id' => $jornada->id,
                'nombre' => $jornada->nombre,
                'activo' => (bool) $jornada->activo,
            ])
            ->toArray();
    }

    public function agregarJornada(): void
    {
        $this->jornadas[] = [
            'id' => null,
            'nombre' => '',
            'activo' => true,
        ];
    }

    public function guardarJornadas(): void
    {
        foreach ($this->jornadas as $item) {
            $nombre = trim($item['nombre'] ?? '');

            if ($nombre === '') {
                continue;
            }

            Jornada::updateOrCreate(
                ['id' => $item['id'] ?? null],
                [
                    'nombre' => $nombre,
                    'activo' => (bool) ($item['activo'] ?? true),
                ]
            );
        }

        $this->cargarJornadas();

        Notification::make()
            ->title('Jornadas guardadas correctamente')
            ->success()
            ->send();
    }

    public function eliminarEps(int $index): void
    {
        if (!empty($this->eps[$index]['id'])) {
            Eps::where('id', $this->eps[$index]['id'])->delete();
        }

        unset($this->eps[$index]);

        $this->eps = array_values($this->eps);
    }

    public function eliminarJornada(int $index): void
    {
        if (!empty($this->jornadas[$index]['id'])) {
            Jornada::where('id', $this->jornadas[$index]['id'])->delete();
        }

        unset($this->jornadas[$index]);

        $this->jornadas = array_values($this->jornadas);
    }

    
    public function cargarTiposLimite(): void
    {
        if (TipoLimiteExtemporaneo::count() === 0) {
            TipoLimiteExtemporaneo::insert([
                ['codigo' => 'Limite 1', 'nombre' => '30 días', 'orden' => 1, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['codigo' => 'Limite 2', 'nombre' => '60 días', 'orden' => 2, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['codigo' => 'Limite 3', 'nombre' => '90 días', 'orden' => 3, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        $this->tiposLimite = TipoLimiteExtemporaneo::query()
            ->orderBy('orden')
            ->get()
            ->map(fn ($item) => [
                'id' => $item->id,
                'codigo' => $item->codigo,
                'nombre' => $item->nombre,
                'orden' => $item->orden,
                'activo' => (bool) $item->activo,
            ])
            ->toArray();
    }

    public function agregarTipoLimite(): void
    {
        $siguienteOrden = count($this->tiposLimite) + 1;

        $this->tiposLimite[] = [
            'id' => null,
            'codigo' => 'Limite ' . $siguienteOrden,
            'nombre' => '',
            'orden' => $siguienteOrden,
            'activo' => true,
        ];
    }

    public function guardarTiposLimite(): void
    {
        foreach ($this->tiposLimite as $index => $item) {
            $codigo = trim($item['codigo'] ?? '');
            $nombre = trim($item['nombre'] ?? '');

            if ($codigo === '' || $nombre === '') {
                continue;
            }

            TipoLimiteExtemporaneo::updateOrCreate(
                ['id' => $item['id'] ?? null],
                [
                    'codigo' => $codigo,
                    'nombre' => $nombre,
                    'orden' => $index + 1,
                    'activo' => (bool) ($item['activo'] ?? true),
                ]
            );
        }

        $this->cargarTiposLimite();

        Notification::make()
            ->title('Límites extemporáneos guardados correctamente')
            ->success()
            ->send();
    }

    public function eliminarTipoLimite(int $index): void
    {
        if (!empty($this->tiposLimite[$index]['id'])) {
            TipoLimiteExtemporaneo::where('id', $this->tiposLimite[$index]['id'])->delete();
        }

        unset($this->tiposLimite[$index]);

        $this->tiposLimite = array_values($this->tiposLimite);
    }


    public function cargarFormasPago(): void
    {
        if (FormaPago::count() === 0) {
            FormaPago::insert([
                ['nombre' => 'Efectivo', 'requiere_referencia' => false, 'requiere_fecha_consignacion' => false, 'orden' => 1, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['nombre' => 'Transferencia', 'requiere_referencia' => true, 'requiere_fecha_consignacion' => true, 'orden' => 2, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['nombre' => 'Consignación', 'requiere_referencia' => true, 'requiere_fecha_consignacion' => true, 'orden' => 3, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['nombre' => 'Nequi', 'requiere_referencia' => true, 'requiere_fecha_consignacion' => false, 'orden' => 4, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
                ['nombre' => 'Daviplata', 'requiere_referencia' => true, 'requiere_fecha_consignacion' => false, 'orden' => 5, 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        $this->formasPago = FormaPago::query()
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get()
            ->map(fn (FormaPago $forma) => [
                'id' => $forma->id,
                'nombre' => $forma->nombre,
                'requiere_referencia' => (bool) $forma->requiere_referencia,
                'requiere_fecha_consignacion' => (bool) $forma->requiere_fecha_consignacion,
                'aplica_comision_bancaria' => (bool) $forma->aplica_comision_bancaria,
                'orden' => $forma->orden,
                'activo' => (bool) $forma->activo,
            ])
            ->toArray();
    }

    public function agregarFormaPago(): void
    {
        $this->formasPago[] = [
            'id' => null,
            'nombre' => '',
            'requiere_referencia' => false,
            'requiere_fecha_consignacion' => false,
            'aplica_comision_bancaria' => false,
            'orden' => count($this->formasPago) + 1,
            'activo' => true,
        ];
    }

    public function guardarFormasPago(): void
    {
        $nombres = [];

        foreach ($this->formasPago as $index => $item) {
            $nombre = trim($item['nombre'] ?? '');

            if ($nombre === '') {
                continue;
            }

            $clave = mb_strtolower($nombre);
            if (in_array($clave, $nombres, true)) {
                Notification::make()->title('No puede repetir una forma de pago.')->danger()->send();
                return;
            }
            $nombres[] = $clave;

            FormaPago::updateOrCreate(
                ['id' => $item['id'] ?? null],
                [
                    'nombre' => $nombre,
                    'requiere_referencia' => (bool) ($item['requiere_referencia'] ?? false),
                    'requiere_fecha_consignacion' => (bool) ($item['requiere_fecha_consignacion'] ?? false),
                    'aplica_comision_bancaria' => (bool) ($item['aplica_comision_bancaria'] ?? false),
                    'orden' => $index + 1,
                    'activo' => (bool) ($item['activo'] ?? true),
                ]
            );
        }

        $this->cargarFormasPago();
        Notification::make()->title('Formas de pago guardadas correctamente')->success()->send();
    }

    public function eliminarFormaPago(int $index): void
    {
        $id = $this->formasPago[$index]['id'] ?? null;

        if ($id) {
            $forma = FormaPago::find($id);
            if ($forma?->recibosFormasPago()->exists()) {
                Notification::make()
                    ->title('La forma de pago ya tiene movimientos y no puede eliminarse.')
                    ->body('Puedes desactivarla para que no aparezca en nuevos pagos.')
                    ->warning()
                    ->send();
                return;
            }
            $forma?->delete();
        }

        unset($this->formasPago[$index]);
        $this->formasPago = array_values($this->formasPago);
    }

    public function cargarConsecutivoBancario(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['superadmin', 'admin', 'sistemas']), 403);

        $ultimo = DB::table('consecutivos_exportacion_bancaria')
            ->where('id', 1)
            ->value('ultimo_consecutivo');

        if ($ultimo === null) {
            throw new \RuntimeException(
                'No se encontró el contador bancario.'
            );
        }

        $this->proximoConsecutivoBancario = (string) ((int) $ultimo + 1);
    }

    public function guardarConsecutivoBancario(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['superadmin', 'admin', 'sistemas']), 403);

        $this->validate([
            'proximoConsecutivoBancario' => [
                'required',
                'integer',
                'min:1',
                'max:9999999999999',
            ],
        ]);

        try {
            DB::transaction(function () {
                $registro = DB::table('consecutivos_exportacion_bancaria')
                    ->where('id', 1)
                    ->lockForUpdate()
                    ->first();

                if (! $registro) {
                    throw new \RuntimeException(
                        'No se encontró el contador bancario.'
                    );
                }

                $proximoActual = (int) $registro->ultimo_consecutivo + 1;
                $nuevoProximo = (int) $this->proximoConsecutivoBancario;

                if ($nuevoProximo < $proximoActual) {
                    throw ValidationException::withMessages([
                        'proximoConsecutivoBancario' =>
                            "El próximo consecutivo no puede ser menor que {$proximoActual}.",
                    ]);
                }

                DB::table('consecutivos_exportacion_bancaria')
                    ->where('id', 1)
                    ->update([
                        'ultimo_consecutivo' => $nuevoProximo - 1,
                        'updated_at' => now(),
                    ]);
            }, 3);

            $this->cargarConsecutivoBancario();

            Notification::make()
                ->title('Consecutivo bancario actualizado correctamente')
                ->success()
                ->send();

        } catch (ValidationException $exception) {
            $this->cargarConsecutivoBancario();
            throw $exception;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Promoción de estudiantes
    |--------------------------------------------------------------------------
    */

    private function servicioPromocion(): PromocionEstudiantesService
    {
        return app(PromocionEstudiantesService::class);
    }

    private function validarPermisoPromocion(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function cargarPromocionEstudiantes(): void
    {
        $this->validarPermisoPromocion();

        $sedeId = (int) session('sede_id');

        if (! $sedeId) {
            return;
        }

        $periodos = $this->servicioPromocion()
            ->obtenerPeriodos($sedeId);

        $this->promocionPeriodos = $periodos
            ->pluck('nombre', 'id')
            ->toArray();

        $anioActual = (string) session('anio', date('Y'));

        $periodoActual = $periodos->first(
            fn ($periodo) =>
                (string) $periodo->nombre === $anioActual
        );

        $this->promocionPeriodoOrigen = $periodoActual
            ? (string) $periodoActual->id
            : '';

        $periodoDestino = $periodos->first();

        $this->promocionPeriodoDestino = $periodoDestino
            ? (string) $periodoDestino->id
            : '';

        $this->cargarOpcionesPromocion();
    }

    public function cargarOpcionesPromocion(): void
    {
        $this->validarPermisoPromocion();

        $sedeId = (int) session('sede_id');

        $this->promocionJornadas = [];
        $this->promocionGradosOrigen = [];
        $this->promocionGradosDestino = [];

        $this->promocionEquivalencias = [];
        $this->promocionResumen = [];
        $this->promocionResultado = [];

        if (! $sedeId) {
            return;
        }

        $servicio = $this->servicioPromocion();

        $periodosValidos = $servicio
            ->obtenerPeriodos($sedeId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $origenId = (int) $this->promocionPeriodoOrigen;
        $destinoId = (int) $this->promocionPeriodoDestino;

        $origenValido = in_array(
            $origenId,
            $periodosValidos,
            true
        );

        $destinoValido = in_array(
            $destinoId,
            $periodosValidos,
            true
        );

        if ($origenValido) {
            $this->promocionJornadas = [
                '__todas__' => 'Todas las jornadas',
            ] + $servicio->obtenerJornadas(
                $sedeId,
                $origenId
            );
        }

        if (! array_key_exists(
            $this->promocionJornada,
            $this->promocionJornadas
        )) {
            $this->promocionJornada = '__todas__';
        }

        $jornadaOrigen = $this->promocionJornada === '__todas__'
            ? null
            : $this->promocionJornada;

        $jornadaDestino = $this->promocionJornada === '__sin_jornada__'
            ? null
            : $jornadaOrigen;

        if ($origenValido) {
            $this->promocionGradosOrigen = [
                '__todos__' => 'Todos los grados',
            ] + $servicio->obtenerGrados(
                $sedeId,
                $origenId,
                $jornadaOrigen
            );
        }

        if ($destinoValido) {
            $this->promocionGradosDestino = [
                '__todos__' => 'Todos los grados',
            ] + $servicio->obtenerGrados(
                $sedeId,
                $destinoId,
                $jornadaDestino
            );
        }

        $this->promocionGradoOrigen = '__todos__';
        $this->promocionGradoDestino = '__todos__';
    }

    public function updatedPromocionPeriodoOrigen(): void
    {
        $this->promocionJornada = '__todas__';

        $this->cargarOpcionesPromocion();
    }

    public function updatedPromocionPeriodoDestino(): void
    {
        $this->cargarOpcionesPromocion();
    }

    public function updatedPromocionJornada(): void
    {
        $this->cargarOpcionesPromocion();
    }

    public function updatedPromocionGradoOrigen(): void
    {
        $this->promocionGradoDestino = '__todos__';

        $this->promocionEquivalencias = [];
        $this->promocionResumen = [];
        $this->promocionResultado = [];
    }

    public function updatedPromocionGradoDestino(): void
    {
        $this->promocionEquivalencias = [];
        $this->promocionResumen = [];
        $this->promocionResultado = [];
    }


    private function parametrosPromocion(): array
    {
        $this->validarPermisoPromocion();

        $sedeId = (int) session('sede_id');

        if (! $sedeId) {
            throw ValidationException::withMessages([
                'promocion' => 'Debe seleccionar una sede.',
            ]);
        }

        $origenId = (int) $this->promocionPeriodoOrigen;
        $destinoId = (int) $this->promocionPeriodoDestino;

        $servicio = $this->servicioPromocion();

        $periodos = $servicio->obtenerPeriodos($sedeId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (
            ! in_array($origenId, $periodos, true)
            || ! in_array($destinoId, $periodos, true)
        ) {
            throw ValidationException::withMessages([
                'promocion' => 'Seleccione periodos lectivos válidos.',
            ]);
        }

        $servicio->validarPeriodos(
            $sedeId,
            $origenId,
            $destinoId
        );

        $jornadas = [
            '__todas__' => 'Todas las jornadas',
        ] + $servicio->obtenerJornadas(
            $sedeId,
            $origenId
        );

        if (! array_key_exists($this->promocionJornada, $jornadas)) {
            throw ValidationException::withMessages([
                'promocion' => 'Seleccione una jornada válida.',
            ]);
        }

        $jornadaOrigen = $this->promocionJornada === '__todas__'
            ? null
            : $this->promocionJornada;

        $jornadaDestino = $this->promocionJornada === '__sin_jornada__'
            ? null
            : $jornadaOrigen;

        return [
            $sedeId,
            $origenId,
            $destinoId,
            $jornadaOrigen,
            $jornadaDestino,
        ];
    }

    private function notificarErrorPromocion(
        ValidationException $e
    ): void {
        Notification::make()
            ->title('No fue posible continuar')
            ->body(
                collect($e->errors())
                    ->flatten()
                    ->implode("\n")
            )
            ->danger()
            ->send();
    }


    public function prepararEquivalenciasPromocion(): void
    {
        $this->validarPermisoPromocion();

        $this->promocionEquivalencias = [];
        $this->promocionResumen = [];
        $this->promocionResultado = [];

        try {
            [
                $sedeId,
                $origenId,
                $destinoId,
                $jornadaOrigen,
                $jornadaDestino,
            ] = $this->parametrosPromocion();

            $servicio = $this->servicioPromocion();

            $gradosOrigen = $servicio->obtenerGrados(
                $sedeId,
                $origenId,
                $jornadaOrigen
            );

            $gradosDestino = $servicio->obtenerGrados(
                $sedeId,
                $destinoId,
                $jornadaDestino
            );

            if (empty($gradosOrigen) || empty($gradosDestino)) {
                throw ValidationException::withMessages([
                    'promocion' =>
                        'No existen grados disponibles en los periodos seleccionados.',
                ]);
            }

            $this->promocionGradosDestino = [
                '__todos__' => 'Todos los grados',
            ] + $gradosDestino;

            $todosOrigen =
                $this->promocionGradoOrigen === '__todos__';

            $todosDestino =
                $this->promocionGradoDestino === '__todos__';

            if ($todosOrigen !== $todosDestino) {
                throw ValidationException::withMessages([
                    'promocion' =>
                        'Seleccione todos los grados en ambos periodos o un grado específico en cada uno.',
                ]);
            }

            if ($todosOrigen) {
                $this->promocionEquivalencias =
                    $servicio->prepararEquivalencias(
                        $sedeId,
                        $origenId,
                        $destinoId,
                        $jornadaOrigen,
                        $jornadaDestino
                    );

                foreach ($this->promocionEquivalencias as &$fila) {
                    $fila['grado_destino'] =
                        (string) ($fila['grado_destino'] ?? '');
                }

                unset($fila);
            } else {
                if (
                    ! array_key_exists(
                        $this->promocionGradoOrigen,
                        $gradosOrigen
                    )
                    || ! array_key_exists(
                        $this->promocionGradoDestino,
                        $gradosDestino
                    )
                ) {
                    throw ValidationException::withMessages([
                        'promocion' =>
                            'Seleccione grados válidos.',
                    ]);
                }

                $this->promocionEquivalencias = [
                    [
                        'grado_origen' =>
                            $this->promocionGradoOrigen,

                        'descripcion_origen' =>
                            $gradosOrigen[$this->promocionGradoOrigen],

                        'grado_destino' =>
                            $this->promocionGradoDestino,
                    ],
                ];
            }

            $this->dispatch(
                'open-modal',
                id: 'modal-promocion-equivalencias'
            );
        } catch (ValidationException $e) {
            $this->notificarErrorPromocion($e);
        }
    }

    private function validarEquivalenciasPromocion(
        array $parametros
    ): array {
        [
            $sedeId,
            $origenId,
            $destinoId,
            $jornadaOrigen,
            $jornadaDestino,
        ] = $parametros;

        $servicio = $this->servicioPromocion();

        $gradosOrigen = $servicio->obtenerGrados(
            $sedeId,
            $origenId,
            $jornadaOrigen
        );

        $gradosDestino = $servicio->obtenerGrados(
            $sedeId,
            $destinoId,
            $jornadaDestino
        );

        $gradosEsperados =
            $this->promocionGradoOrigen === '__todos__'
                ? array_map('strval', array_keys($gradosOrigen))
                : [$this->promocionGradoOrigen];

        $gradosRecibidos = [];
        $equivalencias = [];

        foreach ($this->promocionEquivalencias as $fila) {
            $origen = trim((string) ($fila['grado_origen'] ?? ''));
            $destino = trim((string) ($fila['grado_destino'] ?? ''));

            if (! array_key_exists($origen, $gradosOrigen)) {
                throw ValidationException::withMessages([
                    'promocion' => 'Existe un grado origen inválido.',
                ]);
            }

            if (
                $destino !== '__no_promocionar__'
                && ! array_key_exists($destino, $gradosDestino)
            ) {
                throw ValidationException::withMessages([
                    'promocion' =>
                        "Seleccione el destino del grado {$origen} o indique No promocionar.",
                ]);
            }

            $gradosRecibidos[] = $origen;

            $equivalencias[] = [
                'grado_origen' => $origen,
                'grado_destino' => $destino,
            ];
        }

        sort($gradosEsperados, SORT_STRING);
        sort($gradosRecibidos, SORT_STRING);

        if ($gradosEsperados !== $gradosRecibidos) {
            throw ValidationException::withMessages([
                'promocion' =>
                    'Las equivalencias no corresponden a todos los grados seleccionados.',
            ]);
        }

        return $equivalencias;
    }

    public function revisarPromocion(): void
    {
        $this->validarPermisoPromocion();

        $this->promocionResumen = [];

        try {
            $parametros = $this->parametrosPromocion();

            $equivalencias =
                $this->validarEquivalenciasPromocion($parametros);

            [
                $sedeId,
                $origenId,
                $destinoId,
                $jornadaOrigen,
                $jornadaDestino,
            ] = $parametros;

            $this->promocionResumen =
                $this->servicioPromocion()->prepararPromocion(
                    $sedeId,
                    $origenId,
                    $destinoId,
                    $equivalencias,
                    $jornadaOrigen,
                    $jornadaDestino
                );
        } catch (ValidationException $e) {
            $this->notificarErrorPromocion($e);
        }
    }

    public function updatedPromocionEquivalencias(): void
    {
        $this->promocionResumen = [];
        $this->promocionResultado = [];
    }

    public function ejecutarPromocion(): void
    {
        $this->validarPermisoPromocion();

        try {
            if (
                empty($this->promocionResumen)
                || ! empty($this->promocionResumen['inconsistencias'])
            ) {
                throw ValidationException::withMessages([
                    'promocion' =>
                        'Debe revisar la promoción y resolver las inconsistencias antes de continuar.',
                ]);
            }

            $parametros = $this->parametrosPromocion();

            $equivalencias =
                $this->validarEquivalenciasPromocion($parametros);

            [
                $sedeId,
                $origenId,
                $destinoId,
                $jornadaOrigen,
                $jornadaDestino,
            ] = $parametros;

            $this->promocionResultado =
                $this->servicioPromocion()->ejecutar(
                    $sedeId,
                    $origenId,
                    $destinoId,
                    $equivalencias,
                    $jornadaOrigen,
                    $jornadaDestino
                );

            $this->promocionResumen = [];

            $this->dispatch(
                'close-modal',
                id: 'modal-promocion-equivalencias'
            );

            Notification::make()
                ->title('Promoción finalizada correctamente')
                ->body(
                    'Estudiantes creados: '
                    . $this->promocionResultado['creados']
                    . ' | Actualizados: '
                    . $this->promocionResultado['actualizados']
                    . ' | Ya promocionados: '
                    . $this->promocionResultado['ya_promocionados']
                )
                ->success()
                ->send();
        } catch (ValidationException $e) {
            $this->promocionResumen = [];

            $this->notificarErrorPromocion($e);
        } catch (\Throwable $e) {
            report($e);

            $this->promocionResumen = [];

            Notification::make()
                ->title('Error durante la promoción')
                ->body(
                    'No fue posible completar el proceso. Consulte el registro de errores.'
                )
                ->danger()
                ->send();
        }
    }

}