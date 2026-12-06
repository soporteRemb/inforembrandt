<?php

namespace App\Services\DocumentosEstudiante;

use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Contracts\View\View;

class RaePdf
{
    public function generar(Student $student): View
    {
        return view(
            'documentos.formato-rae',
            [
                'student' => $student,

                'campos' => $this->prepararDatos($student),

                'plantillaUrl' => route(
                    'students.pdf.plantilla',
                    ['tipo' => 'rae']
                ),

                'nombreArchivo' =>
                    'rae-'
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

        $nombreEstudiante = $this->limpiarTexto(
            implode(' ', [
                $student->primer_nombre,
                $student->segundo_nombre,
                $student->primer_apellido,
                $student->segundo_apellido,
            ])
        );

        $grado = $this->limpiarTexto(
            $student->course?->grado
        );

        // Responsable de la última página:
        // padre, madre o acudiente.

        $responsable = $padre ?? $madre ?? $acudiente;

        $nombreResponsable = $this->limpiarTexto(
            $responsable?->nombre
        );

        $documentoResponsable = $this->limpiarTexto(
            $responsable?->documento
        );

        // Primera página:
        // abreviar únicamente cuando aparecen ambos padres.

        if ($padre && $madre) {

            $responsables = implode(
                ' y ',
                array_filter([
                    $this->abreviarNombre($padre->nombre),
                    $this->abreviarNombre($madre->nombre),
                ])
            );

        } else {

            $responsables = $nombreResponsable;
        }

        return [

            // Página 1: compromiso y aceptación.

            'RAE_Responsables' => $responsables,

            'RAE_Estudiante' => $nombreEstudiante,

            'RAE_Grado' => $grado,

            // Página 7: declaración final.

            'RAE_Responsable' => $nombreResponsable,

            'RAE_Cedula' => $documentoResponsable,

            'RAE_LugarExpedicion' => '',

            'RAE_EstudianteFinal' => $nombreEstudiante,

            'RAE_GradoFinal' => $grado,

            // Nombres completos en los espacios de firma.

            'RAE_FirmaResponsable' => $nombreResponsable,

            'RAE_FirmaEstudiante' => $nombreEstudiante,

            'RAE_CedulaFirma' => $documentoResponsable,

            'RAE_GradoFirma' => $grado,

            // Fecha pendiente de confirmación.

            'RAE_Fecha' => now()->format('d-m-Y'),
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

    private function abreviarNombre(
        ?string $nombre
    ): string {
        $nombre = $this->limpiarTexto($nombre);

        if ($nombre === '') {
            return '';
        }

        $partes = explode(' ', $nombre);

        $cantidad = count($partes);

        if ($cantidad <= 2) {
            return $nombre;
        }

        $indiceApellido = $cantidad >= 4
            ? $cantidad - 2
            : 1;

        return $partes[0]
            . ' '
            . $partes[$indiceApellido];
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