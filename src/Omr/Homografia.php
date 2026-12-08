<?php
declare(strict_types=1);

/**
 * @file Homografia.php
 * @brief Transformación proyectiva (homografía) entre dos planos.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Matriz 3×3 que lleva milímetros de la hoja a píxeles de la imagen.
 *
 * A partir de 4 parejas de puntos corrige a la vez desplazamiento, giro,
 * escala, inclinación y perspectiva (método DLT con h33 = 1).
 */
final class Homografia
{
    /**
     * @brief Constructor privado: use desdePuntos() o desdeMatriz().
     * @param float[] $m Matriz 3×3 por filas (9 valores).
     */
    private function __construct(private readonly array $m)
    {
    }

    /**
     * @brief Calcula la homografía que lleva cada $origen[i] a $destino[i].
     * @param array<int, array{0: float, 1: float}> $origen  4 puntos de origen.
     * @param array<int, array{0: float, 1: float}> $destino 4 puntos de destino.
     * @return self Homografía.
     * @throws \InvalidArgumentException Si no hay exactamente 4 parejas.
     * @throws \RuntimeException Si los puntos están alineados.
     */
    public static function desdePuntos(array $origen, array $destino): self
    {
        if (count($origen) !== 4 || count($destino) !== 4) {
            throw new \InvalidArgumentException('La homografía necesita exactamente 4 parejas de puntos.');
        }
        $a = [];
        $b = [];
        for ($i = 0; $i < 4; $i++) {
            [$x, $y] = $origen[$i];
            [$u, $v] = $destino[$i];
            $a[] = [$x, $y, 1, 0, 0, 0, -$u * $x, -$u * $y];
            $b[] = $u;
            $a[] = [0, 0, 0, $x, $y, 1, -$v * $x, -$v * $y];
            $b[] = $v;
        }
        $h = self::resolver($a, $b);
        $h[] = 1.0;
        return new self($h);
    }

    /**
     * @brief Transforma un punto.
     * @param float $x Coordenada x de origen.
     * @param float $y Coordenada y de origen.
     * @return array{0: float, 1: float} Punto transformado.
     */
    public function aplicar(float $x, float $y): array
    {
        $m = $this->m;
        $w = $m[6] * $x + $m[7] * $y + $m[8];
        if (abs($w) < 1e-12) {
            $w = 1e-12;
        }
        return [
            ($m[0] * $x + $m[1] * $y + $m[2]) / $w,
            ($m[3] * $x + $m[4] * $y + $m[5]) / $w,
        ];
    }

    /**
     * @brief Factor de escala local (píxeles por mm) alrededor de un punto.
     * @param float $x Coordenada x (mm).
     * @param float $y Coordenada y (mm).
     * @return float Escala media en los dos ejes.
     */
    public function escalaLocal(float $x, float $y): float
    {
        [$x0, $y0] = $this->aplicar($x, $y);
        [$x1, $y1] = $this->aplicar($x + 1, $y);
        [$x2, $y2] = $this->aplicar($x, $y + 1);
        return (hypot($x1 - $x0, $y1 - $y0) + hypot($x2 - $x0, $y2 - $y0)) / 2;
    }

    /**
     * @brief Coeficientes de la matriz.
     * @return float[] 9 valores por filas.
     */
    public function matriz(): array
    {
        return $this->m;
    }

    /**
     * @brief Reconstruye una homografía guardada.
     * @param float[] $m 9 valores por filas.
     * @return self Homografía.
     * @throws \InvalidArgumentException Si no hay 9 valores.
     */
    public static function desdeMatriz(array $m): self
    {
        if (count($m) !== 9) {
            throw new \InvalidArgumentException('La matriz de homografía debe tener 9 valores.');
        }
        return new self(array_map('floatval', array_values($m)));
    }

    /**
     * @brief Resuelve un sistema lineal por eliminación gaussiana con pivoteo parcial.
     * @param array<int, float[]> $a Matriz de coeficientes.
     * @param float[]             $b Términos independientes.
     * @return float[] Solución.
     * @throws \RuntimeException Si el sistema es singular.
     */
    private static function resolver(array $a, array $b): array
    {
        $n = count($b);
        for ($c = 0; $c < $n; $c++) {
            $pivote = $c;
            for ($f = $c + 1; $f < $n; $f++) {
                if (abs($a[$f][$c]) > abs($a[$pivote][$c])) {
                    $pivote = $f;
                }
            }
            if (abs($a[$pivote][$c]) < 1e-12) {
                throw new \RuntimeException('Los puntos de referencia están alineados: no se puede calcular la homografía.');
            }
            [$a[$c], $a[$pivote]] = [$a[$pivote], $a[$c]];
            [$b[$c], $b[$pivote]] = [$b[$pivote], $b[$c]];
            for ($f = $c + 1; $f < $n; $f++) {
                $k = $a[$f][$c] / $a[$c][$c];
                for ($j = $c; $j < $n; $j++) {
                    $a[$f][$j] -= $k * $a[$c][$j];
                }
                $b[$f] -= $k * $b[$c];
            }
        }
        $x = array_fill(0, $n, 0.0);
        for ($f = $n - 1; $f >= 0; $f--) {
            $s = $b[$f];
            for ($j = $f + 1; $j < $n; $j++) {
                $s -= $a[$f][$j] * $x[$j];
            }
            $x[$f] = $s / $a[$f][$f];
        }
        return $x;
    }
}
