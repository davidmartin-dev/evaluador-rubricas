<?php
declare(strict_types=1);

/**
 * @file GeneradorPlantilla.php
 * @brief Genera la hoja de respuestas en PDF (genérica o adaptada a un trabajo).
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Pdf;

use EvaluadorRubricas\Omr\DisenoHoja;

/**
 * @brief Dibuja la hoja de respuestas a partir de DisenoHoja.
 *
 * Hay dos variantes, con las burbujas EXACTAMENTE en las mismas coordenadas,
 * de modo que el lector acepta cualquiera de las dos:
 *  - **Genérica**: 12 grupos × 10 aspectos × 5 niveles, sin datos del trabajo.
 *  - **Adaptada**: muestra el título del trabajo, solo los grupos, aspectos y
 *    niveles de su rúbrica (el resto de burbujas no se imprimen) y una leyenda
 *    con los nombres de los niveles y de los aspectos.
 *
 * Respecto al diseño original se han eliminado las líneas grises verticales
 * entre bloques y se ha bajado 1 mm la línea inferior para dejar al menos
 * 2 mm de papel libre alrededor de las burbujas (recomendación de la
 * validación del motor OMR).
 */
final class GeneradorPlantilla
{
    /** @brief Documento en construcción. */
    private PdfBase $pdf;

    /**
     * @brief Constructor.
     * @param array<string, mixed>|null $trabajo Trabajo (con su rúbrica) para la versión adaptada;
     *                                           null para la hoja genérica.
     * @param int                       $copias  Número de páginas idénticas que se generan.
     */
    public function __construct(private readonly ?array $trabajo = null, private readonly int $copias = 1)
    {
    }

    /**
     * @brief Genera el PDF.
     * @return string Contenido binario del PDF.
     */
    public function generar(): string
    {
        $this->pdf = new PdfBase('P');
        $this->pdf->SetTitle(PdfBase::t($this->trabajo ? 'Hoja de respuestas · ' . $this->trabajo['titulo'] : 'Hoja de respuestas genérica'));
        $this->pdf->SetAuthor(PdfBase::t('Evaluador de Rúbricas'));
        for ($i = 0; $i < max(1, min(60, $this->copias)); $i++) {
            $this->pdf->AddPage();
            $this->pagina();
        }
        return $this->pdf->Output('S');
    }

    /**
     * @brief Límites activos de la hoja.
     * @return array{0: int, 1: int, 2: int} Grupos, aspectos y niveles que se imprimen.
     */
    private function limites(): array
    {
        if ($this->trabajo === null) {
            return [DisenoHoja::MAX_GRUPOS, DisenoHoja::MAX_ASPECTOS, DisenoHoja::MAX_NIVELES];
        }
        $r = $this->trabajo['rubrica'];
        return [(int) $this->trabajo['grupos'], count($r['aspectos']), count($r['niveles'])];
    }

