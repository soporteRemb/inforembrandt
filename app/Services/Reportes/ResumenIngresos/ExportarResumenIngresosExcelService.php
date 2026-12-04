<?php

namespace App\Services\Reportes\ResumenIngresos;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportarResumenIngresosExcelService
{

    private const FORMATO_MONEDA = '"$" #,##0';

    private const FORMATO_FECHA = 'dd/mm/yyyy';

    /*
    |--------------------------------------------------------------------------
    | Exportar resumen de ingresos
    |--------------------------------------------------------------------------
    */

    public function exportar(
        array $resultado,
        string $nombreSede,
        string $nombrePeriodo
    ): BinaryFileResponse {
        $spreadsheet = new Spreadsheet();

        $hoja = $spreadsheet->getActiveSheet();

        $hoja->setTitle('Resumen de ingresos');

        $this->construirEncabezado(
            $hoja,
            $resultado['contexto'],
            $nombreSede,
            $nombrePeriodo
        );

        $fila = $this->construirDetalle(
            $hoja,
            $resultado
        );

        $fila = $this->construirResumenConceptos(
            $hoja,
            $resultado,
            $fila
        );

        $fila = $this->construirTotalDescuentos(
            $hoja,
            $resultado,
            $fila
        );

        $fila = $this->construirResumenMetodosPago(
            $hoja,
            $resultado,
            $fila
        );

        $fila = $this->construirResumenUsuarios(
            $hoja,
            $resultado,
            $fila
        );

        $this->aplicarPresentacion(
            $hoja,
            $fila - 1
        );

        return $this->descargar($spreadsheet);
    }

    /*
    |--------------------------------------------------------------------------
    | Encabezado general
    |--------------------------------------------------------------------------
    */

    private function construirEncabezado(
        Worksheet $hoja,
        array $contexto,
        string $nombreSede,
        string $nombrePeriodo
    ): void {
        $tipoIngresos = mb_strtoupper(
            $contexto['tipo_ingresos'],
            'UTF-8'
        );

        $fechaDesde = Carbon::parse(
            $contexto['fecha_desde']
        )->format('d/m/Y');

        $fechaHasta = Carbon::parse(
            $contexto['fecha_hasta']
        )->format('d/m/Y');

        $hoja->mergeCells('A1:O1');

        $hoja->setCellValue(
            'A1',
            'COLEGIO REMBRANDT'
        );

        $hoja->mergeCells('A2:O2');

        $hoja->setCellValue(
            'A2',
            "RESUMEN DE INGRESOS {$tipoIngresos}"
        );

        $hoja->mergeCells('A3:O3');

        $this->escribirTexto(
            $hoja,
            'A3',
            "SEDE: {$nombreSede} | "
            . "PERIODO LECTIVO: {$nombrePeriodo} | "
            . "DESDE: {$fechaDesde} | "
            . "HASTA: {$fechaHasta}"
        );

        $hoja->getStyle('A1:O3')
            ->getAlignment()
            ->setHorizontal(
                Alignment::HORIZONTAL_CENTER
            );

        $hoja->getStyle('A1:O1')
            ->getFont()
            ->setBold(true)
            ->setSize(16);

        $hoja->getStyle('A2:O2')
            ->getFont()
            ->setBold(true)
            ->setSize(13);

        $hoja->getStyle('A3:O3')
            ->getFont()
            ->setSize(11);

        $hoja->getRowDimension(1)
            ->setRowHeight(27);

        $hoja->getRowDimension(2)
            ->setRowHeight(23);

        $hoja->getRowDimension(3)
            ->setRowHeight(22);
    }

    /*
    |--------------------------------------------------------------------------
    | Detalle de ingresos
    |--------------------------------------------------------------------------
    */

