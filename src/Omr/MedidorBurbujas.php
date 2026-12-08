<?php
declare(strict_types=1);

/**
 * @file MedidorBurbujas.php
 * @brief Medida del relleno de las burbujas sobre la imagen escaneada.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Mide cuánta tinta hay dentro de cada burbuja, dada la homografía hoja → imagen.
 *
 * Para cada fila de burbujas:
 *  1. Ajuste fino: busca el pequeño desplazamiento (± 1,2 mm) que mejor encaja
 *     el contorno impreso de las burbujas (compensa el estiramiento del papel).
 *  2. Nivel local del papel (percentil 80 alrededor de la fila).
 *  3. Oscuridad media dentro de un disco de 0,62 × radio, normalizada entre
 *     el papel local (0) y la tinta de las referencias (1).
 */
final class MedidorBurbujas
{
    /** @brief Fracción del radio que se mide (evita el contorno impreso). */
    private const FRACCION_INTERIOR = 0.62;

    /** @brief Desplazamiento máximo del ajuste fino de cada fila (mm). */
    private const MARGEN_AJUSTE_MM = 1.2;

    /** @brief Píxeles por milímetro en el centro de la hoja. */
    private float $pxmm;

    /**
     * @brief Constructor.
     * @param Imagen     $img             Imagen en gris.
     * @param Homografia $h               Transformación hoja (mm) → imagen (px).
     * @param float      $tinta           Gris de la tinta de referencia (0 = negro).
     * @param float      $radioMm         Radio de las burbujas (mm).
     * @param int        $filasPorColumna Filas consecutivas que forman un bloque (para suavizar).
     */
    public function __construct(
        private readonly Imagen $img,
        private readonly Homografia $h,
        private readonly float $tinta,
        private readonly float $radioMm = DisenoHoja::RADIO_BURBUJA,
        private readonly int $filasPorColumna = DisenoHoja::MAX_ASPECTOS,
    ) {
        $this->pxmm = $h->escalaLocal(DisenoHoja::ANCHO / 2, DisenoHoja::ALTO / 2);
    }

    /** @brief Escala de la imagen. @return float Píxeles por mm. */
    public function pxmm(): float
    {
        return $this->pxmm;
    }

    /**
     * @brief Desplazamiento que mejor alinea una fila con los contornos impresos.
     * @param array<int, array{0: float, 1: float}> $centrosMm Centros de las burbujas (mm).
     * @return array{0: float, 1: float} Desplazamiento (px).
     */
    public function ajusteFila(array $centrosMm): array
    {
        $puntos = [];
        foreach ($centrosMm as [$x, $y]) {
            $puntos[] = $this->h->aplicar($x, $y);
        }
        $radio = $this->radioMm * $this->pxmm;
        $anillo = [];
        for ($a = 0; $a < 16; $a++) {
            $ang = 2 * M_PI * $a / 16;
            $anillo[] = [cos($ang) * $radio, sin($ang) * $radio];
        }
        $evaluar = function (int $dx, int $dy) use ($puntos, $anillo): int {
            $total = 0;
            foreach ($puntos as [$cx, $cy]) {
                foreach ($anillo as [$ax, $ay]) {
                    $total += 255 - $this->img->valor((int) round($cx + $ax + $dx), (int) round($cy + $ay + $dy));
                }
            }
            return $total;
        };
        $margen = max(2, (int) round(self::MARGEN_AJUSTE_MM * $this->pxmm));
        $mejor = [0, 0];
        $mejorValor = $evaluar(0, 0);
        for ($dy = -$margen; $dy <= $margen; $dy += 2) {
            for ($dx = -$margen; $dx <= $margen; $dx += 2) {
                $v = $evaluar($dx, $dy);
                if ($v > $mejorValor) {
                    $mejorValor = $v;
                    $mejor = [$dx, $dy];
                }
            }
        }
        [$gx, $gy] = $mejor;
        for ($dy = $gy - 1; $dy <= $gy + 1; $dy++) {
            for ($dx = $gx - 1; $dx <= $gx + 1; $dx++) {
                $v = $evaluar($dx, $dy);
                if ($v > $mejorValor) {
                    $mejorValor = $v;
                    $mejor = [$dx, $dy];
                }
            }
        }
        return [(float) $mejor[0], (float) $mejor[1]];
    }