    /**
     * @brief Dibuja una página completa.
     */
    private function pagina(): void
    {
        $p = $this->pdf;
        [$grupos, $aspectos, $niveles] = $this->limites();

        // --- Referencias y orientación ------------------------------------------------
        $p->SetFillColor(0, 0, 0);
        $l = DisenoHoja::LADO_REFERENCIA;
        foreach (DisenoHoja::referencias() as [$x, $y]) {
            $p->Rect($x - $l / 2, $y - $l / 2, $l, $l, 'F');
        }
        $o = DisenoHoja::LADO_ORIENTACION;
        $p->Rect(DisenoHoja::ORIENTACION[0] - $o / 2, DisenoHoja::ORIENTACION[1] - $o / 2, $o, $o, 'F');

        // --- Cabecera: nombre, asignatura y fecha --------------------------------------
        $p->SetDrawColor(0, 0, 0);
        $p->SetLineWidth(0.25);
        $p->SetTextColor(0, 0, 0);
        $p->SetFont('Helvetica', 'B', 10);
        $this->etiqueta('Nombre', 66.0, 14.5);
        $p->Rect(68.5, 11.0, 117.5, 7.0);
        $this->etiqueta($this->trabajo ? 'Trabajo' : 'Asignatura', 66.0, 23.5);
        $p->Rect(68.5, 20.0, 75.5, 7.0);
        $this->etiqueta('Fecha', 156.0, 23.5);
        $p->Rect(158.5, 20.0, 27.5, 7.0);
        $p->SetFont('Helvetica', '', 9);
        $p->Text(167.3, 24.7, '/');
        $p->Text(176.0, 24.7, '/');
        if ($this->trabajo !== null) {
            $p->SetFont('Helvetica', '', 8.5);
            $p->Text(70.0, 24.6, PdfBase::t($p->ajustar((string) $this->trabajo['titulo'], 72.0)));
        }

        // --- Identificación -----------------------------------------------------------
        $p->SetFont('Helvetica', 'B', 10);
        $this->etiqueta('Curso', 66.0, DisenoHoja::Y_CURSO);
        $this->etiqueta('Línea', 122.6, DisenoHoja::Y_CURSO);
        $this->etiqueta('Nº Lista', 66.0, DisenoHoja::Y_LISTA_1);
        $this->etiqueta('Grupo Trabajo', 66.0, DisenoHoja::Y_GRUPO);
        $this->etiqueta('Profesor', 178.3, DisenoHoja::Y_GRUPO);
        foreach (['curso', 'linea', 'lista', 'grupo'] as $campo) {
            $etiquetas = DisenoHoja::etiquetasId($campo);
            foreach (DisenoHoja::burbujasId($campo) as $i => [$x, $y]) {
                if ($campo === 'grupo' && $i >= $grupos) {
                    continue;
                }
                $this->burbuja($x, $y, $etiquetas[$i]);
            }
        }
        $this->burbuja(DisenoHoja::PROFESOR[0], DisenoHoja::PROFESOR[1], 'P');

        $p->SetLineWidth(0.39);
        $p->SetDrawColor(0, 0, 0);
        $p->Line(22.0, 65.0, 188.0, 65.0);

        // --- Bloques de grupos ----------------------------------------------------------
        $p->SetDrawColor(150, 150, 150);
        $p->SetLineWidth(0.2);
        $p->Line(23.5, 132.5, 186.0, 132.5);
        $p->Line(23.5, 198.5, 186.0, 198.5);
        for ($g = 1; $g <= DisenoHoja::MAX_GRUPOS; $g++) {
            $this->bloque($g, $g <= $grupos, $aspectos, $niveles);
        }

        $p->SetDrawColor(0, 0, 0);
        $p->SetLineWidth(0.39);
        $p->Line(22.0, 265.0, 188.0, 265.0);
        $this->pie();
    }

    /**
     * @brief Escribe una etiqueta en negrita alineada a la derecha y centrada verticalmente.
     * @param string $texto Texto UTF-8.
     * @param float  $xFin  x donde termina el texto (mm).
     * @param float  $y     y del centro (mm).
     */
    private function etiqueta(string $texto, float $xFin, float $y): void
    {
        $t = PdfBase::t($texto);
        $this->pdf->Text($xFin - $this->pdf->GetStringWidth($t), $y + 1.15, $t);
    }

    /**
     * @brief Dibuja una burbuja vacía con su letra o número en gris.
     * @param float  $x     Centro x (mm).
     * @param float  $y     Centro y (mm).
     * @param string $texto Etiqueta interior.
     */
    private function burbuja(float $x, float $y, string $texto): void
    {
        $p = $this->pdf;
        $p->SetDrawColor(0, 0, 0);
        $p->SetLineWidth(0.25);
        $p->Circle($x, $y, DisenoHoja::RADIO_BURBUJA, 'D');
        $p->SetTextColor(140, 140, 140);
        $p->SetFont('Helvetica', '', strlen($texto) > 1 ? 4.6 : 5.5);
        $w = $p->GetStringWidth($texto);
        $p->Text($x - $w / 2, $y + 0.7, $texto);
        $p->SetTextColor(0, 0, 0);
    }