    private function construirDetalle(
        Worksheet $hoja,
        array $resultado
    ): int {
        $encabezados = [
            'A' => 'FECHA',
            'B' => 'RECIBO',
            'C' => 'CÓDIGO',
            'D' => 'DOCUMENTO',
            'E' => 'NOMBRE DE ALUMNO',
            'F' => 'CONCEPTO DE PAGO',
            'G' => 'VALOR',
            'H' => 'DCTO.',
            'I' => 'CURSO',
            'J' => 'CONSIGNACIÓN',
            'K' => 'FECHA PAGO',
            'L' => 'BANCO',
            'M' => 'OPERARIO',
            'N' => 'N.º',
            'O' => 'OBSERVACIONES',
        ];

        foreach ($encabezados as $columna => $titulo) {
            $hoja->setCellValue(
                "{$columna}4",
                $titulo
            );
        }

        $this->aplicarEstiloEncabezado(
            $hoja,
            'A4:O4'
        );

        $hoja->getRowDimension(4)
            ->setRowHeight(25);

        $fila = 5;

        foreach ($resultado['registros'] as $registro) {
            $this->escribirFecha(
                $hoja,
                "A{$fila}",
                $registro['fecha']
            );

            $this->escribirTexto(
                $hoja,
                "B{$fila}",
                $registro['recibo']
            );

            $this->escribirTexto(
                $hoja,
                "C{$fila}",
                $registro['codigo']
            );

            $this->escribirTexto(
                $hoja,
                "D{$fila}",
                $registro['documento']
            );

            $this->escribirTexto(
                $hoja,
                "E{$fila}",
                $registro['nombre_alumno']
            );

            $this->escribirTexto(
                $hoja,
                "F{$fila}",
                $registro['concepto']
            );

            $hoja->setCellValue(
                "G{$fila}",
                (float) $registro['valor']
            );

            $hoja->setCellValue(
                "H{$fila}",
                (float) $registro['descuento']
            );

            $this->escribirTexto(
                $hoja,
                "I{$fila}",
                $registro['curso']
            );

            $this->escribirTexto(
                $hoja,
                "J{$fila}",
                $registro['consignacion']
            );

            $this->escribirFecha(
                $hoja,
                "K{$fila}",
                $registro['fecha_pago']
            );

            $this->escribirTexto(
                $hoja,
                "L{$fila}",
                $registro['banco']
            );

            $this->escribirTexto(
                $hoja,
                "M{$fila}",
                $registro['operario']
            );

            $hoja->setCellValue(
                "N{$fila}",
                (int) $registro['numero']
            );

            $this->escribirTexto(
                $hoja,
                "O{$fila}",
                $registro['observaciones']
            );

            $fila++;
        }

        /*
        |--------------------------------------------------------------------------
        | Presentación del detalle
        |--------------------------------------------------------------------------
        */

        $ultimaFilaDetalle = $fila - 1;

        if ($ultimaFilaDetalle >= 5) {
            $this->aplicarBordes(
                $hoja,
                "A5:O{$ultimaFilaDetalle}"
            );

            $hoja->getStyle(
                "G5:H{$ultimaFilaDetalle}"
            )->getNumberFormat()
                ->setFormatCode(
                    self::FORMATO_MONEDA
                );

            foreach (
                ['A', 'B', 'C', 'D', 'I', 'J', 'K', 'N']
                as $columna
            ) {
                $hoja->getStyle(
                    "{$columna}5:{$columna}{$ultimaFilaDetalle}"
                )->getAlignment()
                    ->setHorizontal(
                        Alignment::HORIZONTAL_CENTER
                    );
            }

            $hoja->setAutoFilter(
                "A4:O{$ultimaFilaDetalle}"
            );
        } else {
            $hoja->mergeCells("A{$fila}:O{$fila}");

            $hoja->setCellValue(
                "A{$fila}",
                'No se encontraron registros para las fechas seleccionadas.'
            );

            $hoja->getStyle("A{$fila}:O{$fila}")
                ->getAlignment()
                ->setHorizontal(
                    Alignment::HORIZONTAL_CENTER
                );

            $fila++;
        }

        /*
        |--------------------------------------------------------------------------
        | Total general
        |--------------------------------------------------------------------------
        */

        $hoja->mergeCells("A{$fila}:F{$fila}");

        $hoja->setCellValue(
            "A{$fila}",
            'TOTAL INGRESOS'
        );

        $hoja->setCellValue(
            "G{$fila}",
            (float) $resultado['total_ingresos']
        );

        $hoja->setCellValue(
            "M{$fila}",
            'REGISTROS'
        );

        $hoja->setCellValue(
            "N{$fila}",
            (int) $resultado['cantidad_registros']
        );

        $hoja->getStyle("G{$fila}")
            ->getNumberFormat()
            ->setFormatCode(
                self::FORMATO_MONEDA
            );

        $this->aplicarEstiloTotal(
            $hoja,
            "A{$fila}:O{$fila}"
        );

        return $fila + 3;
    }

