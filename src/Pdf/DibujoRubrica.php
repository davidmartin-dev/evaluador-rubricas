<?php
declare(strict_types=1);

/**
 * @file DibujoRubrica.php
 * @brief Dibuja la tabla de una rúbrica en un PDF (con marcas de color opcionales).
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Pdf;

use EvaluadorRubricas\Omr\DisenoHoja;

/**
 * @brief Utilidades de dibujo compartidas por la rúbrica imprimible y el informe.
 */
final class DibujoRubrica
{
    /** @brief Colores (RGB) y forma de cada serie de marcas. */
    public const SERIES = [
        'hetero'   => ['color' => [31, 95, 174], 'forma' => 'circulo', 'nombre' => 'Media del profesorado', 'corto' => 'Profesorado'],
        'personal' => ['color' => [124, 58, 237], 'forma' => 'cuadrado', 'nombre' => 'Autoevaluación del alumno', 'corto' => 'Alumno'],
        'auto'     => ['color' => [46, 125, 91], 'forma' => 'triangulo', 'nombre' => 'Autoevaluación del grupo (media)', 'corto' => 'Su grupo (autoev.)'],
        'co'       => ['color' => [217, 119, 6], 'forma' => 'rombo', 'nombre' => 'Coevaluación (media de otros grupos)', 'corto' => 'Otros grupos (coev.)'],
    ];

