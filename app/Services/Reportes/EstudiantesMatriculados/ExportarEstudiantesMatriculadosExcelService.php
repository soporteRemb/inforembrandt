<?php

namespace App\Services\Reportes\EstudiantesMatriculados;

use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportarEstudiantesMatriculadosExcelService
{
    public function exportar(
        array $resultado,
        string $nombreSede,
        string $nombrePeriodo
    ): BinaryFileResponse {
        $nombreArchivo = sprintf(
            'Estudiantes_Matriculados_%s_%s_%s_a_%s.xlsx',
            Str::slug($nombreSede, '_'),
            Str::slug($nombrePeriodo, '_'),
            $resultado['contexto']['fecha_desde'],
            $resultado['contexto']['fecha_hasta']
        );

        $spreadsheet = new Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle('Estudiantes');

        /*
        |--------------------------------------------------------------------------
        | Nombre original del archivo
        |--------------------------------------------------------------------------
        */

        $sheet->setCellValueExplicit(
            'A1',
            pathinfo($nombreArchivo, PATHINFO_FILENAME),
            DataType::TYPE_STRING
        );

        /*
        |--------------------------------------------------------------------------
        | Encabezados del detalle
        |--------------------------------------------------------------------------
        */

        $sheet->fromArray([
            'Código',
            'Documento',
            'Estudiante',
            'Grado',
            'Curso',
            'Fecha matrícula',
            'Control',
        ], null, 'A2');

        /*
        |--------------------------------------------------------------------------
        | Detalle de estudiantes matriculados
        |--------------------------------------------------------------------------
        */

        $fila = 3;

        foreach ($resultado['registros'] as $registro) {
            $sheet->setCellValueExplicit(
                "A{$fila}",
                $registro['codigo'],
                DataType::TYPE_STRING
            );

            $sheet->setCellValueExplicit(
                "B{$fila}",
                $registro['documento'],
                DataType::TYPE_STRING
            );

            $sheet->setCellValueExplicit(
                "C{$fila}",
                $registro['estudiante'],
                DataType::TYPE_STRING
            );

            $sheet->setCellValueExplicit(
                "D{$fila}",
                $registro['grado'],
                DataType::TYPE_STRING
            );

            $sheet->setCellValueExplicit(
                "E{$fila}",
                $registro['curso'],
                DataType::TYPE_STRING
            );

            if (! empty($registro['fecha_matricula_excel'])) {
                $fecha = Carbon::parse(
                    $registro['fecha_matricula_excel']
                );

                $sheet->setCellValue(
                    "F{$fila}",
                    Date::PHPToExcel($fecha)
                );
            }

            $sheet->setCellValueExplicit(
                "G{$fila}",
                $registro['control_descripcion'],
                DataType::TYPE_STRING
            );

            $fila++;
        }

        if ($fila > 3) {
            $sheet->getStyle('F3:F'.($fila - 1))
                ->getNumberFormat()
                ->setFormatCode('dd/mm/yyyy');
        }

        /*
        |--------------------------------------------------------------------------
        | Resumen por grado y curso
        |--------------------------------------------------------------------------
        */

        $fila += 2;

        $sheet->setCellValue(
            "A{$fila}",
            'Resumen por curso'
        );

        $fila++;

        $sheet->fromArray([
            'Grado',
            'Curso',
            'Nuevos',
            'Antiguos',
            'Sin clasificar',
            'Total',
        ], null, "A{$fila}");

        $fila++;

        foreach ($resultado['resumen_cursos'] as $registro) {
            $sheet->setCellValueExplicit(
                "A{$fila}",
                $registro['grado'],
                DataType::TYPE_STRING
            );

            $sheet->setCellValueExplicit(
                "B{$fila}",
                $registro['curso'],
                DataType::TYPE_STRING
            );

            $sheet->fromArray([
                $registro['nuevos'],
                $registro['antiguos'],
                $registro['sin_clasificar'],
                $registro['total'],
            ], null, "C{$fila}", true);

            $fila++;
        }

        /*
        |--------------------------------------------------------------------------
        | Totales generales
        |--------------------------------------------------------------------------
        */

        $totales = $resultado['totales'];

        $sheet->fromArray([
            'TOTAL',
            '',
            $totales['nuevos'],
            $totales['antiguos'],
            $totales['sin_clasificar'],
            $totales['total'],
        ], null, "A{$fila}", true);

        $fila += 2;

        /*
        |--------------------------------------------------------------------------
        | Estudiantes inactivos y retirados
        |--------------------------------------------------------------------------
        */

        if ($resultado['total_inactivos'] > 0) {
            $sheet->setCellValue(
                "A{$fila}",
                'Inactivos'
            );

            $sheet->setCellValue(
                "B{$fila}",
                $resultado['total_inactivos']
            );

            $fila++;
        }

        if ($resultado['total_retirados'] > 0) {
            $sheet->setCellValue(
                "A{$fila}",
                'Retirados'
            );

            $sheet->setCellValue(
                "B{$fila}",
                $resultado['total_retirados']
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Estudiantes pendientes de matrícula electrónica
        |--------------------------------------------------------------------------
        */

        $pendientes = $resultado['pendientes_matricula'];

        $totalesPendientes = $resultado['totales_pendientes_matricula'];

        if ($totalesPendientes['total'] > 0) {
            $fila += 3;

            $sheet->setCellValue(
                "A{$fila}",
                'ESTUDIANTES PENDIENTES DE MATRÍCULA ELECTRÓNICA'
            );

            $sheet->getStyle("A{$fila}")
                ->getFont()
                ->setBold(true);

            $fila++;

            $sheet->setCellValue(
                "A{$fila}",
                'Tienen fecha de matrícula registrada, pero no tienen documento de matrícula electrónica.'
            );

            $fila++;

            $sheet->setCellValue(
                "A{$fila}",
                'Estos estudiantes no están incluidos en el total de matriculados.'
            );

            $fila += 2;

            $sheet->fromArray([
                'Nuevos pendientes',
                $totalesPendientes['nuevos'],
            ], null, "A{$fila}", true);

            $fila++;

            $sheet->fromArray([
                'Antiguos pendientes',
                $totalesPendientes['antiguos'],
            ], null, "A{$fila}", true);

            $fila++;

            $sheet->fromArray([
                'Control sin clasificar',
                $totalesPendientes['sin_clasificar'],
            ], null, "A{$fila}", true);

            $fila++;

            $sheet->fromArray([
                'TOTAL PENDIENTES',
                $totalesPendientes['total'],
            ], null, "A{$fila}", true);

            $sheet->getStyle("A{$fila}:B{$fila}")
                ->getFont()
                ->setBold(true);

            $fila += 2;

            $sheet->fromArray([
                'Código',
                'Fecha matrícula',
                'Estudiante',
                '',
                '',
                '',
                'Control',
            ], null, "A{$fila}", true);

            $sheet->getStyle("A{$fila}:G{$fila}")
                ->getFont()
                ->setBold(true);

            $fila++;

            $filaInicioPendientes = $fila;

            foreach ($pendientes as $registro) {
                $sheet->setCellValueExplicit(
                    "A{$fila}",
                    $registro['codigo'],
                    DataType::TYPE_STRING
                );

                $sheet->setCellValue(
                    "B{$fila}",
                    Date::PHPToExcel(
                        Carbon::parse(
                            $registro['fecha_matricula_excel']
                        )
                    )
                );

                $sheet->setCellValueExplicit(
                    "C{$fila}",
                    $registro['estudiante'],
                    DataType::TYPE_STRING
                );

                $sheet->setCellValueExplicit(
                    "G{$fila}",
                    $registro['control_descripcion'],
                    DataType::TYPE_STRING
                );

                $fila++;
            }

            $sheet->getStyle(
                "B{$filaInicioPendientes}:B".($fila - 1)
            )
                ->getNumberFormat()
                ->setFormatCode('dd/mm/yyyy');
        }

        /*
        |--------------------------------------------------------------------------
        | Anchos de columnas
        |--------------------------------------------------------------------------
        */

        $anchos = [
            'A' => 24,
            'B' => 20,
            'C' => 48,
            'D' => 22,
            'E' => 18,
            'F' => 20,
            'G' => 44,
        ];

        foreach ($anchos as $columna => $ancho) {
            $sheet->getColumnDimension($columna)
                ->setWidth($ancho);
        }

        /*
        |--------------------------------------------------------------------------
        | Generación del archivo temporal
        |--------------------------------------------------------------------------
        */

        $directorio = storage_path(
            'app/temp/reportes/estudiantes-matriculados'
        );

        File::ensureDirectoryExists($directorio);

        $rutaArchivo = $directorio.'/'.Str::uuid().'.xlsx';

        try {
            $writer = new Xlsx($spreadsheet);

            $writer->save($rutaArchivo);
        } catch (\Throwable $e) {
            if (File::exists($rutaArchivo)) {
                File::delete($rutaArchivo);
            }

            throw $e;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return response()
            ->download($rutaArchivo, $nombreArchivo)
            ->deleteFileAfterSend(true);
    }
}