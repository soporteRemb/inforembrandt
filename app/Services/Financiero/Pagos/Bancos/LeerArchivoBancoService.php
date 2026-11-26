<?php

namespace App\Services\Financiero\Pagos\Bancos;

use Carbon\Carbon;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class LeerArchivoBancoService
{
    private const COLUMNAS = [
        'A' => 'ID',
        'D' => 'NoPago',
        'E' => 'Fecha',
        'F' => 'Total',
        'H' => 'idCliente',
        'I' => 'NombreCliente',
        'J' => 'ApellidoCliente',
        'M' => 'Campo1',
        'N' => 'Campo2',
    ];

    public function leer(string $ruta): array
    {
        $tipoArchivo = IOFactory::identify($ruta);

        if (! in_array($tipoArchivo, ['Xls', 'Xlsx'], true)) {
            throw new InvalidArgumentException(
                'El archivo debe corresponder a un Excel válido (.xls o .xlsx).'
            );
        }

        $lector = IOFactory::createReader($tipoArchivo);

        $lector->setReadDataOnly(true);

        $libro = $lector->load($ruta);

        try {
            $hoja = $libro->getSheet(0);

            /*
            |--------------------------------------------------------------------------
            | Validar encabezados del archivo bancario
            |--------------------------------------------------------------------------
            */

            foreach (self::COLUMNAS as $columna => $encabezado) {
                $actual = trim(
                    (string) $hoja->getCell($columna . '2')->getValue()
                );

                if (strcasecmp($actual, $encabezado) !== 0) {
                    throw new InvalidArgumentException(
                        "Archivo bancario inválido. Se esperaba "
                        . "'{$encabezado}' en la celda {$columna}2."
                    );
                }
            }

            $registros = [];
            $inconsistencias = [];
            $total = 0;
            $filasLeidas = 0;

            /*
            |--------------------------------------------------------------------------
            | Leer transacciones desde la fila 3
            |--------------------------------------------------------------------------
            */

            for ($fila = 3; $fila <= $hoja->getHighestDataRow(); $fila++) {
                $datos = [];

                foreach (self::COLUMNAS as $columna => $encabezado) {
                    $datos[$encabezado] = trim(
                        (string) $hoja->getCell(
                            $columna . $fila
                        )->getValue()
                    );
                }

                // Ignorar filas completamente vacías.
                if (count(array_filter(
                    $datos,
                    fn ($valor) => $valor !== ''
                )) === 0) {
                    continue;
                }

                $filasLeidas++;

                try {
                    $registro = $this->prepararRegistro(
                        $datos,
                        $fila
                    );

                    $registros[] = $registro;

                    $total += (float) $registro['total'];

                } catch (InvalidArgumentException $e) {
                    $inconsistencias[] = [
                        'fila' => $fila,
                        'no_pago' => $datos['NoPago'],
                        'motivo' => $e->getMessage(),
                    ];
                }
            }

            return [
                'hoja' => $hoja->getTitle(),
                'filas_leidas' => $filasLeidas,
                'registros_validos' => count($registros),
                'cantidad_inconsistencias' => count($inconsistencias),
                'total' => round($total, 2),
                'registros' => $registros,
                'inconsistencias' => $inconsistencias,
            ];

        } finally {
            $libro->disconnectWorksheets();

            unset($libro);
        }
    }

    private function prepararRegistro(
        array $datos,
        int $fila
    ): array {
        /*
        |--------------------------------------------------------------------------
        | Validar campos obligatorios
        |--------------------------------------------------------------------------
        */

        $obligatorios = [
            'ID',
            'NoPago',
            'Fecha',
            'Total',
            'idCliente',
            'Campo1',
            'Campo2',
        ];

        foreach ($obligatorios as $campo) {
            if ($datos[$campo] === '') {
                throw new InvalidArgumentException(
                    "El campo {$campo} está vacío."
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Validar identificadores
        |--------------------------------------------------------------------------
        */

        foreach (['ID', 'NoPago', 'idCliente', 'Campo1', 'Campo2'] as $campo) {
            if (! ctype_digit($datos[$campo])) {
                throw new InvalidArgumentException(
                    "El campo {$campo} contiene un identificador inválido."
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Validar valor recibido
        |--------------------------------------------------------------------------
        */

        if (! is_numeric($datos['Total'])) {
            throw new InvalidArgumentException(
                'El valor total del pago no es numérico.'
            );
        }

        $total = round((float) $datos['Total'], 2);

        if (! is_finite($total) || $total <= 0 || $total >= 10000000000000) {
            throw new InvalidArgumentException(
                'El valor total del pago es inválido.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Preparar registro bancario
        |--------------------------------------------------------------------------
        */

        return [
            'fila' => $fila,
            'id_banco' => $datos['ID'],
            'no_pago' => $datos['NoPago'],
            'fecha' => $this->convertirFecha($datos['Fecha']),
            'total' => number_format($total, 2, '.', ''),
            'id_cliente' => $datos['idCliente'],
            'nombre_cliente' => $datos['NombreCliente'] ?: null,
            'apellido_cliente' => $datos['ApellidoCliente'] ?: null,
            'campo1' => $datos['Campo1'],
            'campo2' => str_pad(
                $datos['Campo2'],
                2,
                '0',
                STR_PAD_LEFT
            ),
        ];
    }

    private function convertirFecha(string $valor): string
    {
        try {
            if (is_numeric($valor)) {
                return Carbon::instance(
                    Date::excelToDateTimeObject(
                        (float) $valor,
                        new \DateTimeZone(config('app.timezone'))
                    )
                )->format('Y-m-d H:i:s');
            }

            foreach (['d/m/Y H:i', 'd/m/Y H:i:s'] as $formato) {
                $fecha = \DateTimeImmutable::createFromFormat(
                    '!' . $formato,
                    $valor,
                    new \DateTimeZone(config('app.timezone'))
                );

                if ($fecha && $fecha->format($formato) === $valor) {
                    return $fecha->format('Y-m-d H:i:s');
                }
            }

        } catch (\Exception $e) {
            throw new InvalidArgumentException(
                "Fecha bancaria inválida: {$valor}."
            );
        }

        throw new InvalidArgumentException(
            "Fecha bancaria inválida: {$valor}."
        );
    }
}