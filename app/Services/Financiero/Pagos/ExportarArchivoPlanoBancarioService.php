<?php

namespace App\Services\Financiero\Pagos;

use App\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExportarArchivoPlanoBancarioService
{
    /**
     * Consulta los estudiantes del contexto seleccionado
     * e identifica los registros que no pueden exportarse.
     *
     * No modifica datos ni reserva consecutivos.
     */
    public function validarEstudiantes(
        int $sedeId,
        int $periodoLectivoId
    ): array {
        $estudiantes = Student::query()
            ->with(['guardians' => function ($query) {
                $query->wherePivot('tipo', 'deudor_economico')
                    ->wherePivot('estado', 'activo');
            }])
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoLectivoId)
            ->where('estado', 'activo')
            ->orderBy('codigo')
            ->get();

        $validos = collect();
        $omitibles = collect();

        foreach ($estudiantes as $estudiante) {
            $deudor = $estudiante->guardians->first();

            $motivos = [];

            if (!$deudor) {
                $motivos[] = 'Sin deudor económico activo';
            }

            if (trim((string) $estudiante->documento) === '') {
                $motivos[] = 'Sin documento de identidad';
            }


            $codigo = trim((string) $estudiante->codigo);

            if ($codigo === '') {
                $motivos[] = 'Sin código institucional';
            } elseif (!ctype_digit($codigo)) {
                $motivos[] = 'El código institucional debe ser numérico';
            } elseif (strlen($codigo) > 8) {
                $motivos[] = 'El código institucional supera los 8 dígitos permitidos';
            }

            $registro = [
                'id' => (int) $estudiante->id,
                'codigo' => (string) $estudiante->codigo,
                'nombre' => trim(implode(' ', array_filter([
                    $estudiante->primer_nombre,
                    $estudiante->segundo_nombre,
                    $estudiante->primer_apellido,
                    $estudiante->segundo_apellido,
                ]))),
                'motivos' => $motivos,
            ];

            if ($motivos !== []) {
                $omitibles->push($registro);
            } else {
                $validos->push($registro);
            }
        }

        return [
            'total_estudiantes' => $estudiantes->count(),
            'total_validos' => $validos->count(),
            'total_omitibles' => $omitibles->count(),
            'validos' => $validos->all(),
            'omitibles' => $omitibles->all(),
        ];
    }


    /**
     * Prepara los registros bancarios válidos.
     *
     * No genera archivos ni consume consecutivos.
     */
    public function prepararRegistros(
        int $sedeId,
        int $periodoLectivoId,
        bool $omitirInvalidos = false,
        CarbonInterface|string|null $fechaCorte = null
    ): array {
        $validacion = $this->validarEstudiantes(
            $sedeId,
            $periodoLectivoId
        );

        if ($validacion['total_omitibles'] > 0 && !$omitirInvalidos) {
            return [
                'puede_generar' => false,
                'requiere_confirmacion' => true,
                'validacion' => $validacion,
                'registros' => [],
            ];
        }

        if ($validacion['total_validos'] === 0) {
            return [
                'puede_generar' => false,
                'requiere_confirmacion' => false,
                'validacion' => $validacion,
                'registros' => [],
            ];
        }

        $idsValidos = array_column($validacion['validos'], 'id');

        $estudiantes = Student::query()
            ->with(['guardians' => function ($query) {
                $query->wherePivot('tipo', 'deudor_economico')
                    ->wherePivot('estado', 'activo');
            }])
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoLectivoId)
            ->whereIn('id', $idsValidos)
            ->orderBy('codigo')
            ->get();

        $cartera = app(CarteraEstudianteService::class);
        $registros = [];

        foreach ($estudiantes as $estudiante) {
            $deudor = $estudiante->guardians->first();

            if (!$deudor) {
                throw new \RuntimeException(
                    'Un estudiante válido perdió su deudor económico durante la preparación.'
                );
            }

            $resumen = $cartera->obtenerResumen(
                (int) $estudiante->id,
                $sedeId,
                $periodoLectivoId,
                $fechaCorte
            );

            $valorPendiente = (float) $resumen['total_pendiente'];

            if ((int) round($valorPendiente) <= 0) {
                continue;
            }

            $registros[] = [
                'estudiante' => $estudiante,
                'deudor' => $deudor,
                'valor_pendiente' => $valorPendiente,
            ];
        }

        return [
            'puede_generar' => count($registros) > 0,
            'requiere_confirmacion' => false,
            'validacion' => $validacion,
            'registros' => $registros,
        ];
    }


    /**
     * Genera el contenido del archivo bancario TXT.
     *
     * Solo reserva consecutivos cuando todos los registros
     * están preparados y la omisión fue autorizada.
     */
    public function generarTxt(
        int $sedeId,
        int $periodoLectivoId,
        string $mes,
        int $anio,
        string $fechaVencimiento,
        bool $omitirInvalidos = false
    ): array {
        $mes = mb_strtoupper(trim($mes), 'UTF-8');

        $meses = [
            'ENERO', 'FEBRERO', 'MARZO', 'ABRIL',
            'MAYO', 'JUNIO', 'JULIO', 'AGOSTO',
            'SEPTIEMBRE', 'OCTUBRE',
            'NOVIEMBRE', 'DICIEMBRE',
        ];

        if (!in_array($mes, $meses, true)) {
            throw new \InvalidArgumentException(
                'El mes seleccionado no es válido.'
            );
        }

        if ($anio < 2000 || $anio > 2100) {
            throw new \InvalidArgumentException(
                'El año seleccionado no es válido.'
            );
        }

        $fecha = \Carbon\Carbon::createFromFormat(
            '!Y-m-d',
            $fechaVencimiento
        );

        if (
            !$fecha ||
            $fecha->format('Y-m-d') !== $fechaVencimiento
        ) {
            throw new \InvalidArgumentException(
                'La fecha de vencimiento no es válida.'
            );
        }

        $numeroMes = array_search($mes, $meses, true) + 1;
        $finMes = Carbon::create($anio, $numeroMes, 1)->endOfMonth()->endOfDay();
        $hoy = now()->endOfDay();
        $fechaCorte = $finMes->lt($hoy) ? $finMes : $hoy;

        $preparacion = $this->prepararRegistros(
            $sedeId,
            $periodoLectivoId,
            $omitirInvalidos,
            $fechaCorte
        );

        if (!$preparacion['puede_generar']) {
            return [
                'generado' => false,
                'requiere_confirmacion' =>
                    $preparacion['requiere_confirmacion'],
                'validacion' => $preparacion['validacion'],
                'contenido' => null,
            ];
        }

        $registros = $preparacion['registros'];

        // Construimos primero todas las líneas de prueba.
        // Así verificamos los datos antes de consumir consecutivos.
        foreach ($registros as $registro) {
            $this->construirLinea(
                1,
                $registro['estudiante'],
                $registro['deudor'],
                $registro['valor_pendiente'],
                $mes,
                $anio,
                $fechaVencimiento
            );
        }


        $resultadoConstruccion = DB::transaction(function () use (
            $registros,
            $mes,
            $anio,
            $fechaVencimiento
        ) {
            $consecutivos = $this->reservarConsecutivos(
                count($registros)
            );

            $lineas = [];

            foreach ($registros as $indice => $registro) {
                $lineas[] = $this->construirLinea(
                    $consecutivos[$indice],
                    $registro['estudiante'],
                    $registro['deudor'],
                    $registro['valor_pendiente'],
                    $mes,
                    $anio,
                    $fechaVencimiento
                );
            }

            return [
                'consecutivos' => $consecutivos,
                'contenido' => implode("\r\n", $lineas) . "\r\n",
            ];
        }, 3);

        $consecutivos = $resultadoConstruccion['consecutivos'];
        $contenido = $resultadoConstruccion['contenido'];

        $nombreArchivo = sprintf(
            'CAUSACION COSTOS MES DE %s %s.txt',
            $mes,
            now()->locale('es')->translatedFormat('d \D\E Y h-i')
        );

        return [
            'generado' => true,
            'requiere_confirmacion' => false,
            'validacion' => $preparacion['validacion'],
            'contenido' => $contenido,
            'nombre_archivo' => $nombreArchivo,
            'total_registros' => count($registros),
            'primer_consecutivo' => $consecutivos[0],
            'ultimo_consecutivo' => end($consecutivos),
        ];
    }

    /**
     * Reserva consecutivos bancarios únicos.
     *
     * Debe ejecutarse únicamente después de validar
     * los estudiantes y confirmar la exportación.
     */
    private function reservarConsecutivos(int $cantidad): array
    {
        if ($cantidad <= 0) {
            throw new \InvalidArgumentException(
                'No hay estudiantes válidos para exportar.'
            );
        }

        return DB::transaction(function () use ($cantidad) {
            $registro = DB::table('consecutivos_exportacion_bancaria')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();

            if (!$registro) {
                throw new \RuntimeException(
                    'No se encontró el contador de exportación bancaria.'
                );
            }

            $ultimo = (int) $registro->ultimo_consecutivo;
            $nuevoUltimo = $ultimo + $cantidad;

            if ($nuevoUltimo > 9999999999999) {
                throw new \RuntimeException(
                    'Se alcanzó el límite de 13 dígitos del identificador bancario.'
                );
            }

            DB::table('consecutivos_exportacion_bancaria')
                ->where('id', 1)
                ->update([
                    'ultimo_consecutivo' => $nuevoUltimo,
                    'updated_at' => now(),
                ]);

            return range($ultimo + 1, $nuevoUltimo);
        }, 3);
    }

    /**
     * Separa aproximadamente nombres y apellidos del deudor económico.
     *
     * Considera nombres compuestos y partículas habituales
     * en apellidos colombianos.
     *
     * No modifica la información original.
     */
    private function separarNombreDeudor(?string $nombreCompleto): array
    {
        $nombreCompleto = trim(
            preg_replace('/\s+/u', ' ', (string) $nombreCompleto)
        );

        if ($nombreCompleto === '') {
            return ['', ''];
        }

        $partes = explode(' ', $nombreCompleto);
        $cantidad = count($partes);

        if ($cantidad === 1) {
            return [$partes[0], ''];
        }

        if ($cantidad === 2) {
            return [$partes[0], $partes[1]];
        }

        if ($cantidad === 3) {
            // Ejemplo: JUAN CARLOS PEREZ
            // También puede representar un nombre y dos apellidos.
            $nombresCompuestos = [
                'JUAN', 'JOSE', 'JOSÉ', 'LUIS',
                'MARIA', 'MARÍA', 'ANA',
            ];

            $primero = mb_strtoupper($partes[0], 'UTF-8');

            if (in_array($primero, $nombresCompuestos, true)) {
                return [
                    implode(' ', array_slice($partes, 0, 2)),
                    $partes[2],
                ];
            }

            return [
                $partes[0],
                implode(' ', array_slice($partes, 1)),
            ];
        }

        // Para cuatro o más palabras, inicialmente
        // asumimos dos apellidos.
        $inicioApellidos = $cantidad - 2;

        // Reconocer partículas que pueden formar parte
        // de un apellido compuesto.
        $particulas = [
            'DE', 'DEL', 'LA', 'LAS', 'LOS',
        ];

        while ($inicioApellidos > 1) {
            $anterior = mb_strtoupper(
                $partes[$inicioApellidos - 1],
                'UTF-8'
            );

            if (!in_array($anterior, $particulas, true)) {
                break;
            }

            $inicioApellidos--;
        }

        $nombres = implode(
            ' ',
            array_slice($partes, 0, $inicioApellidos)
        );

        $apellidos = implode(
            ' ',
            array_slice($partes, $inicioApellidos)
        );

        return [$nombres, $apellidos];
    }


    /**
     * Limpia caracteres incompatibles con el archivo bancario.
     */
    private function limpiarCampo(?string $valor): string
    {
        return trim(str_replace(
            ["|", "\r", "\n"],
            [' ', ' ', ' '],
            (string) $valor
        ));
    }

    /**
     * Construye una línea del TXT bancario.
     */
    private function construirLinea(
        int $consecutivo,
        Student $estudiante,
        $deudor,
        float $valorPendiente,
        string $mes,
        int $anio,
        string $fechaVencimiento
    ): string {
        $nombres = trim(implode(' ', array_filter([
            $estudiante->primer_nombre,
            $estudiante->segundo_nombre,
        ])));

        $apellidos = trim(implode(' ', array_filter([
            $estudiante->primer_apellido,
            $estudiante->segundo_apellido,
        ])));

        $correo = trim((string) $deudor->correo);

        if ($correo === '') {
            $correo = 'correocolegio@gmail.com';
        }

        $codigo = str_pad(
            (string) $estudiante->codigo,
            8,
            '0',
            STR_PAD_LEFT
        );

        $sede = match ((int) $estudiante->sede_id) {
            1 => '01',
            2 => '02',
            default => throw new \RuntimeException(
                'La sede no tiene código bancario configurado.'
            ),
        };

        $campos = [
            (string) $consecutivo,
            (string) $estudiante->documento,
            (string) (int) round($valorPendiente),
            '0',
            "COSTOS EDUCATIVOS A {$mes} DE {$anio}",
            \Carbon\Carbon::parse($fechaVencimiento)->format('d/m/Y'),
            $correo,
            '',
            $nombres,
            $apellidos,
            (string) $deudor->telefono,
            $codigo,
            $sede,
        ];

        return implode(
            '|',
            array_map(
                fn ($campo) => $this->limpiarCampo($campo),
                $campos
            )
        ) . '|';
    }
}