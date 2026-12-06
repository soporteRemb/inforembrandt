<?php

namespace App\Services\DocumentosEstudiante;

use App\Models\Student;
use App\Models\StudentDocumento;
use Carbon\Carbon;

class EstadoFormatosMatriculaService
{
    public function obtener(Student $student): array
    {
        $total = count(StudentDocumento::todos());

        $archivoFirmado = $student
            ->archivosDocumentos()
            ->where('tipo_documento', 'matricula_electronica')
            ->latest('id')
            ->first();

        $documentoFirmado = $archivoFirmado !== null;

        $complementoManual = $student
            ->archivosDocumentos()
            ->where('tipo_documento', 'complemento_matricula_manual')
            ->exists();

        $fechaCorte = config(
            'matricula.inicio_ocho_formatos'
        );

        $generados = 0;
        $firmaAntigua = false;

        if ($documentoFirmado) {

            $firma = $student
                ->firmasElectronicas()
                ->latest('id')
                ->first();

            $fechaDocumento = $archivoFirmado->origen === 'administrativo'
                ? $archivoFirmado->created_at
                : $firma?->iniciada_en;

            $firmaAntigua =
                $complementoManual
                || blank($fechaCorte)
                || blank($fechaDocumento)
                || Carbon::parse($fechaDocumento)
                    ->lt(Carbon::parse($fechaCorte));

            $generados = $firmaAntigua
                ? 6
                : $total;
        }

        $completoConComplemento =
            $documentoFirmado
            && $firmaAntigua
            && $complementoManual;

        $pendientes = $completoConComplemento
            ? 0
            : max(0, $total - $generados);

        return [
            'total' => $total,
            'generados' => $generados,
            'pendientes' => $pendientes,
            'firma_antigua' => $firmaAntigua,
            'documento_firmado' => $documentoFirmado,
            'complemento_manual' => $complementoManual,
            'completo_con_complemento' => $completoConComplemento,
            'completo' => $pendientes === 0,
        ];
    }
}