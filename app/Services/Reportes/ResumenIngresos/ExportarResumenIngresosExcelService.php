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

        $hoja->mergeCells('A1:M1');

        $hoja->setCellValue(
            'A1',
            'COLEGIO REMBRANDT'
        );

        $hoja->mergeCells('A2:M2');

        $hoja->setCellValue(
            'A2',
            "RESUMEN DE INGRESOS {$tipoIngresos}"
        );

        $hoja->mergeCells('A3:M3');

        $this->escribirTexto(
            $hoja,
            'A3',
            "SEDE: {$nombreSede} | "
            . "PERIODO LECTIVO: {$nombrePeriodo} | "
            . "DESDE: {$fechaDesde} | "
            . "HASTA: {$fechaHasta}"
        );

        $hoja->getStyle('A1:M3')
            ->getAlignment()
            ->setHorizontal(
                Alignment::HORIZONTAL_CENTER
            );

        $hoja->getStyle('A1:M1')
            ->getFont()
            ->setBold(true)
            ->setSize(16);

        $hoja->getStyle('A2:M2')
            ->getFont()
            ->setBold(true)
            ->setSize(13);

        $hoja->getStyle('A3:M3')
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
            'D' => 'NOMBRE DE ALUMNO',
            'E' => 'CONCEPTO DE PAGO',
            'F' => 'VALOR',
            'G' => 'DCTO.',
            'H' => 'CURSO',
            'I' => 'CONSIGNACIÓN',
            'J' => 'FECHA PAGO',
            'K' => 'BANCO',
            'L' => 'OPERARIO',
            'M' => 'N.º',
        ];

        foreach ($encabezados as $columna => $titulo) {
            $hoja->setCellValue(
                "{$columna}4",
                $titulo
            );
        }

        $this->aplicarEstiloEncabezado(
            $hoja,
            'A4:M4'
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
                $registro['nombre_alumno']
            );

            $this->escribirTexto(
                $hoja,
                "E{$fila}",
                $registro['concepto']
            );

            $hoja->setCellValue(
                "F{$fila}",
                (float) $registro['valor']
            );

            $hoja->setCellValue(
                "G{$fila}",
                (float) $registro['descuento']
            );

            $this->escribirTexto(
                $hoja,
                "H{$fila}",
                $registro['curso']
            );

            $this->escribirTexto(
                $hoja,
                "I{$fila}",
                $registro['consignacion']
            );

            $this->escribirFecha(
                $hoja,
                "J{$fila}",
                $registro['fecha_pago']
            );

            $this->escribirTexto(
                $hoja,
                "K{$fila}",
                $registro['banco']
            );

            $this->escribirTexto(
                $hoja,
                "L{$fila}",
                $registro['operario']
            );

            $hoja->setCellValue(
                "M{$fila}",
                (int) $registro['numero']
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
                "A5:M{$ultimaFilaDetalle}"
            );

            $hoja->getStyle(
                "F5:G{$ultimaFilaDetalle}"
            )->getNumberFormat()
                ->setFormatCode(
                    self::FORMATO_MONEDA
                );

            foreach (
                ['A', 'B', 'C', 'H', 'I', 'J', 'M']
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
                "A4:M{$ultimaFilaDetalle}"
            );
        } else {
            $hoja->mergeCells("A{$fila}:M{$fila}");

            $hoja->setCellValue(
                "A{$fila}",
                'No se encontraron registros para las fechas seleccionadas.'
            );

            $hoja->getStyle("A{$fila}:M{$fila}")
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

        $hoja->mergeCells("A{$fila}:E{$fila}");

        $hoja->setCellValue(
            "A{$fila}",
            'TOTAL INGRESOS'
        );

        $hoja->setCellValue(
            "F{$fila}",
            (float) $resultado['total_ingresos']
        );

        $hoja->setCellValue(
            "L{$fila}",
            'REGISTROS'
        );

        $hoja->setCellValue(
            "M{$fila}",
            (int) $resultado['cantidad_registros']
        );

        $hoja->getStyle("F{$fila}")
            ->getNumberFormat()
            ->setFormatCode(
                self::FORMATO_MONEDA
            );

        $this->aplicarEstiloTotal(
            $hoja,
            "A{$fila}:M{$fila}"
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
            "A{$fila}:E{$fila}"
        );

        $hoja->setCellValue(
            "A{$fila}",
            'TOTAL DESCUENTOS'
        );

        $hoja->setCellValue(
            "F{$fila}",
            (float) $totalDescuentos
        );

        $hoja->getStyle("F{$fila}")
            ->getNumberFormat()
            ->setFormatCode(
                self::FORMATO_MONEDA
            );

        $this->aplicarEstiloTotal(
            $hoja,
            "A{$fila}:F{$fila}"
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
            "A{$fila}:F{$fila}"
        );

        $hoja->setCellValue(
            "A{$fila}",
            $titulo
        );

        $this->aplicarEstiloEncabezado(
            $hoja,
            "A{$fila}:F{$fila}"
        );

        $fila++;

        /*
        |--------------------------------------------------------------------------
        | Encabezados de columnas
        |--------------------------------------------------------------------------
        */

        $hoja->mergeCells(
            "A{$fila}:D{$fila}"
        );

        $hoja->setCellValue(
            "A{$fila}",
            $encabezado
        );

        $hoja->setCellValue(
            "E{$fila}",
            'REGISTROS'
        );

        $hoja->setCellValue(
            "F{$fila}",
            'TOTAL INGRESOS'
        );

        $hoja->getStyle("A{$fila}:F{$fila}")
            ->getFont()
            ->setBold(true);


        $this->aplicarBordes(
            $hoja,
            "A{$fila}:F{$fila}"
        );

        $fila++;

        /*
        |--------------------------------------------------------------------------
        | Registros agrupados
        |--------------------------------------------------------------------------
        */

        foreach ($registros as $registro) {
            $hoja->mergeCells(
                "A{$fila}:D{$fila}"
            );

            $this->escribirTexto(
                $hoja,
                "A{$fila}",
                $registro['descripcion']
            );

            $hoja->setCellValue(
                "E{$fila}",
                (int) $registro['cantidad_registros']
            );

            $hoja->setCellValue(
                "F{$fila}",
                (float) $registro['total_ingresos']
            );

            $hoja->getStyle("E{$fila}")
                ->getAlignment()
                ->setHorizontal(
                    Alignment::HORIZONTAL_CENTER
                );

            $hoja->getStyle("F{$fila}")
                ->getNumberFormat()
                ->setFormatCode(
                    self::FORMATO_MONEDA
                );

            $this->aplicarBordes(
                $hoja,
                "A{$fila}:F{$fila}"
            );

            $fila++;
        }

        /*
        |--------------------------------------------------------------------------
        | Total del resumen
        |--------------------------------------------------------------------------
        */

        $hoja->mergeCells(
            "A{$fila}:D{$fila}"
        );

        $hoja->setCellValue(
            "A{$fila}",
            'TOTAL'
        );

        $hoja->setCellValue(
            "E{$fila}",
            (int) collect($registros)
                ->sum('cantidad_registros')
        );

        $hoja->setCellValue(
            "F{$fila}",
            (float) collect($registros)
                ->sum('total_ingresos')
        );

        $hoja->getStyle("E{$fila}")
            ->getAlignment()
            ->setHorizontal(
                Alignment::HORIZONTAL_CENTER
            );

        $hoja->getStyle("F{$fila}")
            ->getNumberFormat()
            ->setFormatCode(
                self::FORMATO_MONEDA
            );

        $this->aplicarEstiloTotal(
            $hoja,
            "A{$fila}:F{$fila}"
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
        $hoja->getStyle("A1:M{$ultimaFila}")
            ->getFont()
            ->setName('Calibri');

        $hoja->getStyle("A4:M{$ultimaFila}")
            ->getFont()
            ->setSize(11);

        $hoja->getStyle("A1:M{$ultimaFila}")
            ->getAlignment()
            ->setVertical(
                Alignment::VERTICAL_CENTER
            );

        $anchos = [
            'A' => 14,
            'B' => 12,
            'C' => 15,
            'D' => 42,
            'E' => 36,
            'F' => 20,
            'G' => 16,
            'H' => 11,
            'I' => 22,
            'J' => 15,
            'K' => 23,
            'L' => 22,
            'M' => 9,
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