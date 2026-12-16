<?php

namespace App\Services\Reportes\ListadosAcademicos;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportarListadosAcademicosExcelService
{
    public function exportar(
        array $datos,
        string $nombreArchivo
    ): StreamedResponse {
        return response()->streamDownload(
            function () use ($datos) {
                $spreadsheet = new Spreadsheet();

                try {
                    $sheet = $spreadsheet->getActiveSheet();

                    $sheet->setTitle('Hoja1');

                    foreach (
                        $datos['encabezados'] as $indice => $valor
                    ) {
                        $columna = Coordinate::stringFromColumnIndex(
                            $indice + 1
                        );

                        $sheet->setCellValueExplicit(
                            $columna . '1',
                            $valor,
                            DataType::TYPE_STRING
                        );
                    }

                    foreach ($datos['filas'] as $indiceFila => $fila) {
                        $numeroFila = $indiceFila + 2;

                        foreach ($fila as $indiceColumna => $valor) {
                            if ($valor === null || $valor === '') {
                                continue;
                            }

                            $columna =
                                Coordinate::stringFromColumnIndex(
                                    $indiceColumna + 1
                                );

                            $sheet->setCellValueExplicit(
                                $columna . $numeroFila,
                                (string) $valor,
                                DataType::TYPE_STRING
                            );
                        }
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Ajuste automático del ancho de las columnas
                    |--------------------------------------------------------------------------
                    */

                    foreach ($sheet->getColumnIterator() as $columna) {
                        $sheet->getColumnDimension($columna->getColumnIndex())
                            ->setAutoSize(true);
                    }

                    $writer = new Xlsx($spreadsheet);

                    $writer->save('php://output');
                } finally {
                    $spreadsheet->disconnectWorksheets();
                }
            },
            $nombreArchivo,
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }
}