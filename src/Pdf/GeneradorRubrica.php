<?php
declare(strict_types=1);

/**
 * @file GeneradorRubrica.php
 * @brief Rúbrica imprimible en PDF (A4 apaisado) para repartir al alumnado.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Pdf;

/**
 * @brief Genera un PDF con la rúbrica completa de un trabajo.
 *
 * Se recomienda repartirla junto a la hoja de respuestas para que el
 * alumnado sepa qué significa cada letra (A, B, C...) en cada aspecto.
 */
final class GeneradorRubrica
{
    /**
     * @brief Constructor.
     * @param array<string, mixed> $trabajo Trabajo con su rúbrica.
     * @param string               $centro  Nombre del centro (opcional).
     */
    public function __construct(private readonly array $trabajo, private readonly string $centro = '')
    {
    }

    /**
     * @brief Genera el PDF.
     * @return string Contenido binario del PDF.
     */
    public function generar(): string
    {
        $r = $this->trabajo['rubrica'];
        $pdf = new PdfBase('L');
        $pdf->SetTitle(PdfBase::t('Rúbrica · ' . $r['titulo']));
        $pdf->SetMargins(12, 12, 12);
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->SetXY(12, 11);
        $pdf->celda(273, 7, $r['titulo'], 0, 1);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(80, 80, 80);
        $sub = 'Trabajo: ' . $this->trabajo['titulo'] . ' · Nivel: ' . $r['nivel_educativo']
            . ' · Grupos: ' . $this->trabajo['grupos'] . ($this->centro !== '' ? ' · ' . $this->centro : '');
        $pdf->celda(273, 5, $pdf->ajustar($sub, 270), 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        DibujoRubrica::tabla($pdf, $r, 12, 25, 273, 172, [], 7.5);
        $pdf->SetFont('Helvetica', 'I', 7);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->SetXY(12, 200);
        $pdf->celda(273, 4, 'En la hoja de respuestas, rellena en el bloque de cada grupo la letra del nivel que mejor describe su trabajo en cada aspecto (1, 2, 3... según el orden de esta tabla).', 0, 0, 'L');
        return $pdf->Output('S');
    }
}
