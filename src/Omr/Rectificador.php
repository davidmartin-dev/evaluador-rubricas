<?php
declare(strict_types=1);

/**
 * @file Rectificador.php
 * @brief Endereza una hoja escaneada a escala fija.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Genera una imagen en la que la hoja aparece recta y sin perspectiva.
 *
 * Se guarda esta imagen (840 × 1188 px) para la revisión manual: ocupa poco y
 * las anotaciones se dibujan directamente a partir de las coordenadas en mm
 * de DisenoHoja.
 */
final class Rectificador
{
    /** @brief Resolución de la imagen enderezada (píxeles por mm). */
    public const PX_POR_MM = 4.0;

    /**
     * @brief Endereza la imagen con interpolación bilineal.
     * @param Imagen     $origen Imagen escaneada en gris.
     * @param Homografia $h      Transformación hoja (mm) → imagen (px).
     * @param float      $pxmm   Resolución de salida.
     * @return Imagen Hoja enderezada.
     */
    public static function rectificar(Imagen $origen, Homografia $h, float $pxmm = self::PX_POR_MM): Imagen
    {
        $ancho = (int) round(DisenoHoja::ANCHO * $pxmm);
        $alto = (int) round(DisenoHoja::ALTO * $pxmm);
        [$m0, $m1, $m2, $m3, $m4, $m5, $m6, $m7, $m8] = $h->matriz();
        $px = $origen->pixeles();
        $w = $origen->ancho;
        $hh = $origen->alto;
        $paso = 1 / $pxmm;
        $filas = [];
        for ($v = 0; $v < $alto; $v++) {
            $ymm = ($v + 0.5) * $paso;
            $xmm = 0.5 * $paso;
            // Numeradores y denominador son lineales en x: se actualizan por incrementos.
            $nx = $m0 * $xmm + $m1 * $ymm + $m2;
            $ny = $m3 * $xmm + $m4 * $ymm + $m5;
            $d = $m6 * $xmm + $m7 * $ymm + $m8;
            $dnx = $m0 * $paso;
            $dny = $m3 * $paso;
            $dd = $m6 * $paso;
            $fila = '';
            for ($u = 0; $u < $ancho; $u++) {
                $sx = $nx / $d - 0.5;
                $sy = $ny / $d - 0.5;
                $x0 = (int) floor($sx);
                $y0 = (int) floor($sy);
                if ($x0 < 0 || $y0 < 0 || $x0 >= $w - 1 || $y0 >= $hh - 1) {
                    $fila .= "\xFF";
                } else {
                    $fx = $sx - $x0;
                    $fy = $sy - $y0;
                    $i = $y0 * $w + $x0;
                    $a = ord($px[$i]);
                    $b = ord($px[$i + 1]);
                    $c = ord($px[$i + $w]);
                    $e = ord($px[$i + $w + 1]);
                    $fila .= chr((int) (($a + ($b - $a) * $fx) * (1 - $fy) + ($c + ($e - $c) * $fx) * $fy));
                }
                $nx += $dnx;
                $ny += $dny;
                $d += $dd;
            }
            $filas[] = $fila;
        }
        return new Imagen($ancho, $alto, implode('', $filas));
    }
}
