<?php

namespace App\Services\DocumentosEstudiante;

use App\Models\AdministrativoInstitucional;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Contracts\View\View;

class ConsentimientoInformadoPdf
{
    public function generar(Student $student): View
    {
        return view(
            'documentos.formato-consentimiento-informado',
            [
                'student' => $student,

                'campos' => $this->prepararDatos($student),

                'plantillaUrl' => route(
                    'students.pdf.plantilla',
                    ['tipo' => 'consentimiento_informado']
                ),

                'nombreArchivo' =>
                    'consentimiento-informado-'
                    . $student->codigo
                    . '.pdf',
            ]
        );
    }

    public function prepararDatos(Student $student): array
    {
        $student->loadMissing([
            'guardians',
            'course',
            'periodoLectivo',
            'sede',
        ]);

        $padre = $this->obtenerGuardian(
            $student,
            'padre'
        );

        $madre = $this->obtenerGuardian(
            $student,
            'madre'
        );

        $acudiente = $this->obtenerGuardian(
            $student,
            'acudiente'
        );

        // Si no existe madre, utilizar el acudiente.

        $madre = $madre ?? $acudiente;

        $nombrePadre = $this->limpiarTexto(
            $padre?->nombre
        );

        $documentoPadre = $this->limpiarTexto(
            $padre?->documento
        );

        $nombreMadre = $this->limpiarTexto(
            $madre?->nombre
        );

        $documentoMadre = $this->limpiarTexto(
            $madre?->documento
        );

        $nombreEstudiante = $this->limpiarTexto(
            implode(' ', [
                $student->primer_nombre,
                $student->segundo_nombre,
                $student->primer_apellido,
                $student->segundo_apellido,
            ])
        );

        $documentoEstudiante = $this->limpiarTexto(
            $student->documento
        );

        $grado = $this->limpiarTexto(
            $student->course?->grado
        );

        $nombreRector = $this->limpiarTexto(
            AdministrativoInstitucional::nombreCargo(
                'rector'
            )
        );

        $nombreCoordinacionAcademica = $this->limpiarTexto(
            AdministrativoInstitucional::nombreCargo(
                'coordinacion_academica'
            )
        );

        $nombreCoordinacionConvivencia = $this->limpiarTexto(
            AdministrativoInstitucional::nombreCargo(
                'coordinacion_convivencia'
            )
        );

        return [

            // Página 1: identificación.

            'CV_NombrePadre' => $nombrePadre,

            'CV_CedulaPadre' => $documentoPadre,

            'CV_NombreMadre' => $nombreMadre,

            'CV_CedulaMadre' => $documentoMadre,

            'CV_Estudiante' => $nombreEstudiante,

            'CV_DocumentoEstudiante' =>
                $documentoEstudiante,

            'CV_Grado' => $grado,

            'CV_Jornada' => $this->limpiarTexto(
                $student->course?->jornada
            ),

            // Página 2: motivo de la solicitud.

            'CV_Situacion1' => '',

            'CV_Situacion2' => '',

            'CV_Situacion3' => '',

            // Página 5: declaración de aceptación.

            'CV_Anio' => $this->limpiarTexto(
                $student->periodoLectivo?->nombre
            ),

            // Firma pendiente de confirmación.

            'CV_FirmaPadre' => '',

            'CV_NombrePadreFinal' => $nombrePadre,

            'CV_CedulaPadreFinal' => $documentoPadre,

            // Firma pendiente de confirmación.

            'CV_FirmaMadre' => '',

            'CV_NombreMadreFinal' => $nombreMadre,

            'CV_CedulaMadreFinal' => $documentoMadre,

            'CV_Telefono' => $this->limpiarTexto(
                $acudiente?->telefono
            ),

            'CV_Fecha' => now('America/Bogota')->format('d/m/Y'),

            // Firma pendiente de confirmación.

            'CV_FirmaEstudiante' => $nombreEstudiante,

            'CV_EstudianteFinal' => $nombreEstudiante,

            'CV_DocumentoEstudianteFinal' =>
                $documentoEstudiante,

            'CV_Rector' => $nombreRector,

            // Firma pendiente de confirmación.

            'CV_FirmaRector' => '',

            'CV_CoordinacionAcademica' =>
                $nombreCoordinacionAcademica,

            'CV_CoordinacionConvivencia' =>
                $nombreCoordinacionConvivencia,
        ];
    }

    private function obtenerGuardian(
        Student $student,
        string $tipo
    ): ?Guardian {
        $guardian = $student->guardians()
            ->wherePivot('tipo', $tipo)
            ->where(function ($query) {
                $query
                    ->whereNull('guardians.estado')
                    ->orWhere('guardians.estado', 'activo');
            })
            ->first();

        if ($guardian) {
            return $guardian;
        }

        return Guardian::query()
            ->where('student_id', $student->id)
            ->where('tipo', $tipo)
            ->where(function ($query) {
                $query
                    ->whereNull('estado')
                    ->orWhere('estado', 'activo');
            })
            ->first();
    }

    private function limpiarTexto(
        mixed $valor
    ): string {
        $texto = trim(
            preg_replace(
                '/\s+/u',
                ' ',
                (string) ($valor ?? '')
            ) ?? ''
        );

        return in_array(
            $texto,
            ['*', '-', ''],
            true
        ) ? '' : $texto;
    }
}