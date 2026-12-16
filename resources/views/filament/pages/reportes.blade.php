<x-filament-panels::page>
    <style>
        /* =========================================================
           DISTRIBUCIÓN PRINCIPAL Y TARJETAS
        ========================================================= */
        .fi-main:has(.reportes-page) {
            max-width: none !important;
        }

        .reportes-page, .reportes-page * {
            box-sizing: border-box;
        }

        .reportes-page {
            display: flex;
            flex-direction: column;
            gap: 14px;
            width: 100%;
            min-width: 0;
            color: #334155;
            font-size: 13px;
        }

        .reportes-page [x-cloak] {
            display: none !important;
        }

        .reportes-card {
            min-width: 0;
            max-width: 100%;
            background: #fff;
            border: 1px solid #dfe5ec;
            border-radius: 12px;
            box-shadow: 0 1px 2px rgba(15,23,42,.03);
        }

        .reportes-panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            padding: 12px 16px;
            border-bottom: 1px solid #e5eaf0;
        }

        .reportes-panel-title {
            margin: 0;
            font-size: 16px;
            font-weight: 800;
            color: #111827;
        }

        .reportes-panel-body {
            padding: 16px;
            min-width: 0;
        }

        .reportes-contexto {
            display: grid;
            grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 14px;
            padding: 12px 16px;
            margin-bottom: 16px;
            background: #f8fafc;
            border: 1px solid #e4e9ef;
            border-radius: 8px;
        }

        .reportes-contexto span, .reportes-indicador span {
            display: block;
            color: #64748b;
            font-size: 12px;
            margin-bottom: 4px;
        }

        .reportes-contexto strong {
            font-size: 15px;
            color: #1e293b;
            font-weight: 800;
        }

        .reportes-contexto .reportes-periodo {
            color: #991b1b;
        }

        /* =========================================================
           SELECTOR Y FILTROS
        ========================================================= */
        .reportes-field {
            min-width: 0;
        }

        .reportes-label {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 700;
            color: #475569;
        }

        .reportes-required, .reportes-error {
            color: #dc2626;
        }

        .reportes-error {
            margin: 5px 0 0;
            font-size: 12px;
        }

        .reportes-input, .reportes-selector {
            width: 100%;
            height: 40px;
            padding: 0 12px;
            border: 1px solid #d7dee7;
            border-radius: 7px;
            background: #fff;
            color: #1e293b;
            font-size: 13px;
            outline: none;
        }

        .reportes-input:focus, .reportes-selector:focus {
            border-color: #b91c1c;
            box-shadow: 0 0 0 3px rgba(185,28,28,.07);
        }

        .reportes-search {
            position: relative;
        }

        .reportes-selector {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            text-align: left;
            cursor: pointer;
        }

        .reportes-selector span {
            flex: 1;
        }

        .reportes-selector svg {
            width: 17px;
            height: 17px;
            color: #64748b;
            flex-shrink: 0;
        }

        .reportes-search-results {
            position: absolute;
            top: calc(100% + 5px);
            left: 0;
            right: 0;
            z-index: 50;
            padding: 8px;
            border: 1px solid #dbe2ea;
            border-radius: 8px;
            background: #fff;
            box-shadow: 0 12px 28px rgba(15,23,42,.12);
        }

        .reportes-options {
            max-height: 220px;
            overflow: auto;
            margin-top: 6px;
        }

        .reportes-option {
            display: block;
            width: 100%;
            padding: 10px 12px;
            border: 0;
            border-radius: 5px;
            background: #fff;
            text-align: left;
            cursor: pointer;
        }

        .reportes-option:hover {
            background: #f8fafc;
        }

        .reportes-option-active {
            background: #fff1f2;
            color: #991b1b;
            font-weight: 700;
        }

        .reportes-filtros {
            display: grid;
            grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 14px;
            margin-top: 16px;
        }

        .reportes-tipo {
            grid-column: 1 / -1;
        }

        .reportes-radios {
            display: flex;
            flex-wrap: wrap;
            gap: 12px 24px;
        }

        .reportes-radios label {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }

        .reportes-radios input {
            accent-color: #c81020;
            color: #c81020;
        }

        .reportes-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 16px;
        }

        /* =========================================================
           BOTONES
        ========================================================= */
        .reportes-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 38px;
            padding: 0 16px;
            border: 1px solid transparent;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
            transition: .15s ease;
            color: #fff;
        }

        .reportes-btn svg {
            width: 17px;
            height: 17px;
        }

        .reportes-btn-primary {
            background: #c81020;
        }

        .reportes-btn-primary:hover {
            background: #a90d19;
        }

        .reportes-btn-excel {
            background: #15803d;
        }

        .reportes-btn-excel:hover:not(:disabled) {
            background: #166534;
        }

        .reportes-btn:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        /* =========================================================
           VISTA PREVIA E INDICADORES
        ========================================================= */
        .reportes-placeholder {
            min-height: 180px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 20px;
            text-align: center;
            color: #64748b;
        }

        .reportes-placeholder svg {
            width: 38px;
            height: 38px;
            color: #94a3b8;
        }

        .reportes-encabezado {
            text-align: center;
            padding: 6px 0 18px;
        }

        .reportes-encabezado h3 {
            margin: 0 0 5px;
            font-size: 19px;
            font-weight: 800;
            color: #111827;
        }

        .reportes-encabezado h4 {
            margin: 0 0 5px;
            font-size: 15px;
            font-weight: 800;
            color: #334155;
        }

        .reportes-encabezado p {
            margin: 0;
            color: #64748b;
        }

        .reportes-indicadores {
            display: grid;
            grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 12px;
            margin-bottom: 14px;
        }

        .reportes-indicador {
            padding: 12px 14px;
            border: 1px solid #e4e9ef;
            border-radius: 9px;
            background: #f8fafc;
        }

        .reportes-indicador strong {
            display: block;
            font-size: 20px;
            font-weight: 800;
            color: #0f172a;
        }

        .reportes-indicador-verde {
            background: #f3fcf7;
        }

        .reportes-page .reportes-verde {
            color: #15803d;
        }

        /* =========================================================
           TABLA DETALLADA Y TOTALES
        ========================================================= */
        .reportes-table-wrap {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            max-height: 340px;
            overflow: auto;
            scrollbar-width: thin;
            overscroll-behavior-inline: contain;
            border: 1px solid #e4e9ef;
            border-radius: 8px;
        }

        .reportes-table {
            width: max-content;
            min-width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 12px;
            color: #334155;
        }

        .reportes-table th {
            position: sticky;
            top: 0;
            z-index: 1;
            background: #f8fafc;
            color: #475569;
            font-size: 11px;
            font-weight: 800;
            text-align: left;
        }

        .reportes-table th, .reportes-table td {
            padding: 10px 9px;
            border-bottom: 1px solid #edf1f5;
            white-space: nowrap;
        }

        .reportes-table tbody tr:nth-child(even) {
            background: #fbfcfd;
        }

        .reportes-table tbody tr:hover {
            background: #f8fafc;
        }

        .reportes-table .reportes-money {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        .reportes-table .reportes-center {
            text-align: center;
        }

        .reportes-total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            background: #f3fcf7;
            border: 1px solid #dcefe3;
            border-radius: 7px;
            margin-top: 10px;
            font-weight: 800;
        }

        .reportes-total strong {
            color: #15803d;
            font-size: 17px;
        }

        /* =========================================================
           RESÚMENES DESPLEGABLES
        ========================================================= */
        .reportes-resumenes {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 16px;
        }

        .reportes-resumen {
            border: 1px solid #dfe5ec;
            border-radius: 8px;
            overflow: hidden;
        }

        .reportes-resumen summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 14px;
            background: #f8fafc;
            cursor: pointer;
            list-style: none;
            font-weight: 800;
        }

        .reportes-resumen summary::-webkit-details-marker {
            display: none;
        }

        .reportes-resumen summary svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
        }

        .reportes-resumen[open] summary svg {
            transform: rotate(180deg);
        }

        .reportes-resumen-body {
            padding: 12px;
            min-width: 0;
        }

        .reportes-resumen-body .reportes-table-wrap {
            max-height: 240px;
        }

        @media(max-width:650px) {
            .reportes-contexto, .reportes-filtros, .reportes-indicadores {
                grid-template-columns: 1fr;
            }

            .reportes-panel-body {
                padding: 12px;
            }

            .reportes-actions .reportes-btn {
                width: 100%;
            }

            .reportes-total {
                flex-wrap: wrap;
            }

        }

        /* =========================================================
        REVERSIÓN DE IMPORTACIONES BANCARIAS
        ========================================================= */

        .reportes-accion-reversar {
            padding: 4px 8px;
            border: 0;
            background: transparent;
            color: #b91c1c;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .reportes-accion-reversar:hover:not(:disabled) {
            color: #991b1b;
            text-decoration: underline;
        }

        .reportes-accion-reversar:disabled {
            opacity: .5;
            cursor: not-allowed;
        }

        .reportes-estado-completada {
            color: #15803d;
            font-weight: 700;
        }

        .reportes-estado-reversada {
            color: #b91c1c;
            font-weight: 700;
        }

        .reportes-estado-interrumpida,
        .reportes-estado-procesando {
            color: #b45309;
            font-weight: 700;
        }

        .reportes-estado-historica {
            color: #64748b;
        }

        .reportes-auditoria-bancaria {
            margin-top: 5px;
            max-width: 320px;
            white-space: normal;
            overflow-wrap: anywhere;
            font-size: 11px;
            color: #64748b;
        }

        /* =========================================================
        MODAL DE REVERSIÓN BANCARIA
        ========================================================= */

        .reportes-modal-fondo {
            position: fixed;
            inset: 0;
            z-index: 100;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(15, 23, 42, .55);
        }

        .reportes-modal {
            width: 100%;
            max-width: 620px;
            max-height: 90vh;
            overflow-y: auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, .25);
        }

        .reportes-modal-titulo {
            color: #991b1b;
            font-size: 18px;
            font-weight: 800;
        }

        .reportes-modal-advertencia {
            margin: 16px 0;
            padding: 12px;
            border: 1px solid #fecaca;
            border-radius: 8px;
            background: #fef2f2;
            color: #991b1b;
            line-height: 1.6;
        }

        .reportes-modal-archivo {
            margin-bottom: 16px;
            overflow-wrap: anywhere;
        }

        .reportes-modal-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px 12px;
            border: 1px solid #d7dee7;
            border-radius: 7px;
            resize: vertical;
            font-size: 13px;
            color: #1e293b;
            background: #fff;
        }

        .reportes-modal-textarea:focus {
            outline: none;
            border-color: #b91c1c;
            box-shadow: 0 0 0 3px rgba(185, 28, 28, .07);
        }

        .reportes-modal-botones {
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px;
            padding: 14px 16px;
            border-top: 1px solid #e5eaf0;
        }

        .reportes-btn-cancelar {
            background: #fff;
            border-color: #d7dee7;
            color: #475569;
        }

        .reportes-btn-cancelar:hover:not(:disabled) {
            background: #f1f5f9;
        }


        /* Selectores de grado y curso de listados académicos */
        select#listado-grado,
        select#listado-curso {
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px 16px;
            padding-right: 36px;
        }

        select#listado-curso:disabled {
            background-color: #f1f5f9;
            opacity: .65;
            cursor: not-allowed;
        }
    </style>


    <div class="reportes-page">
        {{-- TARJETA 1: GENERACIÓN DE REPORTES --}}
        <section class="reportes-card">
            <div class="reportes-panel-header">
                <h2 class="reportes-panel-title">Generación de reportes</h2>
            </div>
            <div class="reportes-panel-body">
                <div class="reportes-contexto">
                    <div>
                        <span>Sede</span>
                        <strong>{{ $nombreSede ?: 'Sin sede activa' }}</strong>
                    </div>
                    <div>
                        <span>Periodo lectivo</span>
                        <strong class="reportes-periodo">{{ $nombrePeriodo ?: 'Sin periodo activo' }}</strong>
                    </div>
                </div>
                <div
                    class="reportes-field reportes-search"
                    x-data="{
                        abierto: false,
                        busqueda: '',
                        reportes: @js($this->getReportesDisponibles()),
                        seleccionado: $wire.entangle('reporteSeleccionado').live
                    }"
                    x-on:click.outside="abierto=false"
                    x-on:keydown.escape="abierto=false"
                >
                    <label class="reportes-label" for="reportes-selector">Seleccionar reporte</label>
                    <button
                        id="reportes-selector"
                        type="button"
                        class="reportes-selector"
                        x-on:click="
                            abierto = !abierto;
                            busqueda = '';
                            if (abierto) $nextTick(() => $refs.buscar.focus())
                        "
                        x-bind:aria-expanded="abierto"
                    >
                        <x-heroicon-o-magnifying-glass />
                        <span x-text="reportes[seleccionado] || 'Seleccione un reporte...' ">
                        </span>
                        <x-heroicon-o-chevron-down />
                    </button>
                    <div class="reportes-search-results" x-show="abierto" x-cloak>
                        <input
                            class="reportes-input"
                            type="search"
                            x-ref="buscar"
                            x-model="busqueda"
                            placeholder="Buscar reporte..."
                            aria-label="Buscar reporte"
                        >
                        <div class="reportes-options">
                            <template
                                x-for="[clave,nombre] in Object.entries(reportes).filter(
                                    ([clave,nombre]) => nombre.toLowerCase().includes(busqueda.toLowerCase())
                                )"
                                :key="clave"
                            >
                                <button
                                    type="button"
                                    class="reportes-option"
                                    :class="{'reportes-option-active':seleccionado===clave}"
                                    x-on:click="seleccionado=clave; abierto=false"
                                    x-text="nombre"
                                >
                                </button>
                            </template>
                            <div x-show="!Object.values(reportes).some(nombre => nombre.toLowerCase().includes(busqueda.toLowerCase()))">No se encontraron reportes.</div>
                        </div>
                    </div>
                </div>
                {{-- FILTROS: RESUMEN DE INGRESOS --}}
                @if ($reporteSeleccionado === 'resumen_ingresos')
                    <div class="reportes-filtros">
                        <div class="reportes-field">
                            <label class="reportes-label" for="reportes-desde">
                                Fecha desde <span class="reportes-required">*</span>
                            </label>
                            <input id="reportes-desde" class="reportes-input" type="date" wire:model.live="fechaDesde">
                            @error('fechaDesde')
                                <p class="reportes-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="reportes-field">
                            <label class="reportes-label" for="reportes-hasta">
                                Fecha hasta <span class="reportes-required">*</span>
                            </label>
                            <input id="reportes-hasta" class="reportes-input" type="date" wire:model.live="fechaHasta">
                            @error('fechaHasta')
                                <p class="reportes-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <fieldset class="reportes-tipo">
                            <legend class="reportes-label">Tipo de ingresos</legend>
                            <div class="reportes-radios">
                                <label>
                                    <input type="radio" wire:model.live="tipoIngresos" value="internos">
                                    Ingresos internos
                                </label>
                                <label>
                                    <input type="radio" wire:model.live="tipoIngresos" value="externos">
                                    Ingresos externos
                                </label>
                            </div>
                            @error('tipoIngresos')
                                <p class="reportes-error">{{ $message }}</p>
                            @enderror
                        </fieldset>
                    </div>
                    <div class="reportes-actions">
                        <button
                            type="button"
                            class="reportes-btn reportes-btn-primary"
                            wire:click="generarResumenIngresos"
                            wire:loading.attr="disabled"
                            wire:target="generarResumenIngresos"
                            @disabled(!$sede_id || !$periodo_lectivo_id)
                        >
                            <x-heroicon-o-eye />
                            <span wire:loading.remove wire:target="generarResumenIngresos">Generar vista previa</span>
                            <span wire:loading wire:target="generarResumenIngresos">Generando...</span>
                        </button>
                    </div>
                                @endif

                {{-- FILTROS: HISTORIAL DE OPERACIONES BANCARIAS --}}
                @if ($reporteSeleccionado === 'historial_bancario')
                    <div class="reportes-filtros">
                        <div class="reportes-field">
                            <label class="reportes-label" for="historial-bancario-desde">
                                Fecha desde <span class="reportes-required">*</span>
                            </label>

                            <input
                                id="historial-bancario-desde"
                                class="reportes-input"
                                type="date"
                                wire:model.live="fechaDesdeHistorialBancario"
                            >

                            @error('fechaDesdeHistorialBancario')
                                <p class="reportes-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="reportes-field">
                            <label class="reportes-label" for="historial-bancario-hasta">
                                Fecha hasta <span class="reportes-required">*</span>
                            </label>

                            <input
                                id="historial-bancario-hasta"
                                class="reportes-input"
                                type="date"
                                wire:model.live="fechaHastaHistorialBancario"
                            >

                            @error('fechaHastaHistorialBancario')
                                <p class="reportes-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="reportes-actions">
                        <button
                            type="button"
                            class="reportes-btn reportes-btn-primary"
                            wire:click="generarHistorialBancario"
                            wire:loading.attr="disabled"
                            wire:target="generarHistorialBancario"
                            @disabled(!$sede_id || !$periodo_lectivo_id)
                        >
                            <x-heroicon-o-eye />

                            <span
                                wire:loading.remove
                                wire:target="generarHistorialBancario"
                            >
                                Generar vista previa
                            </span>

                            <span
                                wire:loading
                                wire:target="generarHistorialBancario"
                            >
                                Generando...
                            </span>
                        </button>
                    </div>
                @endif


                {{-- FILTROS: LISTADOS ACADÉMICOS --}}
                @if (in_array($reporteSeleccionado, ['listado_estudiantes', 'listado_acudientes'], true))

                    <div class="reportes-filtros">

                        <div class="reportes-field">
                            <label class="reportes-label" for="listado-grado">
                                Grado
                            </label>

                            <select
                                id="listado-grado"
                                class="reportes-input"
                                wire:model.live="gradoListadoAcademico"
                            >
                                <option value="">Todos los grados</option>

                                @foreach ($this->getGradosListadoAcademico() as $valor => $nombre)
                                    <option value="{{ $valor }}">
                                        {{ $nombre }}
                                    </option>
                                @endforeach
                            </select>

                            @error('gradoListadoAcademico')
                                <p class="reportes-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="reportes-field">
                            <label class="reportes-label" for="listado-curso">
                                Curso
                            </label>

                            <select
                                id="listado-curso"
                                class="reportes-input"
                                wire:model.live="cursoListadoAcademico"
                                wire:key="listado-curso-{{ $gradoListadoAcademico }}"
                                @disabled($gradoListadoAcademico === '')
                            >
                                <option value="">Todos los cursos</option>

                                @foreach ($this->getCursosListadoAcademico() as $valor => $nombre)
                                    <option value="{{ $valor }}">
                                        {{ $nombre }}
                                    </option>
                                @endforeach
                            </select>

                            @error('cursoListadoAcademico')
                                <p class="reportes-error">{{ $message }}</p>
                            @enderror
                        </div>

                    </div>

                    <div class="reportes-actions">
                        <button
                            type="button"
                            class="reportes-btn reportes-btn-primary"
                            wire:click="generarListadoAcademico"
                            wire:loading.attr="disabled"
                            @disabled(!$sede_id || !$periodo_lectivo_id)
                        >
                            <x-heroicon-o-eye />

                            <span
                                wire:loading.remove
                                wire:target="generarListadoAcademico"
                            >
                                Generar vista previa
                            </span>

                            <span
                                wire:loading
                                wire:target="generarListadoAcademico"
                            >
                                Generando...
                            </span>
                        </button>
                    </div>

                @endif




        {{-- CONFIGURACIÓN: ESTUDIANTES MATRICULADOS --}}
        @if ($reporteSeleccionado === 'estudiantes_matriculados')

            <div class="reportes-filtros">
                <div class="reportes-field">
                    <label class="reportes-label" for="matriculados-desde">
                        Fecha desde <span class="reportes-required">*</span>
                    </label>

                    <input
                        id="matriculados-desde"
                        class="reportes-input"
                        type="date"
                        wire:model.live="fechaDesdeEstudiantesMatriculados"
                    >

                    @error('fechaDesdeEstudiantesMatriculados')
                        <p class="reportes-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="reportes-field">
                    <label class="reportes-label" for="matriculados-hasta">
                        Fecha hasta <span class="reportes-required">*</span>
                    </label>

                    <input
                        id="matriculados-hasta"
                        class="reportes-input"
                        type="date"
                        wire:model.live="fechaHastaEstudiantesMatriculados"
                    >

                    @error('fechaHastaEstudiantesMatriculados')
                        <p class="reportes-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="reportes-actions">
                <button
                    type="button"
                    class="reportes-btn reportes-btn-primary"
                    wire:click="generarEstudiantesMatriculados"
                    wire:loading.attr="disabled"
                    wire:target="generarEstudiantesMatriculados"
                    @disabled(!$sede_id || !$periodo_lectivo_id)
                >
                    <x-heroicon-o-eye />

                    <span
                        wire:loading.remove
                        wire:target="generarEstudiantesMatriculados"
                    >
                        Generar vista previa
                    </span>

                    <span
                        wire:loading
                        wire:target="generarEstudiantesMatriculados"
                    >
                        Generando...
                    </span>
                </button>
            </div>
        @endif

            </div>
        </section>

        {{-- TARJETA 2: VISTA PREVIA DEL RESUMEN DE INGRESOS --}}
        @if ($reporteSeleccionado === 'resumen_ingresos')
            <section class="reportes-card">
                <div class="reportes-panel-header">
                    <h2 class="reportes-panel-title">Vista previa del reporte</h2>
                        {{-- Exportar resumen de ingresos a Excel --}}
                        <button
                            type="button"
                            class="reportes-btn reportes-btn-excel"
                            wire:click="exportarResumenIngresos"
                            wire:loading.attr="disabled"
                            wire:target="exportarResumenIngresos,generarResumenIngresos"
                            @disabled($resultadoResumenIngresos === null)
                            title="Exportar resumen de ingresos a Excel"
                        >
                            <x-heroicon-o-arrow-down-tray
                                wire:loading.remove
                                wire:target="exportarResumenIngresos"
                            />

                            <x-filament::loading-indicator
                                wire:loading
                                wire:target="exportarResumenIngresos"
                                class="h-5 w-5"
                            />

                            <span
                                wire:loading.remove
                                wire:target="exportarResumenIngresos"
                            >
                                Exportar a Excel
                            </span>

                            <span
                                wire:loading
                                wire:target="exportarResumenIngresos"
                            >
                                Exportando...
                            </span>
                        </button>
                </div>
                <div class="reportes-panel-body">
                    @if ($resultadoResumenIngresos === null)
                        <div class="reportes-placeholder">
                            <x-heroicon-o-document-chart-bar />
                            <p>Seleccione los parámetros y genere la vista previa del reporte.</p>
                        </div>
                    @else
                        @php
                            $contexto = $resultadoResumenIngresos['contexto'];
                            $registros = $resultadoResumenIngresos['registros'];
                            $total = $resultadoResumenIngresos['total_ingresos'];

                            $resumenes = [
                                [
                                    'titulo' => 'Resumen por conceptos de pago',
                                    'columna' => 'Código / Concepto',
                                    'filas' => collect($resultadoResumenIngresos['resumen_conceptos'])
                                        ->map(fn ($fila) => [
                                            'nombre' => $fila['codigo'].' - '.$fila['concepto'],
                                            'cantidad_registros' => $fila['cantidad_registros'],
                                            'total_ingresos' => $fila['total_ingresos'],
                                        ]),
                                ],
                                [
                                    'titulo' => 'Resumen por métodos de pago',
                                    'columna' => 'Método de pago',
                                    'filas' => collect($resultadoResumenIngresos['resumen_metodos_pago'])
                                        ->map(fn ($fila) => [
                                            'nombre' => $fila['metodo_pago'],
                                            'cantidad_registros' => $fila['cantidad_registros'],
                                            'total_ingresos' => $fila['total_ingresos'],
                                        ]),
                                ],
                                [
                                    'titulo' => 'Resumen por operario',
                                    'columna' => 'Usuario',
                                    'filas' => collect($resultadoResumenIngresos['resumen_usuarios'])
                                        ->map(fn ($fila) => [
                                            'nombre' => $fila['usuario'],
                                            'cantidad_registros' => $fila['cantidad_registros'],
                                            'total_ingresos' => $fila['total_ingresos'],
                                        ]),
                                ],
                            ];

                            $moneda = fn ($valor) => '$ '.number_format($valor, 0, ',', '.');
                        @endphp

                        <div class="reportes-encabezado">
                            <h3>COLEGIO REMBRANDT</h3>
                            <h4>RESUMEN DE INGRESOS {{ strtoupper($contexto['tipo_ingresos']) }}</h4>
                            <p>{{ \Carbon\Carbon::parse($contexto['fecha_desde'])->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($contexto['fecha_hasta'])->format('d/m/Y') }} · {{ $nombreSede }} · {{ $nombrePeriodo }}</p>
                        </div>
                        <div class="reportes-indicadores">
                            <div class="reportes-indicador">
                                <span>Registros encontrados</span>
                                <strong>{{ $resultadoResumenIngresos['cantidad_registros'] }}</strong>
                            </div>
                            <div class="reportes-indicador reportes-indicador-verde">
                                <span>Total ingresos</span>
                                <strong class="reportes-verde">{{ $moneda($total) }}</strong>
                            </div>
                        </div>
                        {{-- DETALLE: orden de columnas del Excel original --}}
                        <div class="reportes-table-wrap" tabindex="0" role="region" aria-label="Detalle de ingresos">
                            <table class="reportes-table">
                                <thead>
                                    <tr>
                                        <th>FECHA</th>
                                        <th>RECIBO</th>
                                        <th>CÓDIGO</th>
                                        <th>DOCUMENTO</th>
                                        <th>NOMBRE DE ALUMNO</th>
                                        <th>CONCEPTO DE PAGO</th>
                                        <th class="reportes-money">VALOR</th>
                                        <th class="reportes-money">DCTO.</th>
                                        <th>CURSO</th>
                                        <th>CONSIGNACIÓN</th>
                                        <th>FECHA PAGO</th>
                                        <th>BANCO</th>
                                        <th>OPERARIO</th>
                                        <th class="reportes-center">N.º</th>
                                        <th>OBSERVACIONES</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($registros as $fila)
                                        <tr>
                                            <td>{{ $fila['fecha'] }}</td>
                                            <td>{{ $fila['recibo'] }}</td>
                                            <td>{{ $fila['codigo'] }}</td>
                                            <td>{{ $fila['documento'] ?? '' }}</td>
                                            <td>{{ $fila['nombre_alumno'] }}</td>
                                            <td>{{ $fila['concepto'] }}</td>
                                            <td class="reportes-money">{{ $moneda($fila['valor']) }}</td>
                                            <td class="reportes-money">{{ $moneda($fila['descuento']) }}</td>
                                            <td>{{ $fila['curso'] }}</td>
                                            <td>{{ $fila['consignacion'] }}</td>
                                            <td>{{ $fila['fecha_pago'] }}</td>
                                            <td>{{ $fila['banco'] }}</td>
                                            <td>{{ $fila['operario'] }}</td>
                                            <td class="reportes-center">{{ $fila['numero'] }}</td>
                                            <td>{{ $fila['observaciones'] ?? '' }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="15" class="reportes-center">
                                                No se encontraron ingresos para los parámetros seleccionados.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="reportes-total">
                            <span>TOTAL INGRESOS</span>
                            <strong>{{ $moneda($total) }}</strong>
                        </div>
                        {{-- TRES RESÚMENES INDEPENDIENTES --}}
                        <div class="reportes-resumenes">
                            @foreach ($resumenes as $resumen)
                                <details class="reportes-resumen" wire:key="reportes-resumen-{{ $loop->index }}">
                                    <summary>
                                        <span>{{ $resumen['titulo'] }}</span>
                                        <x-heroicon-o-chevron-down />
                                    </summary>
                                    <div class="reportes-resumen-body">
                                        <div class="reportes-table-wrap">
                                            <table class="reportes-table">
                                                <thead>
                                                    <tr>
                                                        <th>{{ $resumen['columna'] }}</th>
                                                        <th class="reportes-center">Registros</th>
                                                        <th class="reportes-money">Total ingresos</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse ($resumen['filas'] as $fila)
                                                        <tr>
                                                            <td>{{ $fila['nombre'] }}</td>
                                                            <td class="reportes-center">{{ $fila['cantidad_registros'] }}</td>
                                                            <td class="reportes-money">{{ $moneda($fila['total_ingresos']) }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="3" class="reportes-center">
                                                                No hay registros.
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="reportes-total">
                                            <span>TOTAL</span>
                                            <strong>{{ $moneda($resumen['filas']->sum('total_ingresos')) }}</strong>
                                        </div>
                                    </div>
                                </details>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        @endif

        {{-- VISTA PREVIA: HISTORIAL DE OPERACIONES BANCARIAS --}}
        @if ($reporteSeleccionado === 'historial_bancario')
            <section class="reportes-card">
                <div class="reportes-panel-header">
                    <h2 class="reportes-panel-title">
                        Vista previa del reporte
                    </h2>

                    <button
                        type="button"
                        class="reportes-btn reportes-btn-excel"
                        wire:click="exportarHistorialBancario"
                        wire:loading.attr="disabled"
                        wire:target="exportarHistorialBancario,generarHistorialBancario"
                        @disabled($resultadoHistorialBancario === null)
                        title="Exportar historial bancario a Excel"
                    >
                        <x-heroicon-o-arrow-down-tray
                            wire:loading.remove
                            wire:target="exportarHistorialBancario"
                        />

                        <x-filament::loading-indicator
                            wire:loading
                            wire:target="exportarHistorialBancario"
                            class="h-5 w-5"
                        />

                        <span
                            wire:loading.remove
                            wire:target="exportarHistorialBancario"
                        >
                            Exportar a Excel
                        </span>

                        <span
                            wire:loading
                            wire:target="exportarHistorialBancario"
                        >
                            Exportando...
                        </span>
                    </button>
                </div>

                <div class="reportes-panel-body">
                    @if ($resultadoHistorialBancario === null)
                        <div class="reportes-placeholder">
                            <x-heroicon-o-document-chart-bar />

                            <p>
                                Seleccione los parámetros y genere
                                la vista previa del reporte.
                            </p>
                        </div>
                    @else
                        @php
                            $contextoBancario = $resultadoHistorialBancario['contexto'];
                            $registrosBancarios = $resultadoHistorialBancario['registros'];
                        @endphp

                        <div class="reportes-encabezado">
                            <h3>COLEGIO REMBRANDT</h3>

                            <h4>HISTORIAL DE OPERACIONES BANCARIAS</h4>

                            <p>
                                {{ \Carbon\Carbon::parse($contextoBancario['fecha_desde'])->format('d/m/Y') }}
                                al
                                {{ \Carbon\Carbon::parse($contextoBancario['fecha_hasta'])->format('d/m/Y') }}
                                · {{ $nombreSede }} · {{ $nombrePeriodo }}
                            </p>
                        </div>

                        <div class="reportes-indicadores">
                            <div class="reportes-indicador">
                                <span>Exportaciones realizadas</span>

                                <strong>
                                    {{ $resultadoHistorialBancario['total_exportaciones'] }}
                                </strong>
                            </div>

                            <div class="reportes-indicador">
                                <span>Importaciones realizadas</span>

                                <strong>
                                    {{ $resultadoHistorialBancario['total_importaciones'] }}
                                </strong>
                            </div>
                        </div>

                        <div
                            class="reportes-table-wrap"
                            tabindex="0"
                            role="region"
                            aria-label="Historial de operaciones bancarias"
                        >
                            <table class="reportes-table">
                                <thead>
                                    <tr>
                                        <th>FECHA</th>
                                        <th>HORA</th>
                                        <th>USUARIO</th>
                                        <th>OPERACIÓN</th>
                                        <th>ESTADO</th>

                                        @if ($this->puedeReversarImportacionBancaria())
                                            <th class="reportes-center">ACCIÓN</th>
                                        @endif
                                    </tr>
                                </thead>

                                <tbody>
                                    @forelse ($registrosBancarios as $fila)
                                        <tr wire:key="historial-bancario-{{ $fila['id'] }}">
                                            <td>{{ $fila['fecha'] }}</td>
                                            <td>{{ $fila['hora'] }}</td>
                                            <td>{{ $fila['usuario'] }}</td>
                                            <td>{{ $fila['operacion'] }}</td>

                                            <td>
                                                @if ($fila['tipo_operacion'] === 'importacion')
                                                    @switch($fila['estado'])
                                                        @case('completada')
                                                            <span class="reportes-estado-completada">
                                                                Completada
                                                            </span>
                                                            @break

                                                        @case('reversada')
                                                            <span class="reportes-estado-reversada">
                                                                Reversada
                                                            </span>

                                                            <div class="reportes-auditoria-bancaria">
                                                                <div>
                                                                    Fecha: {{ $fila['reversado_en'] }}
                                                                </div>

                                                                <div>
                                                                    Usuario: {{ $fila['reversado_por'] ?? 'No disponible' }}
                                                                </div>

                                                                <div>
                                                                    Motivo: {{ $fila['motivo_reversion'] }}
                                                                </div>
                                                            </div>
                                                            @break

                                                        @case('interrumpida')
                                                            <span class="reportes-estado-interrumpida">
                                                                Interrumpida
                                                            </span>
                                                            @break

                                                        @case('procesando')
                                                            <span class="reportes-estado-procesando">
                                                                Procesando
                                                            </span>
                                                            @break

                                                        @case(null)
                                                            <span class="reportes-estado-historica">
                                                                Histórica
                                                            </span>
                                                            @break

                                                        @default
                                                            {{ $fila['estado'] }}
                                                    @endswitch
                                                @else
                                                    —
                                                @endif
                                            </td>

                                            @if ($this->puedeReversarImportacionBancaria())
                                                <td class="reportes-center">
                                                    @if ($fila['puede_reversarse'])
                                                        <button
                                                            type="button"
                                                            class="reportes-accion-reversar"
                                                            wire:click="abrirModalReversionBancaria({{ $fila['id'] }})"
                                                            wire:loading.attr="disabled"
                                                        >
                                                            Reversar
                                                        </button>
                                                    @elseif (
                                                        $fila['tipo_operacion'] === 'importacion'
                                                        && $fila['estado'] === 'procesando'
                                                    )
                                                        <button
                                                            type="button"
                                                            class="reportes-accion-reversar"
                                                            wire:click="recuperarImportacionesBancarias"
                                                            wire:confirm="¿Verificar las importaciones interrumpidas de toda la sede y periodo activos? Esta acción no anula pagos."
                                                            wire:loading.attr="disabled"
                                                        >
                                                            Recuperar
                                                        </button>
                                                    @else
                                                        —
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr>
                                            <td
                                                colspan="{{ $this->puedeReversarImportacionBancaria() ? 6 : 5 }}"
                                                class="reportes-center"
                                            >
                                                No se encontraron operaciones bancarias
                                                para los parámetros seleccionados.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="reportes-total">
                            <span>TOTAL OPERACIONES</span>

                            <strong>
                                {{ $resultadoHistorialBancario['cantidad_registros'] }}
                            </strong>
                        </div>
                    @endif
                </div>
            </section>
        @endif










        {{-- TARJETA: VISTA PREVIA DE LISTADOS ACADÉMICOS --}}
        @if (in_array($reporteSeleccionado, ['listado_estudiantes', 'listado_acudientes'], true))

            <section class="reportes-card">

                <div class="reportes-panel-header">

                    <h2 class="reportes-panel-title">
                        Vista previa del reporte
                    </h2>

                    <button
                        type="button"
                        class="reportes-btn reportes-btn-excel"
                        wire:click="exportarListadoAcademico"
                        wire:loading.attr="disabled"
                        @disabled($resultadoListadoAcademico === null)
                    >
                        <x-heroicon-o-arrow-down-tray
                            wire:loading.remove
                            wire:target="exportarListadoAcademico"
                        />

                        <x-filament::loading-indicator
                            wire:loading
                            wire:target="exportarListadoAcademico"
                            class="h-5 w-5"
                        />

                        <span
                            wire:loading.remove
                            wire:target="exportarListadoAcademico"
                        >
                            Exportar a Excel
                        </span>

                        <span
                            wire:loading
                            wire:target="exportarListadoAcademico"
                        >
                            Exportando...
                        </span>
                    </button>

                </div>

                <div class="reportes-panel-body">

                    @if ($resultadoListadoAcademico === null)

                        <div class="reportes-placeholder">
                            <x-heroicon-o-document-chart-bar />

                            <p>
                                Seleccione los filtros y genere
                                la vista previa del reporte.
                            </p>
                        </div>

                    @else

                        <div class="reportes-encabezado">

                            <h3>COLEGIO REMBRANDT</h3>

                            <h4>
                                {{ $reporteSeleccionado === 'listado_estudiantes'
                                    ? 'LISTADO DE ESTUDIANTES'
                                    : 'LISTADO DE ACUDIENTES' }}
                            </h4>

                            <p>
                                {{ $nombreSede }}
                                · {{ $nombrePeriodo }}
                                · Estudiantes activos
                            </p>

                        </div>

                        <div
                            class="reportes-table-wrap"
                            tabindex="0"
                            role="region"
                            aria-label="Listado académico"
                        >

                            <table class="reportes-table">

                                <thead>
                                    <tr>
                                        @foreach ($resultadoListadoAcademico['encabezados'] as $encabezado)
                                            <th style="white-space: nowrap;">
                                                {{ $encabezado }}
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>

                                <tbody>

                                    @forelse ($resultadoListadoAcademico['filas'] as $fila)

                                        <tr>
                                            @foreach ($fila as $valor)
                                                <td style="white-space: nowrap;">
                                                    {{ $valor }}
                                                </td>
                                            @endforeach
                                        </tr>

                                    @empty

                                        <tr>
                                            <td
                                                colspan="{{ count($resultadoListadoAcademico['encabezados']) }}"
                                                class="reportes-center"
                                            >
                                                No se encontraron estudiantes activos
                                                para los filtros seleccionados.
                                            </td>
                                        </tr>

                                    @endforelse

                                </tbody>

                            </table>

                        </div>

                        <div class="reportes-total">
                            <span>TOTAL ESTUDIANTES</span>

                            <strong>
                                {{ $resultadoListadoAcademico['total'] }}
                            </strong>
                        </div>

                    @endif

                </div>

            </section>

        @endif




        {{-- TARJETA: VISTA PREVIA DE ESTUDIANTES MATRICULADOS --}}
@if ($reporteSeleccionado === 'estudiantes_matriculados')
    <section class="reportes-card">

        <div class="reportes-panel-header">

            <h2 class="reportes-panel-title">
                Vista previa del reporte
            </h2>

            <button
                type="button"
                class="reportes-btn reportes-btn-excel"
                wire:click="exportarEstudiantesMatriculados"
                wire:loading.attr="disabled"
                wire:target="exportarEstudiantesMatriculados,generarEstudiantesMatriculados"
                @disabled($resultadoEstudiantesMatriculados === null)
                title="Exportar estudiantes matriculados a Excel"
            >
                <x-heroicon-o-arrow-down-tray
                    wire:loading.remove
                    wire:target="exportarEstudiantesMatriculados"
                />

                <x-filament::loading-indicator
                    wire:loading
                    wire:target="exportarEstudiantesMatriculados"
                    class="h-5 w-5"
                />

                <span
                    wire:loading.remove
                    wire:target="exportarEstudiantesMatriculados"
                >
                    Exportar a Excel
                </span>

                <span
                    wire:loading
                    wire:target="exportarEstudiantesMatriculados"
                >
                    Exportando...
                </span>
            </button>

        </div>

        <div class="reportes-panel-body">

            @if ($resultadoEstudiantesMatriculados === null)

                <div class="reportes-placeholder">
                    <x-heroicon-o-document-chart-bar />

                    <p>
                        Seleccione el rango de fechas y genere
                        la vista previa del reporte.
                    </p>
                </div>

            @else

                @php
                    $matriculados = $resultadoEstudiantesMatriculados;
                    $registros = $matriculados['registros'];
                    $resumenCursos = $matriculados['resumen_cursos'];
                    $totales = $matriculados['totales'];

                    $pendientes = $matriculados['pendientes_matricula'];
                    $totalesPendientes = $matriculados['totales_pendientes_matricula'];
                @endphp

                {{-- ENCABEZADO --}}
                <div class="reportes-encabezado">
                    <h3>COLEGIO REMBRANDT</h3>
                    <h4>ESTUDIANTES MATRICULADOS</h4>

                    <p>
                        {{ \Carbon\Carbon::parse($matriculados['contexto']['fecha_desde'])->format('d/m/Y') }}
                        al
                        {{ \Carbon\Carbon::parse($matriculados['contexto']['fecha_hasta'])->format('d/m/Y') }}
                        · {{ $nombreSede }} · {{ $nombrePeriodo }}
                    </p>
                </div>

                {{-- INDICADORES --}}
                <div class="reportes-indicadores">

                    <div class="reportes-indicador">
                        <span>Estudiantes nuevos</span>
                        <strong>{{ $totales['nuevos'] }}</strong>
                    </div>

                    <div class="reportes-indicador">
                        <span>Estudiantes antiguos</span>
                        <strong>{{ $totales['antiguos'] }}</strong>
                    </div>

                    <div class="reportes-indicador">
                        <span>Sin clasificar</span>

                        <strong style="color: #d97706;">
                            {{ $totales['sin_clasificar'] }}
                        </strong>

                        @if ($totales['sin_clasificar'] > 0)
                            <small style="color: #d97706;">
                                Campo Control vacío o por corregir.
                                Seleccione Nuevo o Antiguo.
                            </small>
                        @endif
                    </div>

                    <div class="reportes-indicador reportes-indicador-verde">
                        <span>Total matriculados</span>
                        <strong class="reportes-verde">
                            {{ $totales['total'] }}
                        </strong>
                    </div>

                </div>

                {{-- DETALLE DE ESTUDIANTES --}}
                <div
                    class="reportes-table-wrap"
                    tabindex="0"
                    role="region"
                    aria-label="Detalle de estudiantes matriculados"
                >
                    <table class="reportes-table">

                        <thead>
                            <tr>
                                <th>CÓDIGO</th>
                                <th>DOCUMENTO</th>
                                <th>ESTUDIANTE</th>
                                <th>GRADO</th>
                                <th>CURSO</th>
                                <th>FECHA MATRÍCULA</th>
                                <th>CONTROL</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($registros as $fila)
                                <tr>
                                    <td>{{ $fila['codigo'] }}</td>
                                    <td>{{ $fila['documento'] }}</td>
                                    <td>{{ $fila['estudiante'] }}</td>
                                    <td>{{ $fila['grado'] }}</td>
                                    <td>{{ $fila['curso'] }}</td>
                                    <td>{{ $fila['fecha_matricula'] }}</td>
                                    <td>
                                        @if (
                                            in_array(
                                                $fila['control'],
                                                [
                                                    'Estudiante nuevo',
                                                    'Estudiante antiguo',
                                                ],
                                                true
                                            )
                                        )
                                            {{ $fila['control_descripcion'] }}
                                        @else
                                            <span style="color: #d97706;">
                                                {{ $fila['control_descripcion'] }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="reportes-center">
                                        No se encontraron estudiantes matriculados
                                        para los parámetros seleccionados.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>

                    </table>
                </div>

                <div class="reportes-total">
                    <span>TOTAL ESTUDIANTES MATRICULADOS</span>
                    <strong>{{ $totales['total'] }}</strong>
                </div>

                {{-- RESUMEN POR GRADO Y CURSO --}}
                <div class="reportes-resumenes">

                    <details
                        class="reportes-resumen"
                        wire:key="resumen-estudiantes-matriculados"
                        open
                    >
                        <summary>
                            <span>Resumen por grado y curso</span>
                            <x-heroicon-o-chevron-down />
                        </summary>

                        <div class="reportes-resumen-body">

                            <div class="reportes-table-wrap">
                                <table class="reportes-table">

                                    <thead>
                                        <tr>
                                            <th>Grado</th>
                                            <th>Curso</th>
                                            <th class="reportes-center">Nuevos</th>
                                            <th class="reportes-center">Antiguos</th>
                                            <th class="reportes-center">Sin clasificar</th>
                                            <th class="reportes-center">Total</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        @forelse ($resumenCursos as $fila)
                                            <tr>
                                                <td>{{ $fila['grado'] }}</td>
                                                <td>{{ $fila['curso'] }}</td>

                                                <td class="reportes-center">
                                                    {{ $fila['nuevos'] }}
                                                </td>

                                                <td class="reportes-center">
                                                    {{ $fila['antiguos'] }}
                                                </td>

                                                <td class="reportes-center">
                                                    {{ $fila['sin_clasificar'] }}
                                                </td>

                                                <td class="reportes-center">
                                                    {{ $fila['total'] }}
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="6" class="reportes-center">
                                                    No hay registros.
                                                </td>
                                            </tr>
                                        @endforelse

                                        <tr>
                                            <td colspan="2">
                                                <strong>TOTAL</strong>
                                            </td>

                                            <td class="reportes-center">
                                                <strong>{{ $totales['nuevos'] }}</strong>
                                            </td>

                                            <td class="reportes-center">
                                                <strong>{{ $totales['antiguos'] }}</strong>
                                            </td>

                                            <td class="reportes-center">
                                                <strong>{{ $totales['sin_clasificar'] }}</strong>
                                            </td>

                                            <td class="reportes-center">
                                                <strong>{{ $totales['total'] }}</strong>
                                            </td>
                                        </tr>
                                    </tbody>

                                </table>
                            </div>

                        </div>
                    </details>

                </div>

                {{-- INACTIVOS Y RETIRADOS --}}
                        @if (
                            $matriculados['total_inactivos'] > 0
                            || $matriculados['total_retirados'] > 0
                        )
                            <div class="reportes-indicadores">

                                @if ($matriculados['total_inactivos'] > 0)
                                    <div class="reportes-indicador">
                                        <span>Inactivos</span>
                                        <strong>
                                            {{ $matriculados['total_inactivos'] }}
                                        </strong>
                                    </div>
                                @endif

                                @if ($matriculados['total_retirados'] > 0)
                                    <div class="reportes-indicador">
                                        <span>Retirados</span>
                                        <strong>
                                            {{ $matriculados['total_retirados'] }}
                                        </strong>
                                    </div>
                                @endif

                            </div>
                        @endif

                            {{-- PENDIENTES DE MATRÍCULA ELECTRÓNICA --}}
                            @if ($totalesPendientes['total'] > 0)

                                <div
                                    style="
                                        margin-top: 24px;
                                        padding: 16px;
                                        border: 1px solid #d97706;
                                        border-radius: 8px;
                                    "
                                >

                                    <h3
                                        style="
                                            color: #d97706;
                                            font-size: 16px;
                                            font-weight: 700;
                                            margin-bottom: 8px;
                                        "
                                    >
                                        Observaciones administrativas
                                    </h3>

                                    <p style="font-weight: 600;">
                                        {{ $totalesPendientes['total'] }}
                                        estudiantes pendientes de matrícula electrónica.
                                    </p>

                                    <p style="margin-top: 6px;">
                                        Tienen fecha de matrícula registrada,
                                        pero no tienen documento de matrícula electrónica.
                                    </p>

                                    <p style="margin-top: 6px;">
                                        Estos estudiantes no están incluidos en los
                                        {{ $totales['total'] }} estudiantes matriculados.
                                    </p>

                                    <div
                                        class="reportes-table-wrap"
                                        style="margin-top: 16px;"
                                    >
                                        <table class="reportes-table">

                                            <tbody>

                                                <tr>
                                                    <td>
                                                        Estudiantes nuevos pendientes
                                                    </td>

                                                    <td class="reportes-center">
                                                        <strong>
                                                            {{ $totalesPendientes['nuevos'] }}
                                                        </strong>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        Estudiantes antiguos pendientes
                                                    </td>

                                                    <td class="reportes-center">
                                                        <strong>
                                                            {{ $totalesPendientes['antiguos'] }}
                                                        </strong>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        Estudiantes pendientes con
                                                        Control vacío o por corregir
                                                    </td>

                                                    <td class="reportes-center">
                                                        <strong>
                                                            {{ $totalesPendientes['sin_clasificar'] }}
                                                        </strong>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>TOTAL PENDIENTES</strong>
                                                    </td>

                                                    <td class="reportes-center">
                                                        <strong>
                                                            {{ $totalesPendientes['total'] }}
                                                        </strong>
                                                    </td>
                                                </tr>

                                            </tbody>

                                        </table>
                                    </div>

                                    <details
                                        class="reportes-resumen"
                                        wire:key="pendientes-matricula-electronica"
                                        style="margin-top: 16px;"
                                    >

                                        <summary>
                                            <span>
                                                Ver detalles de los
                                                {{ $totalesPendientes['total'] }}
                                                estudiantes pendientes
                                            </span>

                                            <x-heroicon-o-chevron-down />
                                        </summary>

                                        <div class="reportes-resumen-body">

                                            <div class="reportes-table-wrap">

                                                <table class="reportes-table">

                                                    <thead>
                                                        <tr>
                                                            <th>CÓDIGO</th>
                                                            <th>ESTUDIANTE</th>
                                                            <th>FECHA MATRÍCULA</th>
                                                            <th>CONTROL</th>
                                                        </tr>
                                                    </thead>

                                                    <tbody>

                                                        @foreach ($pendientes as $fila)
                                                            <tr>
                                                                <td>
                                                                    {{ $fila['codigo'] }}
                                                                </td>

                                                                <td>
                                                                    {{ $fila['estudiante'] }}
                                                                </td>

                                                                <td>
                                                                    {{ $fila['fecha_matricula'] }}
                                                                </td>

                                                                <td>
                                                                    {{ $fila['control_descripcion'] }}
                                                                </td>
                                                            </tr>
                                                        @endforeach

                                                    </tbody>

                                                </table>

                                            </div>

                                        </div>

                                    </details>

                                </div>

                            @endif
                    @endif

                </div>

            </section>
        @endif








        {{-- MODAL: REVERSIÓN DE IMPORTACIÓN BANCARIA --}}
        @if (
            $reporteSeleccionado === 'historial_bancario'
            && $mostrarModalReversionBancaria
            && $importacionBancariaSeleccionada !== null
            && $this->puedeReversarImportacionBancaria()
        )
            <div
                class="reportes-modal-fondo"
                wire:key="modal-reversion-bancaria"
                x-data
                x-trap.noscroll="true"
            >
                <div
                    class="reportes-modal"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="titulo-reversion-bancaria"
                >
                    <div class="reportes-panel-header">
                        <h2
                            id="titulo-reversion-bancaria"
                            class="reportes-modal-titulo"
                        >
                            Reversar importación bancaria
                        </h2>
                    </div>

                    <div class="reportes-panel-body">

                        <div class="reportes-contexto">
                            <div>
                                <span>Sede</span>
                                <strong>{{ $nombreSede }}</strong>
                            </div>

                            <div>
                                <span>Periodo lectivo</span>

                                <strong class="reportes-periodo">
                                    {{ $nombrePeriodo }}
                                </strong>
                            </div>
                        </div>

                        <div class="reportes-modal-archivo">
                            <span class="reportes-label">
                                Archivo importado
                            </span>

                            <strong>
                                {{ $importacionBancariaSeleccionada['nombre_archivo'] ?? 'No disponible' }}
                            </strong>
                        </div>

                        <div class="reportes-contexto">
                            <div>
                                <span>Fecha de importación</span>

                                <strong>
                                    {{ $importacionBancariaSeleccionada['fecha'] }}
                                </strong>
                            </div>

                            <div>
                                <span>Usuario que importó</span>

                                <strong>
                                    {{ $importacionBancariaSeleccionada['usuario'] }}
                                </strong>
                            </div>
                        </div>

                        <div class="reportes-indicadores">
                            <div class="reportes-indicador">
                                <span>Pagos a reversar</span>

                                <strong>
                                    {{ $importacionBancariaSeleccionada['cantidad_pagos'] }}
                                </strong>
                            </div>

                            <div class="reportes-indicador">
                                <span>Total a reversar</span>

                                <strong class="reportes-estado-reversada">
                                    $ {{ number_format(
                                        $importacionBancariaSeleccionada['total_importado'],
                                        2,
                                        ',',
                                        '.'
                                    ) }}
                                </strong>
                            </div>
                        </div>

                        <div class="reportes-modal-advertencia">
                            <strong>Importante:</strong>

                            Se anularán los recibos correspondientes,
                            se restablecerá la cartera y los saldos
                            a favor afectados, y se habilitarán nuevamente
                            los números de pago para su importación.

                            Esta acción quedará registrada en el historial.
                        </div>

                        <div class="reportes-field">
                            <label
                                class="reportes-label"
                                for="motivo-reversion-bancaria"
                            >
                                Motivo de la reversión

                                <span class="reportes-required">*</span>
                            </label>

                            <textarea
                                id="motivo-reversion-bancaria"
                                class="reportes-modal-textarea"
                                wire:model="motivoReversionBancaria"
                                maxlength="1000"
                                placeholder="Indique el motivo de la reversión..."
                                wire:loading.attr="disabled"
                                wire:target="confirmarReversionBancaria"
                            ></textarea>

                            @error('motivoReversionBancaria')
                                <p class="reportes-error">
                                    {{ $message }}
                                </p>
                            @enderror
                        </div>

                    </div>

                    <div class="reportes-modal-botones">
                        <button
                            type="button"
                            class="reportes-btn reportes-btn-cancelar"
                            wire:click="cerrarModalReversionBancaria"
                            wire:loading.attr="disabled"
                            wire:target="confirmarReversionBancaria,cerrarModalReversionBancaria"
                        >
                            Cancelar
                        </button>

                        <button
                            type="button"
                            class="reportes-btn reportes-btn-primary"
                            wire:click="confirmarReversionBancaria"
                            wire:loading.attr="disabled"
                            wire:target="confirmarReversionBancaria,cerrarModalReversionBancaria"
                        >
                            <span
                                wire:loading.remove
                                wire:target="confirmarReversionBancaria"
                            >
                                Confirmar reversión
                            </span>

                            <span
                                wire:loading
                                wire:target="confirmarReversionBancaria"
                            >
                                Reversando...
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        @endif







    </div>
</x-filament-panels::page>