    /**
     * @brief Dibuja una rúbrica en forma de tabla.
     *
     * Las filas son los aspectos y las columnas los niveles (A, B, C...). Si se
     * pasan marcas, en la parte inferior de cada fila se dibuja una franja con
     * un símbolo por serie colocado según el nivel medio (interpolado entre las
     * columnas: 1,5 queda entre A y B... en índices 0..n-1).
     *
     * @param PdfBase                                $pdf     Documento.
     * @param array<string, mixed>                   $rubrica Rúbrica.
     * @param float                                  $x       Esquina izquierda (mm).
     * @param float                                  $y       Esquina superior (mm).
     * @param float                                  $ancho   Ancho total (mm).
     * @param float                                  $altoMax Alto disponible (mm).
     * @param array<string, array<int, float|null>>  $marcas  Serie => [aspecto (1..K) => índice medio].
     * @param float                                  $fuente  Tamaño de letra de los descriptores (pt).
     * @return float y final de la tabla (mm).
     */
    public static function tabla(PdfBase $pdf, array $rubrica, float $x, float $y, float $ancho, float $altoMax, array $marcas = [], float $fuente = 7.0): float
    {
        $niveles = $rubrica['niveles'];
        $aspectos = $rubrica['aspectos'];
        $n = count($niveles);
        $anchoAsp = min(48.0, $ancho * 0.22);
        $anchoNivel = ($ancho - $anchoAsp) / max(1, $n);
        $altoCab = 9.0;
        $franja = $marcas ? 4.6 : 0.0;
        $interlinea = $fuente * 0.42;

        // Cabecera: niveles.
        $pdf->SetLineWidth(0.2);
        $pdf->SetDrawColor(120, 120, 120);
        $pdf->SetFillColor(46, 125, 91);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        $pdf->SetXY($x, $y);
        $pdf->celda($anchoAsp, $altoCab, 'Aspecto (peso)', 1, 0, 'C', true);
        foreach ($niveles as $i => $nv) {
            $pdf->SetXY($x + $anchoAsp + $i * $anchoNivel, $y);
            $pdf->celda($anchoNivel, $altoCab / 2, DisenoHoja::LETRAS[$i] . ' · ' . $pdf->ajustar($nv['titulo'], $anchoNivel - 8), 'LTR', 0, 'C', true);
            $pdf->SetXY($x + $anchoAsp + $i * $anchoNivel, $y + $altoCab / 2);
            $pdf->SetFont('Helvetica', '', 6.5);
            $pdf->celda($anchoNivel, $altoCab / 2, 'Valor ' . formato_numero((float) $nv['valor']), 'LBR', 0, 'C', true);
            $pdf->SetFont('Helvetica', 'B', 7.5);
        }
        $pdf->SetTextColor(0, 0, 0);
        $y += $altoCab;

        // Alto de cada fila: el que pidan los textos, sin pasarse del espacio disponible.
        $pdf->SetFont('Helvetica', '', $fuente);
        $altos = [];
        foreach ($aspectos as $a) {
            $lineas = 2;
            foreach ($a['descriptores'] as $d) {
                $lineas = max($lineas, $pdf->numLineas($anchoNivel, (string) $d));
            }
            $pdf->SetFont('Helvetica', 'B', $fuente + 0.5);
            $lineas = max($lineas, $pdf->numLineas($anchoAsp, $a['titulo']) + 1);
            $pdf->SetFont('Helvetica', '', $fuente);
            $altos[] = $lineas * $interlinea + 2 + $franja;
        }
        $disponible = $altoMax - $altoCab;
        $total = array_sum($altos);
        if ($total > $disponible && $total > 0) {
            $minimo = 2 * $interlinea + 2 + $franja;
            $altos = array_map(fn ($h) => max($minimo, $h * $disponible / $total), $altos);
        }

        foreach ($aspectos as $k => $a) {
            $h = $altos[$k];
            $pdf->SetFillColor($k % 2 ? 255 : 246, $k % 2 ? 255 : 248, $k % 2 ? 255 : 250);
            $pdf->Rect($x, $y, $ancho, $h, 'F');
            $pdf->SetDrawColor(150, 150, 150);
            $pdf->Rect($x, $y, $anchoAsp, $h);
            // Título del aspecto y peso.
            $pdf->SetXY($x, $y + 1);
            $pdf->SetFont('Helvetica', 'B', $fuente + 0.5);
            $lineasDisp = max(1, (int) floor(($h - 2 - $franja) / $interlinea) - 1);
            $pdf->multicelda($anchoAsp, $interlinea, self::recortar($pdf, ($k + 1) . '. ' . $a['titulo'], $anchoAsp, $lineasDisp));
            $pdf->SetFont('Helvetica', '', $fuente - 0.5);
            $pdf->SetTextColor(90, 90, 90);
            $pdf->SetXY($x, $y + $h - $franja - $interlinea - 0.6);
            $pdf->celda($anchoAsp, $interlinea, 'Peso ' . $a['peso'], 0, 0, 'L');
            $pdf->SetTextColor(0, 0, 0);
            // Descriptores.
            $pdf->SetFont('Helvetica', '', $fuente);
            $lineasDisp = max(1, (int) floor(($h - 2 - $franja) / $interlinea));
            foreach ($a['descriptores'] as $i => $d) {
                $cx = $x + $anchoAsp + $i * $anchoNivel;
                $pdf->Rect($cx, $y, $anchoNivel, $h);
                $pdf->SetXY($cx, $y + 1);
                $pdf->multicelda($anchoNivel, $interlinea, self::recortar($pdf, (string) $d, $anchoNivel, $lineasDisp));
            }
            // Franja de marcas.
            if ($marcas) {
                $yf = $y + $h - $franja / 2 - 0.3;
                $pdf->SetDrawColor(200, 200, 200);
                $pdf->SetDash(0.6, 0.6);
                $pdf->Line($x + $anchoAsp + $anchoNivel / 2, $yf, $x + $anchoAsp + ($n - 0.5) * $anchoNivel, $yf);
                $pdf->SetDash();
                $puntos = [];
                foreach ($marcas as $serie => $valores) {
                    $v = $valores[$k + 1] ?? null;
                    if ($v === null || !isset(self::SERIES[$serie])) {
                        continue;
                    }
                    $puntos[] = [$serie, $x + $anchoAsp + ($v + 0.5) * $anchoNivel];
                }
                foreach (self::separar($puntos, 2.9) as [$serie, $mx]) {
                    self::simbolo($pdf, $serie, $mx, $yf, 1.35);
                }
            }
            $y += $h;
        }
        return $y;
    }

