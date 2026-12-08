<?php
declare(strict_types=1);

/**
 * @file DocumentoInforme.php
 * @brief Documento PDF del informe con pie de página numerado.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Pdf;

/**
 * @brief PdfBase con pie de página (título, fecha y «página X de N»).
 */
final class DocumentoInforme extends PdfBase
{
    /** @brief Texto del pie de página. */
    public string $textoPie = '';

    /**
     * @brief Pie de página que FPDF llama automáticamente en cada página.
     */
    public function Footer(): void
    {
        $alto = $this->h;
        $ancho = $this->w;
        $this->SetDrawColor(200, 200, 200);
        $this->SetLineWidth(0.2);
        $this->Line(12, $alto - 10, $ancho - 12, $alto - 10);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(120, 120, 120);
        $this->SetXY(12, $alto - 9.5);
        $this->celda($ancho - 60, 4, $this->ajustar($this->textoPie, $ancho - 64), 0, 0, 'L');
        $this->SetXY($ancho - 48, $alto - 9.5);
        $this->Cell(36, 4, PdfBase::t('Página ') . $this->PageNo() . ' de {nb}', 0, 0, 'R');
        $this->SetTextColor(0, 0, 0);
    }
}
