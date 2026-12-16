<x-filament-panels::page>

    <style>
        .op-container {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .op-search-card,
        .op-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
        }

        .op-search-card {
            padding: 14px;
        }

        .op-search-input {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 14px;
        }

        .op-card {
            overflow: hidden;
        }

        .op-card-header {
            padding: 16px 18px;
            border-bottom: 1px solid #e5e7eb;
        }

        .op-card-header h2 {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #991b1b;
        }

        .op-card-header p {
            margin: 4px 0 0;
            color: #64748b;
            font-size: 13px;
        }

        .op-card-body {
            padding: 14px 18px;
        }

        .op-row {
            display: grid;
            grid-template-columns: 170px 90px 230px 1fr;
            align-items: center;
            gap: 14px;
            padding: 10px 0;
            border-bottom: 1px solid #f1f5f9;
        }

        .op-input-convencion {
            width: 75px;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            padding: 8px 10px;
            text-align: center;
            font-size: 14px;
            font-weight: 700;
        }

        .op-input-desc {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            padding: 8px 12px;
            font-size: 14px;
        }

        .op-range {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .op-row:last-child {
            border-bottom: none;
        }

        .op-name strong {
            font-size: 14px;
            font-weight: 600;
            color: #374151;
        }

        .op-range {
            justify-content: flex-start;
        }

        .op-range span {
            font-size: 13px;
            color: #64748b;
        }

        .op-input {
            width: 95px;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            padding: 8px 10px;
            text-align: center;
            font-size: 14px;
        }

        .op-input-name{
            width:170px;
            border:1px solid #d1d5db;
            border-radius:10px;
            padding:8px 12px;
            font-size:14px;
        }

        .op-card-footer {
            padding: 14px 18px;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: flex-end;
        }

        .op-btn-save {
            background: #b91c1c;
            color: white;
            border: none;
            padding: 9px 18px;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
        }

        .op-input::placeholder,
        .op-input-name::placeholder,
        .op-input-desc::placeholder {
            color: #cbd5e1;
            opacity: 1;
        }

        .op-input-convencion {
            width: 75px;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            padding: 8px 10px;
            text-align: center;
            font-size: 14px;
            font-weight: 700;
        }

        .op-input-convencion::placeholder {
            color: #d7dde7;
            font-weight: 400;
            opacity: 1;
        }

        .op-list-scroll {
            height: 230px;
            max-height: 230px;
            overflow-y: auto;
            padding-right: 6px;
        }

        .op-card-body.op-list-scroll {
            display: block;
        }

        .op-btn-add {
            background: #d5f8e7;
            color: #047857;
            border: 1px solid #84ebaa;
        }

        .op-btn-delete {
            background: #fff1f2;
            color: #b91c1c;
            border: 1px solid #fecdd3;
            padding: 8px 14px;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
        }

        .op-btn-delete:hover {
            background: #ffe4e6;
        }

        .op-card input[type="checkbox"].op-checkbox {
            appearance: none !important;
            -webkit-appearance: none !important;
            width: 17px;
            height: 17px;
            margin: 0;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            background-color: #ffffff;
            cursor: pointer;
            display: inline-grid;
            place-content: center;
            transition: background-color .15s ease, border-color .15s ease;
        }

        .op-card input[type="checkbox"].op-checkbox:hover {
            border-color: #89e2ab;
        }

        .op-card input[type="checkbox"].op-checkbox:checked {
            background-color: #89e2ab!important;
            border-color: #89e2ab !important;
        }

        .op-card input[type="checkbox"].op-checkbox:checked::before {
            content: "";
            width: 9px;
            height: 5px;
            border-left: 2px solid #ffffff;
            border-bottom: 2px solid #ffffff;
            transform: rotate(-45deg) translateY(-1px);
        }


        /* Promoción de estudiantes */

        .op-promocion-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
            color: #374151;
        }

        .op-promocion-aviso {
            margin-top: 16px;
            margin-bottom: 16px;
            padding: 12px 16px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            color: #475569;
            font-size: 13px;
            line-height: 1.6;
        }

        .op-promocion-periodos {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 28px;
            padding: 16px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
        }

        .op-promocion-periodos div {
            text-align: center;
        }

        .op-promocion-periodos span {
            display: block;
            font-size: 12px;
            color: #64748b;
        }

        .op-promocion-periodos strong {
            display: block;
            font-size: 24px;
            color: #991b1b;
            font-weight: 700;
        }

        .op-promocion-equivalencia {
            display: grid;
            grid-template-columns: minmax(0,1fr) minmax(0,1fr);
            align-items: center;
            gap: 16px;
            padding: 10px 12px;
            border-bottom: 1px solid #e5e7eb;
        }

        .op-promocion-cabecera {
            background: #991b1b;
            color: white;
            font-size: 13px;
            font-weight: 600;
            border-radius: 8px 8px 0 0;
        }

        .op-promocion-scroll {
            max-height: 340px;
            overflow-y: auto;
            border: 1px solid #e5e7eb;
            border-radius: 0 0 8px 8px;
        }

        .op-promocion-grado {
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            overflow-wrap: anywhere;
        }

        .op-promocion-resultado {
            margin-top: 20px;
        }

        .op-promocion-resultado h3 {
            font-size: 15px;
            font-weight: 700;
            color: #991b1b;
            margin-bottom: 12px;
        }

        .op-promocion-indicadores {
            display: grid;
            grid-template-columns: repeat(3,minmax(0,1fr));
            gap: 10px;
        }

        .op-promocion-indicador {
            padding: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }

        .op-promocion-indicador span {
            display: block;
            font-size: 12px;
            color: #64748b;
        }

        .op-promocion-indicador strong {
            display: block;
            font-size: 23px;
            font-weight: 700;
            color: #991b1b;
            margin-top: 4px;
        }

        .op-promocion-error {
            margin-top: 12px;
            padding: 14px;
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 10px;
            color: #991b1b;
            font-size: 13px;
        }

        .op-promocion-error ul {
            list-style: disc;
            padding-left: 20px;
            margin-top: 8px;
            max-height: 180px;
            overflow-y: auto;
        }

        .op-promocion-exito {
            margin-top: 12px;
            padding: 12px;
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 10px;
            color: #166534;
            font-size: 13px;
        }

        @media (max-width: 640px) {
            .op-promocion-equivalencia {
                gap: 8px;
                padding: 8px;
            }

            .op-promocion-periodos {
                gap: 16px;
            }

            .op-promocion-equivalencia select {
                min-width: 0;
                font-size: 12px;
            }

            .op-promocion-indicadores {
                grid-template-columns: repeat(2,minmax(0,1fr));
            }
        }
    </style>

        @php
            $terminoBusqueda = \Illuminate\Support\Str::ascii(
                mb_strtolower(trim($buscarParametro))
            );

            $coincideParametro = static function (
                string $palabras
            ) use ($terminoBusqueda): bool {
                return $terminoBusqueda === ''
                    || str_contains(
                        \Illuminate\Support\Str::ascii(
                            mb_strtolower($palabras)
                        ),
                        $terminoBusqueda
                    );
            };
        @endphp

    <div class="op-container">

        <div class="op-search-card">
            <input
                type="text"
                wire:model.live="buscarParametro"
                placeholder="Buscar parámetro..."
                class="op-search-input"
            >
        </div>

        <div
            class="op-card"
            @style(['display: none' => !$coincideParametro('Rangos de desempeño académico notas calificaciones convenciones boletines')])
        >
            <div class="op-card-header">
                <h2>Rangos de desempeño académico</h2>
                <p>Configure los rangos utilizados para clasificar las notas.</p>
            </div>

            <div class="op-card-body">
                @foreach($rangos as $index => $rango)
                    <div class="op-row">
                        <div>
                            <input
                                type="text"
                                wire:model="rangos.{{ $index }}.nombre"
                                class="op-input-name"
                                placeholder="Nombre"
                            >
                        </div>

                        <div>
                            <input
                                type="text"
                                wire:model="rangos.{{ $index }}.convencion"
                                class="op-input-convencion"
                                placeholder="Ej.: B"
                                maxlength="10"
                            >
                        </div>

                        <div class="op-range">
                            <input
                                type="number"
                                min="0"
                                max="100"
                                wire:model="rangos.{{ $index }}.desde"
                                class="op-input"
                            >

                            <span>hasta</span>

                            <input
                                type="number"
                                min="0"
                                max="100"
                                wire:model="rangos.{{ $index }}.hasta"
                                class="op-input"
                            >
                        </div>

                        <div>
                            <input
                                type="text"
                                wire:model.live="rangos.{{ $index }}.descripcion_convencion"
                                class="op-input-desc"
                                placeholder="Descripción que aparecerá en el boletín"
                                maxlength="70"
                            >

                            @if(mb_strlen($rangos[$index]['descripcion_convencion'] ?? '') >= 70)
                                <div style="
                                    margin-top:4px;
                                    text-align:right;
                                    font-size:11px;
                                    color:#dc2626;
                                    font-weight:500;
                                ">
                                    Ha alcanzado el máximo de 70 caracteres.
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="op-card-footer">
                <button
                    type="button"
                    wire:click="guardarRangos"
                    class="op-btn-save"
                >
                    Guardar rangos
                </button>
            </div>

        </div>







    <div
        class="op-card"
        @style(['display: none' => !$coincideParametro('EPS salud entidades promotoras de salud')])
    >
        <div class="op-card-header">
            <h2>EPS</h2>
            <p>Configure las EPS disponibles para seleccionar en estudiantes.</p>
        </div>

        <div class="op-card-body op-list-scroll">
            @foreach($eps as $index => $item)
                <div class="op-row" style="grid-template-columns: 1fr 130px;">
                    <input
                        type="text"
                        wire:model="eps.{{ $index }}.nombre"
                        class="op-input-desc"
                        placeholder="Nombre de la EPS"
                    >

                    <button
                        type="button"
                        wire:click="eliminarEps({{ $index }})"
                        class="op-btn-delete"
                    >
                        Eliminar
                    </button>
                </div>
            @endforeach
        </div>

        <div class="op-card-footer" style="justify-content: space-between;">
            <button type="button" wire:click="agregarEps" class="op-btn-save op-btn-add">
                Agregar EPS
            </button>

            <button type="button" wire:click="guardarEps" class="op-btn-save">
                Guardar EPS
            </button>
        </div>
    </div>









    <div
        class="op-card"
        @style(['display: none' => !$coincideParametro('Jornadas académicas horarios')])
    >
        <div class="op-card-header">
            <h2>Jornadas académicas</h2>
            <p>Configure las jornadas disponibles para cursos y boletines.</p>
        </div>

        <div class="op-card-body op-list-scroll">
            @foreach($jornadas as $index => $item)
                <div class="op-row" style="grid-template-columns: 1fr 130px;">
                    <input
                        type="text"
                        wire:model="jornadas.{{ $index }}.nombre"
                        class="op-input-desc"
                        placeholder="Nombre de la jornada"
                    >

                    <button
                        type="button"
                        wire:click="eliminarJornada({{ $index }})"
                        class="op-btn-delete"
                    >
                        Eliminar
                    </button>
                </div>
            @endforeach
        </div>

        <div class="op-card-footer" style="justify-content: space-between;">
            <button type="button" wire:click="agregarJornada" class="op-btn-save op-btn-add">
                Agregar jornada
            </button>

            <button type="button" wire:click="guardarJornadas" class="op-btn-save">
                Guardar jornadas
            </button>
        </div>
    </div>










    @if (
        $coincideParametro(
            'Administrativos institucionales rector rectora rectoría coordinación académica convivencia nombres documentos matrícula'
        )
    )
        <div class="op-card">

            <div class="op-card-header">
                <h2>Administrativos institucionales</h2>

                <p>
                    Configure los nombres de los responsables
                    institucionales que aparecerán en los documentos.
                </p>
            </div>

            <div class="op-card-body">

                @foreach(
                    \App\Models\AdministrativoInstitucional::cargos()
                    as $cargo => $label
                )
                    <div
                        style="padding: 10px 0;"
                        wire:key="administrativo-{{ $cargo }}"
                    >
                        <label
                            for="administrativo-{{ $cargo }}"
                            class="op-promocion-label"
                        >
                            {{ $label }}
                        </label>

                        <input
                            id="administrativo-{{ $cargo }}"
                            type="text"
                            wire:model="administrativos.{{ $cargo }}"
                            class="op-input-desc"
                            placeholder="Nombre completo"
                            maxlength="200"
                        >

                        @error('administrativos.' . $cargo)
                            <div
                                style="
                                    margin-top: 6px;
                                    color: #dc2626;
                                    font-size: 13px;
                                "
                            >
                                {{ $message }}
                            </div>
                        @enderror

                    </div>
                @endforeach

            </div>

            <div class="op-card-footer">
                <button
                    type="button"
                    wire:click="guardarAdministrativos"
                    wire:loading.attr="disabled"
                    wire:target="guardarAdministrativos"
                    class="op-btn-save"
                >
                    Guardar administrativos
                </button>
            </div>

        </div>
    @endif











    {{-- Configuración del periodo de matrículas --}}

    @if (
        $coincideParametro(
            'Periodo de matrículas pre-matrículas campaña año origen destino sede configuración estudiantes nuevos'
        )
    )
        <div class="op-card">

            <div class="op-card-header">
                <h2>Periodo de matrículas</h2>
            </div>

            <div class="op-card-body">

                <div
                    style="
                        display: grid;
                        grid-template-columns:
                            repeat(auto-fit, minmax(200px, 1fr));
                        gap: 16px;
                    "
                >

                    <div>
                        <label class="op-promocion-label">
                            Sede
                        </label>

                        <select
                            wire:model.live="sedeMatricula"
                            class="op-input-desc"
                        >
                            <option value="">
                                Seleccione una sede
                            </option>

                            @foreach ($sedesMatricula as $id => $nombre)
                                <option value="{{ $id }}">
                                    {{ $nombre }}
                                </option>
                            @endforeach
                        </select>

                        @error('sedeMatricula')
                            <div style="color: #b91c1c; font-size: 12px;">
                                {{ $message }}
                            </div>
                        @enderror
                    </div>

                    <div>
                        <label class="op-promocion-label">
                            Periodo destino de matrículas
                        </label>

                        <select
                            wire:model.live="periodoMatriculaDestino"
                            class="op-input-desc"
                            @disabled(
                                !$sedeMatricula
                                || empty($periodosMatriculaDisponibles)
                            )
                        >
                            <option value="">
                                Seleccione el periodo
                            </option>

                            @foreach (
                                $periodosMatriculaDisponibles as $id => $nombre
                            )
                                <option value="{{ $id }}">
                                    {{ $nombre }}
                                </option>
                            @endforeach
                        </select>

                        @error('periodoMatriculaDestino')
                            <div style="color: #b91c1c; font-size: 12px;">
                                {{ $message }}
                            </div>
                        @enderror
                    </div>

                </div>

                @if (
                    $periodoMatriculaOrigenNombre
                    && $periodoMatriculaDestinoNombre
                )
                    <div
                        class="op-promocion-periodos"
                        style="margin-top: 16px;"
                    >
                        <div>
                            <span>Periodo origen</span>
                            <strong>
                                {{ $periodoMatriculaOrigenNombre }}
                            </strong>
                        </div>

                        <div style="font-size: 24px; color: #991b1b;">
                            →
                        </div>

                        <div>
                            <span>Periodo destino</span>
                            <strong>
                                {{ $periodoMatriculaDestinoNombre }}
                            </strong>
                        </div>
                    </div>
                @endif

                <div class="op-promocion-aviso">

                    @if ($periodoMatriculaConfigurado)

                        <div style="color: #15803d; font-weight: 600;">
                            Configuración vigente
                        </div>

                    @elseif ($periodoMatriculaOrigenNombre)

                        <div style="color: #b45309; font-weight: 600;">
                            Configuración pendiente de guardar
                        </div>

                    @else

                        <div style="color: #b45309; font-weight: 600;">
                            No hay un periodo de matrículas válido seleccionado
                        </div>

                    @endif

                    <div style="margin-top: 8px;">
                        Esta configuración determina los periodos de origen
                        y destino de los nuevos formularios de pre-matrícula,
                        independientemente del año calendario.
                    </div>

                    <div style="margin-top: 6px;">
                        Los formularios existentes conservarán sus periodos,
                        información, documentos e historial.
                    </div>

                </div>

            </div>

            <div class="op-card-footer">

                <button
                    type="button"
                    class="op-btn-save"
                    wire:click="guardarPeriodoMatricula"
                    wire:loading.attr="disabled"
                    wire:target="guardarPeriodoMatricula,sedeMatricula,periodoMatriculaDestino"
                    @disabled(
                        !$periodoMatriculaOrigenNombre
                        || !$periodoMatriculaDestinoNombre
                        || $periodoMatriculaConfigurado
                    )
                >
                    Guardar configuración
                </button>

            </div>

        </div>
    @endif















    <div
        class="op-card"
        @style(['display: none' => !$coincideParametro('Límites de pago extemporáneo tarifas vencimientos')])
    >
        <div class="op-card-header">
            <h2>Límites de pago extemporáneo</h2>
            <p>Configure los tipos que se usarán en las tarifas extemporáneas.</p>
        </div>

        <div class="op-card-body op-list-scroll">
            @foreach($tiposLimite as $index => $item)
                <div class="op-row" style="grid-template-columns: 160px 1fr 130px;">
                    <input
                        type="text"
                        wire:model="tiposLimite.{{ $index }}.codigo"
                        class="op-input-desc"
                        placeholder="Limite 1"
                    >

                    <input
                        type="text"
                        wire:model="tiposLimite.{{ $index }}.nombre"
                        class="op-input-desc"
                        placeholder="Ej.: 30 días"
                    >

                    

                    <button
                        type="button"
                        wire:click="eliminarTipoLimite({{ $index }})"
                        class="op-btn-delete"
                    >
                        Eliminar
                    </button>
                </div>
            @endforeach
        </div>

        <div class="op-card-footer" style="justify-content: space-between;">
            <button type="button" wire:click="agregarTipoLimite" class="op-btn-save op-btn-add">
                Agregar límite
            </button>

            <button type="button" wire:click="guardarTiposLimite" class="op-btn-save">
                Guardar límites
            </button>
        </div>
    </div>










    <div
        class="op-card"
        @style(['display: none' => !$coincideParametro('Formas de pago métodos de pago referencia consignación comisión bancaria')])
    >
        <div class="op-card-header">
            <h2>Formas de pago</h2>
            <p>Configure las opciones disponibles al registrar pagos de estudiantes.</p>
        </div>

        <div class="op-card-body op-list-scroll">
            @foreach($formasPago as $index => $item)
                <div class="op-row" style="grid-template-columns: minmax(180px, 1fr) 120px 155px 155px 80px 120px;">
                    <input
                        type="text"
                        wire:model="formasPago.{{ $index }}.nombre"
                        class="op-input-desc"
                        placeholder="Ej.: Efectivo"
                    >

                    <label style="display:flex; align-items:center; gap:8px; font-size:13px; color:#475569;">
                        <input
                            type="checkbox"
                            class="op-checkbox"
                            wire:model="formasPago.{{ $index }}.requiere_referencia"
                        >
                        Referencia
                    </label>

                    <label style="display:flex; align-items:center; gap:8px; font-size:13px; color:#475569;">
                        <input
                            type="checkbox"
                            class="op-checkbox"
                            wire:model="formasPago.{{ $index }}.requiere_fecha_consignacion"
                        >
                        Fecha consignación
                    </label>

                    <label style="display:flex; align-items:center; gap:8px; font-size:13px; color:#475569;">
                        <input
                            type="checkbox"
                            class="op-checkbox"
                            wire:model="formasPago.{{ $index }}.aplica_comision_bancaria"
                        >
                        Comisión bancaria
                    </label>

                    <label style="display:flex; align-items:center; gap:8px; font-size:13px; color:#475569;">
                        <input
                            type="checkbox"
                            class="op-checkbox"
                            wire:model="formasPago.{{ $index }}.activo"
                        >
                        Activa
                    </label>

                    <button
                        type="button"
                        wire:click="eliminarFormaPago({{ $index }})"
                        class="op-btn-delete"
                    >
                        Eliminar
                    </button>
                </div>
            @endforeach
        </div>

        <div class="op-card-footer" style="justify-content: space-between;">
            <button type="button" wire:click="agregarFormaPago" class="op-btn-save op-btn-add">
                Agregar forma
            </button>

            <button type="button" wire:click="guardarFormasPago" class="op-btn-save">
                Guardar formas de pago
            </button>
        </div>
    </div>




    @if(auth()->user()?->hasAnyRole(['superadmin', 'admin', 'sistemas']))
        <div
            class="op-card"
            @style(['display: none' => !$coincideParametro('Consecutivo bancario ID_UNICO_PAGO exportación bancaria TXT')])
        >
            <div class="op-card-header">
                <h2>Consecutivo bancario — ID_UNICO_PAGO</h2>
                <p>
                    Configure el número desde el cual comenzará
                    la próxima exportación bancaria TXT.
                </p>
            </div>

            <div class="op-card-body">
                <label
                    for="proximoConsecutivoBancario"
                    style="display:block; margin-bottom:8px; font-size:13px; font-weight:600; color:#374151;"
                >
                    Próximo consecutivo
                </label>

                <input
                    id="proximoConsecutivoBancario"
                    type="number"
                    min="1"
                    max="9999999999999"
                    step="1"
                    wire:model="proximoConsecutivoBancario"
                    class="op-input-desc"
                    style="max-width:260px;"
                >

                @error('proximoConsecutivoBancario')
                    <div style="margin-top:8px; color:#dc2626; font-size:13px;">
                        {{ $message }}
                    </div>
                @enderror

                <p style="margin-top:10px; color:#64748b; font-size:13px;">
                    Puede aumentar el consecutivo, pero no disminuirlo.
                    Los números que se omitan no se utilizarán.
                </p>
            </div>

            <div class="op-card-footer">
                <button
                    type="button"
                    wire:click="guardarConsecutivoBancario"
                    wire:loading.attr="disabled"
                    wire:target="guardarConsecutivoBancario"
                    class="op-btn-save"
                >
                    Guardar consecutivo
                </button>
            </div>
        </div>
    @endif












    @if (
        $coincideParametro(
            'Promoción de estudiantes grados cursos periodo lectivo'
        )
    )
        <div class="op-card">
            <div class="op-card-header">
                <h2>Promoción de estudiantes</h2>
                <p>
                    Promueva estudiantes a un nuevo periodo lectivo,
                    conservando la información del periodo anterior.
                </p>
            </div>

            <div class="op-card-body">

                <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:16px;">

                    <div>
                        <label class="op-promocion-label">
                            Periodo origen
                        </label>

                        <select
                            wire:model.live="promocionPeriodoOrigen"
                            class="op-input-desc"
                        >
                            <option value="">Seleccione...</option>

                            @foreach($promocionPeriodos as $id => $nombre)
                                <option value="{{ $id }}">
                                    {{ $nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="op-promocion-label">
                            Periodo destino
                        </label>

                        <select
                            wire:model.live="promocionPeriodoDestino"
                            class="op-input-desc"
                        >
                            <option value="">Seleccione...</option>

                            @foreach($promocionPeriodos as $id => $nombre)
                                <option value="{{ $id }}">
                                    {{ $nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="op-promocion-label">
                            Jornada
                        </label>

                        <select
                            wire:model.live="promocionJornada"
                            class="op-input-desc"
                        >
                            @foreach($promocionJornadas as $valor => $nombre)
                                <option value="{{ $valor }}">
                                    {{ $nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="op-promocion-label">
                            Grado origen
                        </label>

                        <select
                            wire:model.live="promocionGradoOrigen"
                            class="op-input-desc"
                        >
                            @foreach($promocionGradosOrigen as $valor => $nombre)
                                <option value="{{ $valor }}">
                                    {{ $nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="op-promocion-label">
                            Grado destino
                        </label>

                        <select
                            wire:model.live="promocionGradoDestino"
                            class="op-input-desc"
                        >
                            @foreach($promocionGradosDestino as $valor => $nombre)
                                <option value="{{ $valor }}">
                                    {{ $nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                </div>

                <div class="op-promocion-aviso">
                    Los cursos del periodo destino deben estar creados
                    antes de realizar la promoción.

                    Los registros del periodo anterior permanecerán
                    intactos. La promoción no formaliza automáticamente
                    las matrículas.
                </div>

                @if(!empty($promocionResultado))
                    <div class="op-promocion-resultado">
                        <h3>Resultado de la última promoción</h3>

                        <div class="op-promocion-indicadores">
                            @foreach([
                                'creados' => 'Estudiantes creados',
                                'actualizados' => 'Actualizados',
                                'ya_promocionados' => 'Ya promocionados',
                                'excluidos' => 'No promocionados',
                                'acudientes_copiados' => 'Acudientes copiados',
                                'documentos_copiados' => 'Documentos copiados',
                                'fotografias_copiadas' => 'Fotografías copiadas',
                            ] as $clave => $titulo)
                                <div class="op-promocion-indicador">
                                    <span>{{ $titulo }}</span>
                                    <strong>
                                        {{ $promocionResultado[$clave] ?? 0 }}
                                    </strong>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

            </div>

            <div class="op-card-footer">
                <button
                    type="button"
                    wire:click="prepararEquivalenciasPromocion"
                    wire:loading.attr="disabled"
                    class="op-btn-save"
                >
                    <span wire:loading.remove wire:target="prepararEquivalenciasPromocion">
                        Preparar promoción
                    </span>

                    <span wire:loading wire:target="prepararEquivalenciasPromocion">
                        Preparando...
                    </span>
                </button>
            </div>
        </div>
    @endif







    <x-filament::modal
        id="modal-promocion-equivalencias"
        width="4xl"
        :close-by-clicking-away="false"
        :close-by-escaping="false"
    >
        <x-slot name="heading">
            Promoción de estudiantes
        </x-slot>

        <x-slot name="description">
            Revise las equivalencias entre los grados de los
            periodos seleccionados antes de continuar.
        </x-slot>

        <div class="op-promocion-periodos">
            <div>
                <span>Periodo origen</span>
                <strong>
                    {{ $promocionPeriodos[$promocionPeriodoOrigen] ?? '—' }}
                </strong>
            </div>

            <div style="font-size:24px; color:#991b1b;">
                →
            </div>

            <div>
                <span>Periodo destino</span>
                <strong>
                    {{ $promocionPeriodos[$promocionPeriodoDestino] ?? '—' }}
                </strong>
            </div>
        </div>

        <div class="op-promocion-aviso">
            Revise cada grado destino. Seleccione
            <strong>No promocionar</strong> para los grados
            cuyos estudiantes no deban trasladarse.
        </div>

        <div class="op-promocion-equivalencia op-promocion-cabecera">
            <div>Grado origen</div>
            <div>Grado destino</div>
        </div>

        <div class="op-promocion-scroll">

            @foreach($promocionEquivalencias as $index => $fila)

                <div
                    class="op-promocion-equivalencia"
                    wire:key="promocion-equivalencia-{{ $index }}"
                >
                    <div class="op-promocion-grado">
                        {{ $fila['descripcion_origen'] }}
                    </div>

                    <div>
                        <select
                            wire:model.live="promocionEquivalencias.{{ $index }}.grado_destino"
                            class="op-input-desc"
                            wire:loading.attr="disabled"
                        >
                            <option value="">
                                Seleccione destino...
                            </option>

                            <option value="__no_promocionar__">
                                No promocionar
                            </option>

                            @foreach($promocionGradosDestino as $valor => $nombre)
                                @if($valor !== '__todos__')
                                    <option value="{{ $valor }}">
                                        {{ $nombre }}
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                </div>

            @endforeach

        </div>

        @if(!empty($promocionResumen))

            <div class="op-promocion-resultado">

                <h3>Resumen previo de promoción</h3>

                <div class="op-promocion-indicadores">
                    @foreach([
                        'total_estudiantes' => 'Estudiantes encontrados',
                        'nuevos' => 'Nuevos registros',
                        'existentes' => 'Existentes en destino',
                        'ya_promocionados' => 'Ya promocionados',
                        'excluidos' => 'No promocionar',
                    ] as $clave => $titulo)

                        <div class="op-promocion-indicador">
                            <span>{{ $titulo }}</span>
                            <strong>
                                {{ $promocionResumen[$clave] ?? 0 }}
                            </strong>
                        </div>

                    @endforeach

                    <div class="op-promocion-indicador">
                        <span>Inconsistencias</span>

                        <strong style="color:{{ empty($promocionResumen['inconsistencias']) ? '#15803d' : '#b91c1c' }};">
                            {{ count($promocionResumen['inconsistencias'] ?? []) }}
                        </strong>
                    </div>
                </div>

                @if(!empty($promocionResumen['inconsistencias']))

                    <div class="op-promocion-error">
                        <strong>Inconsistencias encontradas</strong>

                        <ul>
                            @foreach($promocionResumen['inconsistencias'] as $inconsistencia)
                                <li>{{ $inconsistencia }}</li>
                            @endforeach
                        </ul>
                    </div>

                @else

                    <div class="op-promocion-exito">
                        Validación completada sin inconsistencias.
                    </div>

                @endif

            </div>

        @endif

        <x-slot name="footerActions">

            <x-filament::button
                color="gray"
                x-on:click="$dispatch('close-modal', { id: 'modal-promocion-equivalencias' })"
                wire:loading.attr="disabled"
            >
                Cancelar
            </x-filament::button>

            <x-filament::button
                color="gray"
                wire:click="revisarPromocion"
                wire:loading.attr="disabled"
            >
                Revisar promoción
            </x-filament::button>

            @if(
                !empty($promocionResumen)
                && empty($promocionResumen['inconsistencias'])
                && (
                    ($promocionResumen['nuevos'] ?? 0)
                    + ($promocionResumen['existentes'] ?? 0)
                ) > 0
            )
                <x-filament::button
                    color="danger"
                    wire:click="ejecutarPromocion"
                    wire:confirm="¿Está seguro de realizar la promoción de los estudiantes seleccionados al periodo destino?"
                    wire:loading.attr="disabled"
                    wire:target="ejecutarPromocion"
                >
                    <span wire:loading.remove wire:target="ejecutarPromocion">
                        Ejecutar promoción
                    </span>

                    <span wire:loading wire:target="ejecutarPromocion">
                        Promocionando estudiantes...
                    </span>
                </x-filament::button>
            @endif

        </x-slot>

        </x-filament::modal>

    </div>

</x-filament-panels::page>