    /**
     * @brief Filtro de mediana (5 filas) sobre los ajustes de un mismo bloque.
     *
     * Evita que una fila con muchas marcas se desplace de forma anómala.
     *
     * @param array<int, array{0: float, 1: float}> $ajustes Ajuste de cada fila (índices 1..n).
     * @param int                                   $n       Número de filas.
     * @return array<int, array{0: float, 1: float}> Ajustes suavizados.
     */
    public function suavizarAjustes(array $ajustes, int $n): array
    {
        $resultado = $ajustes;
        for ($p = 1; $p <= $n; $p++) {
            $bloque = intdiv($p - 1, $this->filasPorColumna);
            $xs = [];
            $ys = [];
            for ($q = $p - 2; $q <= $p + 2; $q++) {
                if ($q >= 1 && $q <= $n && intdiv($q - 1, $this->filasPorColumna) === $bloque) {
                    $xs[] = $ajustes[$q][0];
                    $ys[] = $ajustes[$q][1];
                }
            }
            sort($xs);
            sort($ys);
            $resultado[$p] = [$xs[intdiv(count($xs), 2)], $ys[intdiv(count($ys), 2)]];
        }
        return $resultado;
    }

    /**
     * @brief Mide el relleno (0..1) de cada burbuja de una fila.
     * @param array<int, array{0: float, 1: float}> $centrosMm Centros (mm).
     * @param array{0: float, 1: float}             $ajuste    Desplazamiento (px).
     * @return float[] Relleno de cada burbuja.
     */
    public function medirFila(array $centrosMm, array $ajuste): array
    {
        $radio = $this->radioMm * $this->pxmm;
        $centros = [];
        foreach ($centrosMm as [$x, $y]) {
            [$cx, $cy] = $this->h->aplicar($x, $y);
            $centros[] = [$cx + $ajuste[0], $cy + $ajuste[1]];
        }
        $papel = $this->papelLocal($centros, $radio);
        $resultado = [];
        foreach ($centros as [$cx, $cy]) {
            $resultado[] = $this->oscuridadDisco($cx, $cy, $radio * self::FRACCION_INTERIOR, $papel);
        }
        return $resultado;
    }

    /**
     * @brief Gris del papel alrededor de una fila (percentil 80 de la zona).
     * @param array<int, array{0: float, 1: float}> $centros Centros (px).
     * @param float                                 $radio   Radio (px).
     * @return float Nivel de gris del papel.
     */
    private function papelLocal(array $centros, float $radio): float
    {
        $xs = array_column($centros, 0);
        $ys = array_column($centros, 1);
        $x0 = (int) floor(min($xs) - 2 * $radio);
        $x1 = (int) ceil(max($xs) + 2 * $radio);
        $y0 = (int) floor(min($ys) - 2 * $radio);
        $y1 = (int) ceil(max($ys) + 2 * $radio);
        $hist = array_fill(0, 256, 0);
        $n = 0;
        for ($y = $y0; $y <= $y1; $y++) {
            for ($x = $x0; $x <= $x1; $x++) {
                $hist[$this->img->valor($x, $y)]++;
                $n++;
            }
        }
        $objetivo = $n * 0.80;
        $acum = 0;
        for ($i = 0; $i < 256; $i++) {
            $acum += $hist[$i];
            if ($acum >= $objetivo) {
                return (float) $i;
            }
        }
        return 255.0;
    }

    /**
     * @brief Oscuridad media dentro de un disco.
     * @param float $cx    Centro x (px).
     * @param float $cy    Centro y (px).
     * @param float $radio Radio (px).
     * @param float $papel Gris del papel.
     * @return float 0 = papel, 1 = tinta.
     */
    public function oscuridadDisco(float $cx, float $cy, float $radio, float $papel): float
    {
        $rango = max(20.0, $papel - $this->tinta);
        $r2 = $radio * $radio;
        $suma = 0.0;
        $n = 0;
        for ($y = (int) floor($cy - $radio); $y <= (int) ceil($cy + $radio); $y++) {
            $dy = $y + 0.5 - $cy;
            for ($x = (int) floor($cx - $radio); $x <= (int) ceil($cx + $radio); $x++) {
                $dx = $x + 0.5 - $cx;
                if ($dx * $dx + $dy * $dy > $r2) {
                    continue;
                }
                $o = ($papel - $this->img->valor($x, $y)) / $rango;
                $suma += $o < 0 ? 0 : ($o > 1 ? 1 : $o);
                $n++;
            }
        }
        return $n > 0 ? $suma / $n : 0.0;
    }
}
