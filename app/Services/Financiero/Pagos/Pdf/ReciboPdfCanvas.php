<?php

namespace App\Services\Financiero\Pagos\Pdf;

use setasign\Fpdi\Fpdi;

class ReciboPdfCanvas
{
    protected Fpdi $pdf;

    public function __construct()
    {
        $this->pdf = new class(
            'P',
            'mm',
            'Letter'
        ) extends Fpdi {

            protected function _putheader()
            {
                if (version_compare($this->PDFVersion, '1.7', '<')) {
                    $this->PDFVersion = '1.7';
                }

                parent::_putheader();
            }

            protected function _putcatalog()
            {
                parent::_putcatalog();

                $this->_put(
                    '/ViewerPreferences <<'
                    . ' /PrintScaling /None'
                    . ' /PickTrayByPDFSize true'
                    . ' >>'
                );
            }
        };

        $this->pdf->SetAutoPageBreak(false);
        $this->pdf->SetMargins(0, 0, 0);
    }

    public function agregarPagina(): void
    {
        $this->pdf->AddPage('P', 'Letter');
    }

    public function pdf(): Fpdi
    {
        return $this->pdf;
    }

    public function guardar(string $rutaAbsoluta): void
    {
        $this->pdf->Output('F', $rutaAbsoluta);
    }
}