    /**
     * @brief Dibuja el bloque de un grupo evaluado.
     * @param int  $g        Grupo (1..12).
     * @param bool $activo   Falso si el trabajo tiene menos grupos (el bloque se anula).
     * @param int  $aspectos Aspectos que se imprimen.
     * @param int  $niveles  Niveles que se imprimen.
     */
    private function bloque(int $g, bool $activo, int $aspectos, int $niveles): void
    {
        $p = $this->pdf;
        [$x0, $y0] = DisenoHoja::inicioFila($g, 1);
        // Barra gris lateral con el rótulo "Grupo N" girado.
        $xBarra = $x0 - 9.5 - 2.655;
        $yBarra = $y0 - 6.5;
        $p->SetFillColor(204, 204, 204);
        $p->Rect($xBarra, $yBarra, 5.31, 57.5, 'F');
        $p->SetTextColor(255, 255, 255);
        $p->SetFont('Helvetica', '', 11);
        $rotulo = 'Grupo ' . $g;
        $p->TextoGirado($xBarra + 4.0, $yBarra + 28.75 + $p->GetStringWidth($rotulo) / 2, $rotulo, 90);
        $p->SetTextColor(0, 0, 0);

        if (!$activo) {
            $p->SetTextColor(170, 170, 170);
            $p->SetFont('Helvetica', 'I', 8);
            $t = PdfBase::t('Sin uso');
            $p->Text($x0 + 12.4 - $p->GetStringWidth($t) / 2, $y0 + 27.5, $t);
            $p->SetTextColor(0, 0, 0);
            return;
        }
        $p->SetFont('Helvetica', 'B', 7);
        for ($n = 0; $n < $niveles; $n++) {
            $t = DisenoHoja::LETRAS[$n];
            $p->Text($x0 + $n * DisenoHoja::PASO_OPCION - $p->GetStringWidth($t) / 2, $y0 - 3.6, $t);
        }
        for ($a = 1; $a <= $aspectos; $a++) {
            [$xa, $ya] = DisenoHoja::inicioFila($g, $a);
            $p->SetFont('Helvetica', 'B', 7.5);
            $t = (string) $a;
            $p->Text($xa - 3.4 - $p->GetStringWidth($t), $ya + 1.0, $t);
            for ($n = 0; $n < $niveles; $n++) {
                [$x, $y] = DisenoHoja::burbuja($g, $a, $n);
                $this->burbuja($x, $y, DisenoHoja::LETRAS[$n]);
            }
        }
    }

    /**
     * @brief Instrucciones (hoja genérica) o leyenda de la rúbrica (hoja adaptada) y ejemplos de marca.
     */
    private function pie(): void
    {
        $p = $this->pdf;
        $p->SetTextColor(0, 0, 0);
        $p->SetXY(22.0, 266.3);
        if ($this->trabajo === null) {
            $p->SetFont('Helvetica', '', 6.6);
            $p->multicelda(118.0, 2.9, 'Usa bolígrafo negro o azul, o un lápiz blando bien apretado, y rellena el círculo por completo. '
                . 'Para anular una respuesta bórrala del todo o tápala con corrector. No escribas fuera de los recuadros ni cerca '
                . 'de los cuadrados negros de las esquinas, y no dobles la hoja.');
        } else {
            $r = $this->trabajo['rubrica'];
            $niveles = [];
            foreach ($r['niveles'] as $i => $n) {
                $niveles[] = DisenoHoja::LETRAS[$i] . ' = ' . $n['titulo'];
            }
            $aspectos = [];
            foreach ($r['aspectos'] as $i => $a) {
                $aspectos[] = ($i + 1) . '. ' . $a['titulo'];
            }
            $p->SetFont('Helvetica', 'B', 6.4);
            $p->multicelda(118.0, 2.7, $p->ajustar("Niveles: " . implode(" · ", $niveles), 116.0));
            $p->SetX(22.0);
            $p->SetFont('Helvetica', '', 6.0);
            $texto = 'Aspectos: ' . implode(' · ', $aspectos);
            // Como máximo tres líneas: se recorta si la rúbrica es muy larga.
            while ($p->numLineas(118.0, $texto) > 3 && mb_strlen($texto) > 20) {
                $texto = mb_substr($texto, 0, -4) . '…';
            }
            $p->multicelda(118.0, 2.6, $texto);
        }
        // Ejemplos de cómo marcar.
        $p->SetFont('Helvetica', '', 6.6);
        $p->Text(156.5 - $p->GetStringWidth(PdfBase::t('Marca así:')), 268.9, PdfBase::t('Marca así:'));
        $p->Text(156.5 - $p->GetStringWidth(PdfBase::t('No así:')), 275.4, PdfBase::t('No así:'));
        $p->SetFillColor(0, 0, 0);
        $p->SetDrawColor(0, 0, 0);
        $p->SetLineWidth(0.25);
        $p->Circle(160.0, 268.0, 2.3, 'F');
        // Aspa, visto, punto y media luna.
        $y = 274.5;
        foreach ([160.0, 167.0, 174.0, 181.0] as $i => $cx) {
            $p->Circle($cx, $y, 2.3, 'D');
            match ($i) {
                0 => [$p->Line($cx - 1.4, $y - 1.4, $cx + 1.4, $y + 1.4), $p->Line($cx - 1.4, $y + 1.4, $cx + 1.4, $y - 1.4)],
                1 => [$p->Line($cx - 1.2, $y, $cx - 0.3, $y + 1.1), $p->Line($cx - 0.3, $y + 1.1, $cx + 1.3, $y - 1.3)],
                2 => $p->Circle($cx, $y, 0.6, 'F'),
                default => $p->Sector($cx, $y, 2.3, 0, 180, 'F'),
            };
        }
    }
}
