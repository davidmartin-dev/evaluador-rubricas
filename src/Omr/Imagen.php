<?php
declare(strict_types=1);

/**
 * @file Imagen.php
 * @brief Imagen en escala de grises de 8 bits guardada como cadena binaria.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Imagen en gris: un byte por píxel, fila a fila.
 *
 * Mucho más rápida y ligera que consultar GD píxel a píxel con
 * imagecolorat(), que era el cuello de botella de los lectores antiguos.
 */
final class Imagen
{
    /**
     * @brief Constructor.
     * @param int    $ancho   Ancho en píxeles.
     * @param int    $alto    Alto en píxeles.
     * @param string $pixeles Búfer de ancho × alto bytes (0 = negro, 255 = blanco).
     * @throws \InvalidArgumentException Si el tamaño del búfer no coincide.
     */
    public function __construct(
        public readonly int $ancho,
        public readonly int $alto,
        private readonly string $pixeles,
    ) {
        if (strlen($pixeles) !== $ancho * $alto) {
            throw new \InvalidArgumentException('El tamaño del búfer no coincide con las dimensiones de la imagen.');
        }
    }

    /**
     * @brief Valor de gris de un píxel. Fuera de la imagen devuelve blanco.
     * @param int $x Columna.
     * @param int $y Fila.
     * @return int 0 (negro) .. 255 (blanco).
     */
    public function valor(int $x, int $y): int
    {
        if ($x < 0 || $y < 0 || $x >= $this->ancho || $y >= $this->alto) {
            return 255;
        }
        return ord($this->pixeles[$y * $this->ancho + $x]);
    }

    /**
     * @brief Búfer de píxeles en bruto.
     * @return string ancho × alto bytes.
     */
    public function pixeles(): string
    {
        return $this->pixeles;
    }

    /**
     * @brief Histograma de 256 niveles.
     * @return int[] Número de píxeles de cada nivel de gris.
     */
    public function histograma(): array
    {
        $h = array_fill(0, 256, 0);
        foreach (count_chars($this->pixeles, 1) as $byte => $n) {
            $h[$byte] = $n;
        }
        return $h;
    }

    /**
     * @brief Umbral global de Otsu.
     *
     * Nivel de gris que mejor separa "papel" de "tinta" maximizando la
     * varianza entre las dos clases.
     *
     * @return int Umbral (0..255).
     */
    public function umbralOtsu(): int
    {
        $h = $this->histograma();
        $total = $this->ancho * $this->alto;
        $suma = 0.0;
        for ($i = 0; $i < 256; $i++) {
            $suma += $i * $h[$i];
        }
        $sumaFondo = 0.0;
        $pesoFondo = 0;
        $mejor = 0.0;
        $umbral = 128;
        for ($t = 0; $t < 256; $t++) {
            $pesoFondo += $h[$t];
            if ($pesoFondo === 0) {
                continue;
            }
            $pesoFrente = $total - $pesoFondo;
            if ($pesoFrente === 0) {
                break;
            }
            $sumaFondo += $t * $h[$t];
            $mediaFondo = $sumaFondo / $pesoFondo;
            $mediaFrente = ($suma - $sumaFondo) / $pesoFrente;
            $varianza = $pesoFondo * $pesoFrente * ($mediaFondo - $mediaFrente) ** 2;
            if ($varianza > $mejor) {
                $mejor = $varianza;
                $umbral = $t;
            }
        }
        return $umbral;
    }

    /**
     * @brief Percentil de los niveles de gris de toda la imagen.
     * @param float $p Percentil (0..100).
     * @return int Nivel de gris.
     */
    public function percentil(float $p): int
    {
        $h = $this->histograma();
        $objetivo = ($this->ancho * $this->alto) * $p / 100;
        $acumulado = 0;
        for ($i = 0; $i < 256; $i++) {
            $acumulado += $h[$i];
            if ($acumulado >= $objetivo) {
                return $i;
            }
        }
        return 255;
    }

    /**
     * @brief Crea la imagen a partir de un recurso GD (luminancia BT.601).
     * @param \GdImage $gd Imagen GD.
     * @return self Imagen en gris.
     */
    public static function desdeGd(\GdImage $gd): self
    {
        $ancho = imagesx($gd);
        $alto  = imagesy($gd);
        if (!imageistruecolor($gd)) {
            imagepalettetotruecolor($gd);
        }
        $filas = [];
        for ($y = 0; $y < $alto; $y++) {
            $fila = '';
            for ($x = 0; $x < $ancho; $x++) {
                $rgb = imagecolorat($gd, $x, $y);
                $gris = (int) ((($rgb >> 16) & 0xFF) * 0.299 + (($rgb >> 8) & 0xFF) * 0.587 + ($rgb & 0xFF) * 0.114);
                $fila .= chr($gris);
            }
            $filas[] = $fila;
        }
        return new self($ancho, $alto, implode('', $filas));
    }

    /**
     * @brief Convierte la imagen en un recurso GD de color verdadero.
     *
     * Se construye un BMP de 8 bits en memoria y se carga con
     * imagecreatefromstring(): es decenas de veces más rápido que imagesetpixel().
     *
     * @return \GdImage Imagen GD.
     * @throws \RuntimeException Si GD no puede crear la imagen.
     */
    public function aGd(): \GdImage
    {
        $relleno = (4 - $this->ancho % 4) % 4;
        $tamFila = $this->ancho + $relleno;
        $offset = 14 + 40 + 1024;
        $tamDatos = $tamFila * $this->alto;
        $bmp = 'BM' . pack('VvvV', $offset + $tamDatos, 0, 0, $offset)
             . pack('VVVvvVVVVVV', 40, $this->ancho, $this->alto, 1, 8, 0, $tamDatos, 2835, 2835, 256, 0);
        for ($i = 0; $i < 256; $i++) {
            $bmp .= chr($i) . chr($i) . chr($i) . "\0";
        }
        $pad = str_repeat("\0", $relleno);
        $filas = [];
        for ($y = $this->alto - 1; $y >= 0; $y--) {
            $filas[] = substr($this->pixeles, $y * $this->ancho, $this->ancho) . $pad;
        }
        $gd = imagecreatefromstring($bmp . implode('', $filas));
        if ($gd === false) {
            throw new \RuntimeException('GD no pudo crear la imagen.');
        }
        imagepalettetotruecolor($gd);
        return $gd;
    }

    /**
     * @brief Ajuste de niveles: lleva $negro a 0 y $blanco a 255 (mejora el contraste).
     * @param int $negro  Nivel que pasa a negro.
     * @param int $blanco Nivel que pasa a blanco.
     * @return self Nueva imagen.
     */
    public function niveles(int $negro, int $blanco): self
    {
        $blanco = max($negro + 10, min(255, $blanco));
        $desde = '';
        $hasta = '';
        for ($i = 0; $i < 256; $i++) {
            $desde .= chr($i);
            $v = (int) round(($i - $negro) * 255 / ($blanco - $negro));
            $hasta .= chr(max(0, min(255, $v)));
        }
        return new self($this->ancho, $this->alto, strtr($this->pixeles, $desde, $hasta));
    }
}