    /**
     * @brief Separa horizontalmente los marcadores que se solaparían.
     *
     * Los marcadores más cercanos que @p $minimo se agrupan y se reparten con esa
     * separación alrededor del centro del grupo, de modo que todos quedan visibles
     * (por ejemplo, cuando el profesorado y el alumno eligen el mismo nivel). El
     * orden de las series se conserva dentro de cada grupo.
     *
     * @param array<int, array{0: string, 1: float}> $puntos Pares [serie, x].
     * @param float $minimo Distancia mínima entre centros (mm).
     * @return array<int, array{0: string, 1: float}> Pares con la x ajustada.
     */
    public static function separar(array $puntos, float $minimo): array
    {
        $orden = array_keys(self::SERIES);
        usort($puntos, fn ($a, $b) => [$a[1], array_search($a[0], $orden, true)] <=> [$b[1], array_search($b[0], $orden, true)]);
        $grupos = [];
        foreach ($puntos as $p) {
            $ultimo = count($grupos) - 1;
            if ($ultimo >= 0 && $p[1] - end($grupos[$ultimo])[1] < $minimo) {
                $grupos[$ultimo][] = $p;
            } else {
                $grupos[] = [$p];
            }
        }
        $r = [];
        foreach ($grupos as $g) {
            $centro = array_sum(array_column($g, 1)) / count($g);
            $inicio = $centro - (count($g) - 1) * $minimo / 2;
            foreach ($g as $i => $p) {
                $r[] = [$p[0], $inicio + $i * $minimo];
            }
        }
        return $r;
    }

    /**
     * @brief Recorta un texto para que ocupe como máximo un número de líneas.
     * @param PdfBase $pdf    Documento (con la fuente ya fijada).
     * @param string  $texto  Texto UTF-8.
     * @param float   $ancho  Ancho de la columna.
     * @param int     $lineas Líneas máximas.
     * @return string Texto recortado.
     */
    public static function recortar(PdfBase $pdf, string $texto, float $ancho, int $lineas): string
    {
        if ($pdf->numLineas($ancho, $texto) <= $lineas) {
            return $texto;
        }
        $palabras = preg_split('/\s+/u', $texto) ?: [];
        while (count($palabras) > 1) {
            array_pop($palabras);
            $t = implode(' ', $palabras) . '…';
            if ($pdf->numLineas($ancho, $t) <= $lineas) {
                return $t;
            }
        }
        return $pdf->ajustar($texto, $ancho - 2);
    }

    /**
     * @brief Dibuja el símbolo de una serie (círculo, cuadrado, triángulo o rombo).
     * @param PdfBase $pdf   Documento.
     * @param string  $serie hetero | personal | auto | co
     * @param float   $x     Centro x (mm).
     * @param float   $y     Centro y (mm).
     * @param float   $r     Radio aproximado (mm).
     */
    public static function simbolo(PdfBase $pdf, string $serie, float $x, float $y, float $r): void
    {
        $s = self::SERIES[$serie];
        [$cr, $cg, $cb] = $s['color'];
        $pdf->SetFillColor($cr, $cg, $cb);
        $pdf->SetDrawColor(255, 255, 255);
        $pdf->SetLineWidth(0.2);
        match ($s['forma']) {
            'circulo'   => $pdf->Circle($x, $y, $r, 'DF'),
            'cuadrado'  => $pdf->Rect($x - $r * 0.9, $y - $r * 0.9, $r * 1.8, $r * 1.8, 'DF'),
            'triangulo' => $pdf->Polygon([[$x, $y - $r * 1.1], [$x + $r * 1.05, $y + $r * 0.8], [$x - $r * 1.05, $y + $r * 0.8]], 'DF'),
            default     => $pdf->Polygon([[$x, $y - $r * 1.2], [$x + $r, $y], [$x, $y + $r * 1.2], [$x - $r, $y]], 'DF'),
        };
        $pdf->SetLineWidth(0.2);
    }

    /**
     * @brief Leyenda horizontal de las series.
     * @param PdfBase  $pdf    Documento.
     * @param float    $x      Inicio x (mm).
     * @param float    $y      Centro y (mm).
     * @param string[] $series Series a mostrar.
     * @param bool     $cortos Usar los nombres cortos.
     */
    public static function leyenda(PdfBase $pdf, float $x, float $y, array $series, bool $cortos = true): void
    {
        $pdf->SetFont('Helvetica', '', 7);
        $pdf->SetTextColor(0, 0, 0);
        foreach ($series as $s) {
            self::simbolo($pdf, $s, $x + 1.2, $y, 1.2);
            $t = self::SERIES[$s][$cortos ? 'corto' : 'nombre'];
            $pdf->Text($x + 3.5, $y + 1.0, PdfBase::t($t));
            $x += 6 + $pdf->GetStringWidth(PdfBase::t($t));
        }
    }
}
