<?php

namespace App\Services\Reportes\HistorialBancario;

use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportarHistorialBancarioExcelService
{
    public function exportar(
        array $resultado,
        string $nombreSede,
        string $nombrePeriodo
    ): BinaryFileResponse {
        $spreadsheet = new Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Historial bancario');

        // Encabezados.
        $sheet->fromArray([
            'Fecha',
            'Hora',
            'Usuario',
            'Operación',
        ], null, 'A2');

        $fila = 3;

        foreach ($resultado['registros'] as $registro) {
            $fechaHora = Carbon::parse(
                $registro['fecha_hora'],
                'America/Bogota'
            );

            $fechaExcel = Date::PHPToExcel($fechaHora);

            $sheet->setCellValue(
                "A{$fila}",
                floor($fechaExcel)
            );

            $sheet->setCellValue(
                "B{$fila}",
                $fechaExcel - floor($fechaExcel)
            );

            $sheet->setCellValueExplicit(
                "C{$fila}",
                (string) $registro['usuario'],
                DataType::TYPE_STRING
            );

            $sheet->setCellValueExplicit(
                "D{$fila}",
                (string) $registro['operacion'],
                DataType::TYPE_STRING
            );

            $fila++;
        }

        $ultimaFila = max(2, $fila - 1);

        // Fechas y horas reales de Excel.
        if ($ultimaFila >= 3) {
            $sheet->getStyle("A3:A{$ultimaFila}")
                ->getNumberFormat()
                ->setFormatCode('dd/mm/yyyy');

            $sheet->getStyle("B3:B{$ultimaFila}")
                ->getNumberFormat()
                ->setFormatCode('hh:mm:ss AM/PM');
        }

        // Anchos de columnas.
        $sheet->getColumnDimension('A')->setWidth(15);
        $sheet->getColumnDimension('B')->setWidth(18);
        $sheet->getColumnDimension('C')->setWidth(35);
        $sheet->getColumnDimension('D')->setWidth(48);


        // Nombre del archivo.
        $contexto = $resultado['contexto'];

        $nombreArchivo = sprintf(
            'Historial_Bancario_%s_%s_%s_a_%s.xlsx',
            Str::slug($nombreSede, '_'),
            Str::slug($nombrePeriodo, '_'),
            $contexto['fecha_desde'],
            $contexto['fecha_hasta']
        );

        $sheet->setCellValueExplicit(
            'A1',
            pathinfo($nombreArchivo, PATHINFO_FILENAME),
            DataType::TYPE_STRING
        );

        // Archivo temporal.
        $directorio = storage_path(
            'app/temp/reportes/historial-bancario'
        );

        File::ensureDirectoryExists($directorio);

        $ruta = $directorio.'/'.Str::uuid().'.xlsx';

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->save($ruta);
        } catch (\Throwable $e) {
            File::delete($ruta);

            throw $e;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return response()
            ->download($ruta, $nombreArchivo)
            ->deleteFileAfterSend(true);
    }
}