    /*
    |--------------------------------------------------------------------------
    | Resumen por conceptos de pago
    |--------------------------------------------------------------------------
    */

    private function construirResumenConceptos(
        Worksheet $hoja,
        array $resultado,
        int $fila
    ): int {
        $registros = [];

        foreach ($resultado['resumen_conceptos'] as $resumen) {
            $registros[] = [
                'descripcion' =>
                    $resumen['codigo']
                    . ' - '
                    . $resumen['concepto'],

                'cantidad_registros' =>
                    $resumen['cantidad_registros'],

                'total_ingresos' =>
                    $resumen['total_ingresos'],
            ];
        }

        return $this->construirTablaResumen(
            $hoja,
            $fila,
            'RESUMEN POR CONCEPTOS DE PAGO',
            'CÓDIGO / CONCEPTO',
            $registros,
            $resultado
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Total de descuentos
    |--------------------------------------------------------------------------
    */

    private function construirTotalDescuentos(
        Worksheet $hoja,
        array $resultado,
        int $fila
    ): int {
        $totalDescuentos = collect(
            $resultado['registros']
        )->sum('descuento');

        $hoja->mergeCells(
            "A{$fila}:F{$fila}"
        );

        $hoja->setCellValue(
            "A{$fila}",
            'TOTAL DESCUENTOS'
        );

        $hoja->setCellValue(
            "G{$fila}",
            (float) $totalDescuentos
        );

        $hoja->getStyle("G{$fila}")
            ->getNumberFormat()
            ->setFormatCode(
                self::FORMATO_MONEDA
            );

        $this->aplicarEstiloTotal(
            $hoja,
            "A{$fila}:G{$fila}"
        );

        return $fila + 3;
    }

    /*
    |--------------------------------------------------------------------------
    | Resumen por métodos de pago
    |--------------------------------------------------------------------------
    */

    private function construirResumenMetodosPago(
        Worksheet $hoja,
        array $resultado,
        int $fila
    ): int {
        $registros = [];

        foreach ($resultado['resumen_metodos_pago'] as $resumen) {
            $registros[] = [
                'descripcion' =>
                    $resumen['metodo_pago'],

                'cantidad_registros' =>
                    $resumen['cantidad_registros'],

                'total_ingresos' =>
                    $resumen['total_ingresos'],
            ];
        }

        return $this->construirTablaResumen(
            $hoja,
            $fila,
            'RESUMEN POR MÉTODOS DE PAGO',
            'MÉTODO DE PAGO',
            $registros,
            $resultado
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Resumen por operarios
    |--------------------------------------------------------------------------
    */

    private function construirResumenUsuarios(
        Worksheet $hoja,
        array $resultado,
        int $fila
    ): int {
        $registros = [];

        foreach ($resultado['resumen_usuarios'] as $resumen) {
            $registros[] = [
                'descripcion' =>
                    $resumen['usuario'],

                'cantidad_registros' =>
                    $resumen['cantidad_registros'],

                'total_ingresos' =>
                    $resumen['total_ingresos'],
            ];
        }

        return $this->construirTablaResumen(
            $hoja,
            $fila,
            'RESUMEN POR OPERARIO',
            'USUARIO',
            $registros,
            $resultado
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Construcción compartida de tablas de resumen
    |--------------------------------------------------------------------------
    */

    private function construirTablaResumen(
        Worksheet $hoja,
        int $fila,
        string $titulo,
        string $encabezado,
        array $registros,
        array $resultado
    ): int {
        $hoja->mergeCells(
            "A{$fila}:G{$fila}"
        );

        $hoja->setCellValue(
            "A{$fila}",
            $titulo
        );

        $this->aplicarEstiloEncabezado(
            $hoja,
            "A{$fila}:G{$fila}"
        );

        $fila++;

        /*
        |--------------------------------------------------------------------------
        | Encabezados de columnas
        |--------------------------------------------------------------------------
        */

        $hoja->mergeCells(
            "A{$fila}:E{$fila}"
        );

        $hoja->setCellValue(
            "A{$fila}",
            $encabezado
        );

        $hoja->setCellValue(
            "F{$fila}",
            'REGISTROS'
        );

        $hoja->setCellValue(
            "G{$fila}",
            'TOTAL INGRESOS'
        );

        $hoja->getStyle("A{$fila}:G{$fila}")
            ->getFont()
            ->setBold(true);


        $this->aplicarBordes(
            $hoja,
            "A{$fila}:G{$fila}"
        );

        $fila++;

        /*
        |--------------------------------------------------------------------------
        | Registros agrupados
        |--------------------------------------------------------------------------
        */

        foreach ($registros as $registro) {
            $hoja->mergeCells(
                "A{$fila}:E{$fila}"
            );

            $this->escribirTexto(
                $hoja,
                "A{$fila}",
                $registro['descripcion']
            );

            $hoja->setCellValue(
                "F{$fila}",
                (int) $registro['cantidad_registros']
            );

            $hoja->setCellValue(
                "G{$fila}",
                (float) $registro['total_ingresos']
            );

            $hoja->getStyle("F{$fila}")
                ->getAlignment()
                ->setHorizontal(
                    Alignment::HORIZONTAL_CENTER
                );

            $hoja->getStyle("G{$fila}")
                ->getNumberFormat()
                ->setFormatCode(
                    self::FORMATO_MONEDA
                );

            $this->aplicarBordes(
                $hoja,
                "A{$fila}:G{$fila}"
            );

            $fila++;
        }

        /*
        |--------------------------------------------------------------------------
        | Total del resumen
        |--------------------------------------------------------------------------
        */

        $hoja->mergeCells(
            "A{$fila}:E{$fila}"
        );

        $hoja->setCellValue(
            "A{$fila}",
            'TOTAL'
        );

        $hoja->setCellValue(
            "F{$fila}",
            (int) collect($registros)
                ->sum('cantidad_registros')
        );

        $hoja->setCellValue(
            "G{$fila}",
            (float) collect($registros)
                ->sum('total_ingresos')
        );

        $hoja->getStyle("F{$fila}")
            ->getAlignment()
            ->setHorizontal(
                Alignment::HORIZONTAL_CENTER
            );

        $hoja->getStyle("G{$fila}")
            ->getNumberFormat()
            ->setFormatCode(
                self::FORMATO_MONEDA
            );

        $this->aplicarEstiloTotal(
            $hoja,
            "A{$fila}:G{$fila}"
        );

        return $fila + 3;
    }

    /*
    |--------------------------------------------------------------------------
    | Presentación general
    |--------------------------------------------------------------------------
    */

    private function aplicarPresentacion(
        Worksheet $hoja,
        int $ultimaFila
    ): void {
        $hoja->getStyle("A1:O{$ultimaFila}")
            ->getFont()
            ->setName('Calibri');

        $hoja->getStyle("A4:O{$ultimaFila}")
            ->getFont()
            ->setSize(11);

        $hoja->getStyle("A1:O{$ultimaFila}")
            ->getAlignment()
            ->setVertical(
                Alignment::VERTICAL_CENTER
            );

        $anchos = [
            'A' => 14,
            'B' => 12,
            'C' => 15,
            'D' => 18,
            'E' => 42,
            'F' => 36,
            'G' => 20,
            'H' => 16,
            'I' => 11,
            'J' => 22,
            'K' => 15,
            'L' => 23,
            'M' => 22,
            'N' => 9,
            'O' => 24,
        ];

        foreach ($anchos as $columna => $ancho) {
            $hoja->getColumnDimension($columna)
                ->setWidth($ancho);
        }

        $hoja->getDefaultRowDimension()
            ->setRowHeight(19);

        $hoja->freezePane('A5');

        $hoja->setShowGridlines(true);
    }

    /*
    |--------------------------------------------------------------------------
    | Estilo de encabezados
    |--------------------------------------------------------------------------
    */

        private function aplicarEstiloEncabezado(
            Worksheet $hoja,
            string $rango
        ): void {
            $estilo = $hoja->getStyle($rango);

            $estilo->getFont()
                ->setBold(true);

            $estilo->getAlignment()
                ->setHorizontal(
                    Alignment::HORIZONTAL_CENTER
                );

            $this->aplicarBordes(
                $hoja,
                $rango
            );
        }

    /*
    |--------------------------------------------------------------------------
    | Estilo de totales
    |--------------------------------------------------------------------------
    */

        private function aplicarEstiloTotal(
            Worksheet $hoja,
            string $rango
        ): void {
            $hoja->getStyle($rango)
                ->getFont()
                ->setBold(true);

            $this->aplicarBordes(
                $hoja,
                $rango
            );
        }

    /*
    |--------------------------------------------------------------------------
    | Bordes de las tablas
    |--------------------------------------------------------------------------
    */

    private function aplicarBordes(
        Worksheet $hoja,
        string $rango
    ): void {
        $hoja->getStyle($rango)
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()
            ->setRGB('000000');
    }

    /*
    |--------------------------------------------------------------------------
    | Escritura de textos
    |--------------------------------------------------------------------------
    */

    private function escribirTexto(
        Worksheet $hoja,
        string $celda,
        mixed $valor
    ): void {
        $hoja->setCellValueExplicit(
            $celda,
            (string) ($valor ?? ''),
            DataType::TYPE_STRING
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Escritura de fechas reales de Excel
    |--------------------------------------------------------------------------
    */

    private function escribirFecha(
        Worksheet $hoja,
        string $celda,
        ?string $valor
    ): void {
        if (blank($valor)) {
            return;
        }

        $fecha = Carbon::createFromFormat(
            '!d/m/Y',
            $valor
        );

        $hoja->setCellValue(
            $celda,
            Date::PHPToExcel($fecha)
        );

        $hoja->getStyle($celda)
            ->getNumberFormat()
            ->setFormatCode(
                self::FORMATO_FECHA
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Generación y descarga del archivo temporal
    |--------------------------------------------------------------------------
    */

    private function descargar(
        Spreadsheet $spreadsheet
    ): BinaryFileResponse {
        $directorio = storage_path(
            'app/temp/reportes/resumen-ingresos'
        );

        File::ensureDirectoryExists(
            $directorio
        );

        $nombreArchivo =
            'Resumen_ingresos_'
            . now('America/Bogota')->format('d_m_Y')
            . '.xlsx';

        $ruta = $directorio
            . DIRECTORY_SEPARATOR
            . Str::uuid()
            . '.xlsx';

        try {
            $writer = new Xlsx($spreadsheet);

            $writer->save($ruta);
        } catch (\Throwable $exception) {
            File::delete($ruta);

            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return response()
            ->download(
                $ruta,
                $nombreArchivo,
                [
                    'Content-Type' =>
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]
            )
            ->deleteFileAfterSend(true);
    }
}