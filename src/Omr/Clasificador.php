<?php
declare(strict_types=1);

/**
 * @file Clasificador.php
 * @brief Decide qué burbujas están marcadas a partir de su grado de relleno.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Clasificación relativa a la propia hoja.
 *
 * Trabaja solo con números (los rellenos medidos), por lo que puede volver a
 * aplicarse con otros umbrales sin leer otra vez la imagen.
 *
 * La mediana de los rellenos de la hoja representa una burbuja vacía (letra
 * impresa + contorno + ruido del escáner) y cada relleno se reescala:
 * @code
 *     relativo = (relleno - base) / (1 - base)
 * @endcode
 */
final class Clasificador
{
    public const ALTA  = 'alta';  ///< Lectura segura.
    public const MEDIA = 'media'; ///< Lectura aceptada con aviso.
    public const BAJA  = 'baja';  ///< Requiere revisión manual.

    /**
     * @brief Constructor.
     * @param float $umbralMarca   Relleno relativo a partir del cual una burbuja está marcada.
     * @param float $umbralDuda    Relleno relativo a partir del cual una burbuja es dudosa.
     * @param float $margenDominio Diferencia mínima para aceptar una única marca débil.
     */
    public function __construct(
        public readonly float $umbralMarca = 0.45,
        public readonly float $umbralDuda = 0.20,
        public readonly float $margenDominio = 0.15,
    ) {
    }

    /**
     * @brief Relleno de una burbuja vacía en esta hoja (mediana de todos los rellenos).
     * @param float[] $rellenos Rellenos absolutos.
     * @return float Base (0..0,6).
     */
    public static function base(array $rellenos): float
    {
        if ($rellenos === []) {
            return 0.0;
        }
        sort($rellenos);
        $n = count($rellenos);
        $mediana = $n % 2 ? $rellenos[intdiv($n, 2)] : ($rellenos[$n / 2 - 1] + $rellenos[$n / 2]) / 2;
        return min(0.6, max(0.0, $mediana));
    }

    /**
     * @brief Clasificador adaptado a la intensidad con la que marca esta persona.
     *
     * Con bolígrafo el nivel ronda 0,9 y los umbrales no cambian; con un lápiz
     * flojo puede quedarse en 0,4 y los umbrales bajan en proporción.
     *
     * @param float $nivelMarca Mediana del relleno relativo de las marcas claras.
     * @return self Clasificador adaptado.
     */
    public function adaptado(float $nivelMarca): self
    {
        if ($nivelMarca <= 0) {
            return $this;
        }
        $marca = max(0.18, min($this->umbralMarca, 0.55 * $nivelMarca));
        $duda = min($this->umbralDuda, $marca * $this->umbralDuda / $this->umbralMarca);
        return new self($marca, $duda, $this->margenDominio * $marca / $this->umbralMarca);
    }

    /**
     * @brief Intensidad típica de las marcas de una hoja.
     * @param array<int|string, float[]> $filas Rellenos de cada fila.
     * @param float                      $base  Base de la hoja.
     * @return float Mediana de la opción más rellena de las filas que destacan (0 si hay menos de 3).
     */
    public function nivelMarca(array $filas, float $base): float
    {
        $maximos = [];
        foreach ($filas as $fila) {
            $m = max(array_map(fn ($v) => $this->relativo((float) $v, $base), $fila));
            if ($m >= 0.12) {
                $maximos[] = $m;
            }
        }
        if (count($maximos) < 3) {
            return 0.0;
        }
        sort($maximos);
        return $maximos[intdiv(count($maximos), 2)];
    }

    /**
     * @brief Relleno relativo a la base.
     * @param float $relleno Relleno absoluto.
     * @param float $base    Base de la hoja.
     * @return float Relleno relativo (≥ 0).
     */
    public function relativo(float $relleno, float $base): float
    {
        return max(0.0, ($relleno - $base) / max(0.05, 1 - $base));
    }

    /**
     * @brief Interpreta una fila de opciones.
     * @param float[] $rellenos Relleno absoluto de cada opción.
     * @param float   $base     Base de la hoja.
     * @return array{marcadas: int[], confianza: string, aviso: string}
     */
    public function fila(array $rellenos, float $base): array
    {
        $rel = array_map(fn (float $r) => $this->relativo($r, $base), $rellenos);
        $marcadas = [];
        $dudosas = [];
        foreach ($rel as $i => $r) {
            if ($r >= $this->umbralMarca) {
                $marcadas[] = $i;
            } elseif ($r >= $this->umbralDuda) {
                $dudosas[] = $i;
            }
        }
        if ($dudosas === []) {
            return ['marcadas' => $marcadas, 'confianza' => self::ALTA, 'aviso' => ''];
        }
        if ($marcadas !== []) {
            // Una marca clara junto a otra a medias: lo normal es un borrado incompleto.
            return ['marcadas' => $marcadas, 'confianza' => self::MEDIA, 'aviso' => 'posible borrado'];
        }
        if (count($dudosas) === 1) {
            $orden = $rel;
            rsort($orden);
            $medio = ($this->umbralMarca + $this->umbralDuda) / 2;
            if ($orden[0] >= $medio && $orden[0] - ($orden[1] ?? 0) >= $this->margenDominio) {
                return ['marcadas' => $dudosas, 'confianza' => self::MEDIA, 'aviso' => 'marca débil'];
            }
        }
        return ['marcadas' => [], 'confianza' => self::BAJA, 'aviso' => 'marca dudosa'];
    }

    /**
     * @brief Interpreta un campo en el que solo debe haber una marca.
     * @param float[] $rellenos Rellenos absolutos.
     * @param float   $base     Base de la hoja.
     * @return array{indice: ?int, confianza: string} Índice elegido (null = en blanco o dudoso).
     */
    public function seleccionUnica(array $rellenos, float $base): array
    {
        $r = $this->fila($rellenos, $base);
        if (count($r['marcadas']) === 1) {
            return ['indice' => $r['marcadas'][0], 'confianza' => $r['confianza']];
        }
        if ($r['marcadas'] === [] && $r['confianza'] === self::ALTA) {
            return ['indice' => null, 'confianza' => self::ALTA];
        }
        return ['indice' => null, 'confianza' => self::BAJA];
    }

    /**
     * @brief Indica si una casilla suelta está marcada.
     * @param float $relleno Relleno absoluto.
     * @param float $base    Base de la hoja.
     * @return bool Verdadero si supera el umbral de marca.
     */
    public function casilla(float $relleno, float $base): bool
    {
        return $this->relativo($relleno, $base) >= $this->umbralMarca;
    }
}
