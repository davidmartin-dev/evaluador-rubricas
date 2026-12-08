<?php
declare(strict_types=1);

/**
 * @file Sinteticas.php
 * @brief Fabricación de hojas escaneadas sintéticas (herramienta de desarrollo).
 *
 * Procede de Corrector de Test v3 y se reutiliza sin cambios de lógica.
 */

/**
 * @class Sinteticas
 * @brief Utilidades para fabricar hojas escaneadas SINTÉTICAS con su "verdad" conocida.
 *
 * Sirven para medir la precisión del lector OMR sin necesidad de exámenes reales:
 * se parte de la hoja en blanco rasterizada, se dibujan marcas de distintos tipos
 * (bolígrafo, lápiz, lápiz flojo, aspas, borrones, dobles marcas) y después se
 * simulan los defectos típicos del escaneo (giro, desplazamiento, estiramiento
 * del alimentador, perspectiva, ruido, desenfoque, sombras, compresión JPEG...).
 *
 * Herramienta de desarrollo: necesita GD e ImageMagick.
 */
final class Sinteticas
{
    private int $semilla;

    /**
     * @brief Constructor: fija la semilla del generador aleatorio para que el banco sea reproducible.
     * @param int $semilla Semilla.
     */
    public function __construct(int $semilla)
    {
        $this->semilla = $semilla;
        mt_srand($semilla);
    }

    /**
     * @brief Número aleatorio uniforme en [min, max].
     * @param float $min Mínimo.
     * @param float $max Máximo.
     * @return float
     */
    public function azar(float $min, float $max): float
    {
        return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
    }

    /**
     * @brief Devuelve verdadero con probabilidad p.
     * @param float $p Probabilidad (0..1).
     * @return bool
     */
    public function probabilidad(float $p): bool
    {
        return mt_rand() / mt_getrandmax() < $p;
    }

    /**
     * Decide qué marca hace el "alumno" en cada pregunta.
     *
     * @param ?array<int, int> $clave     Respuesta correcta de cada pregunta (modo «clase»), o null para azar puro.
     * @param float            $habilidad Probabilidad de acertar en el modo «clase».
     *
     * @return array{verdad: array<int, int[]>, trazos: array<int, array<int, string>>, tipo: array<int, string>}
     */
    public function planMarcas(int $preguntas, int $opciones = 5, ?array $clave = null, float $habilidad = 0.0): array
    {
        $verdad = [];
        $trazos = [];
        $tipo = [];
        for ($p = 1; $p <= $preguntas; $p++) {
            $x = $this->azar(0, 1);
            $elegida = mt_rand(0, $opciones - 1);
            // Modo «clase»: el alumno acierta con probabilidad $habilidad.
            if ($clave !== null) {
                $elegida = $this->probabilidad($habilidad)
                    ? $clave[$p]
                    : ($clave[$p] + mt_rand(1, $opciones - 1)) % $opciones;
            }
            $otra = ($elegida + mt_rand(1, $opciones - 1)) % $opciones;
            if ($x < 0.78) {
                $verdad[$p] = [$elegida];
                $trazos[$p] = [$elegida => 'normal'];
                $tipo[$p] = 'normal';
            } elseif ($x < 0.85) {
                $verdad[$p] = [];
                $trazos[$p] = [];
                $tipo[$p] = 'blanco';
            } elseif ($x < 0.90) {
                $verdad[$p] = [min($elegida, $otra), max($elegida, $otra)];
                $trazos[$p] = [$elegida => 'normal', $otra => 'normal'];
                $tipo[$p] = 'doble';
            } elseif ($x < 0.95) {
                $verdad[$p] = [$elegida];
                $trazos[$p] = [$elegida => 'normal', $otra => 'borrado'];
                $tipo[$p] = 'borrado';
            } else {
                $verdad[$p] = [$elegida];
                $trazos[$p] = [$elegida => 'parcial'];
                $tipo[$p] = 'parcial';
            }
        }
        return ['verdad' => $verdad, 'trazos' => $trazos, 'tipo' => $tipo];
    }

    /**
     * Dibuja una marca sobre la imagen GD.
     *
     * @param string $estilo  normal | borrado | parcial
     * @param string $util    boligrafo | lapiz | lapiz_flojo
     */
    public function dibujarMarca(\GdImage $img, float $cx, float $cy, float $radioPx, string $estilo, string $util, string $forma = 'circulo'): void
    {
        $gris = match ($util) {
            'boligrafo'   => (int) $this->azar(15, 60),
            'lapiz'       => (int) $this->azar(70, 110),
            default       => (int) $this->azar(120, 150),
        };
        if ($estilo === 'borrado') {
            // El borrón conserva una parte (15-35 %) de la intensidad original.
            $gris = (int) (255 - (255 - $gris) * $this->azar(0.15, 0.35));
        }
        $cx += $this->azar(-0.12, 0.12) * $radioPx;
        $cy += $this->azar(-0.12, 0.12) * $radioPx;

        if ($estilo === 'parcial') {
            // Relleno incompleto: garabato que cubre ~60 % del círculo.
            $r = $radioPx * $this->azar(0.55, 0.75);
            $this->disco($img, $cx, $cy, $r, $gris, $util !== 'boligrafo');
            return;
        }
        $r = $radioPx * $this->azar(0.85, 1.08);
        if ($forma === 'cuadrado') {
            $this->cuadrado($img, $cx, $cy, $r, $gris, $util !== 'boligrafo');
        } else {
            $this->disco($img, $cx, $cy, $r, $gris, $util !== 'boligrafo');
        }
    }

    /**
     * @brief Rellena un círculo oscureciendo los píxeles (con textura si es lápiz).
     */
    private function disco(\GdImage $img, float $cx, float $cy, float $r, int $gris, bool $textura): void
    {
        $x0 = (int) floor($cx - $r);
        $x1 = (int) ceil($cx + $r);
        $y0 = (int) floor($cy - $r);
        $y1 = (int) ceil($cy + $r);
        for ($y = $y0; $y <= $y1; $y++) {
            for ($x = $x0; $x <= $x1; $x++) {
                if (($x - $cx) ** 2 + ($y - $cy) ** 2 > $r * $r) {
                    continue;
                }
                $this->tintar($img, $x, $y, $gris, $textura);
            }
        }
    }

    /**
     * @brief Rellena un cuadrado oscureciendo los píxeles (marcas de hojas antiguas).
     */
    private function cuadrado(\GdImage $img, float $cx, float $cy, float $r, int $gris, bool $textura): void
    {
        for ($y = (int) ($cy - $r); $y <= (int) ($cy + $r); $y++) {
            for ($x = (int) ($cx - $r); $x <= (int) ($cx + $r); $x++) {
                $this->tintar($img, $x, $y, $gris, $textura);
            }
        }
    }

    /** Oscurece un píxel (modo multiplicar), con textura granulada si es lápiz. */
    private function tintar(\GdImage $img, int $x, int $y, int $gris, bool $textura): void
    {
        if ($x < 0 || $y < 0 || $x >= imagesx($img) || $y >= imagesy($img)) {
            return;
        }
        $g = $gris;
        if ($textura) {
            $g = (int) min(255, max(0, $gris + $this->azar(-35, 45)));
        }
        $actual = imagecolorat($img, $x, $y) & 0xFF;
        $nuevo = (int) ($actual * $g / 255);
        imagesetpixel($img, $x, $y, ($nuevo << 16) | ($nuevo << 8) | $nuevo);
    }

    /**
     * Estira la imagen verticalmente de forma no uniforme, como hace el rodillo
     * de un alimentador automático: y' = y + A·sin(pi·y/alto).
     */
    public function estirarAlimentador(\GdImage $img, float $amplitudPx): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $salida = imagecreatetruecolor($w, $h);
        imagefill($salida, 0, 0, 0xFFFFFF);
        for ($y = 0; $y < $h; $y++) {
            // Fila de origen para la fila de destino y (inversa aproximada).
            $origen = (int) round($y - $amplitudPx * sin(M_PI * $y / $h));
            if ($origen >= 0 && $origen < $h) {
                imagecopy($salida, $img, 0, $y, 0, $origen, $w, 1);
            }
        }
        return $salida;
    }

    /**
     * Aplica con ImageMagick las degradaciones del escaneo y guarda el JPG final.
     *
     * @param array<string, float|int|bool> $p Parámetros de la degradación.
     */
    public function degradar(string $convert, string $entrada, string $salida, array $p): void
    {
        $w = (int) $p['ancho'];
        $h = (int) $p['alto'];
        $args = [$entrada, '-background', 'white'];
        if (!empty($p['perspectiva'])) {
            $d = (float) $p['perspectiva'];
            $args = array_merge($args, ['-virtual-pixel', 'white', '-distort', 'Perspective',
                sprintf('0,0 %.1f,%.1f  %d,0 %.1f,%.1f  %d,%d %.1f,%.1f  0,%d %.1f,%.1f',
                    $d, $d * 0.5, $w, $w - $d * 0.3, 0.0, $w, $h, $w - 0.0, $h - $d * 0.2, $h, $d * 0.6, $h)]);
        }
        $args = array_merge($args, [
            '-virtual-pixel', 'white',
            '-distort', 'SRT', sprintf('%.1f,%.1f %.4f,%.4f %.3f %.1f,%.1f', $w / 2, $h / 2, $p['escala'], $p['escala'], $p['giro'],
                $w / 2 + (float) $p['dx'], $h / 2 + (float) $p['dy']),
        ]);
        if (!empty($p['sombra'])) {
            $args = array_merge($args, ['(', '-size', $w . 'x' . $h, 'gradient:white-gray' . (int) $p['sombra'], '-rotate', '90', '-resize', $w . 'x' . $h . '!', ')',
                '-compose', 'multiply', '-composite']);
        }
        $args = array_merge($args, [
            '-brightness-contrast', sprintf('%d,%d', (int) $p['brillo'], (int) $p['contraste']),
            '-blur', sprintf('0x%.2f', $p['desenfoque']),
            '-attenuate', sprintf('%.2f', $p['ruido']), '+noise', 'Gaussian',
            '-colorspace', 'Gray',
            '-resize', sprintf('%d%%', (int) $p['resolucion']),
        ]);
        if (!empty($p['boca_abajo'])) {
            $args = array_merge($args, ['-rotate', '180']);
        }
        $args = array_merge($args, ['-quality', (string) (int) $p['calidad'], $salida]);
        $orden = escapeshellarg($convert);
        foreach ($args as $a) {
            $orden .= ' ' . escapeshellarg($a);
        }
        exec($orden . ' 2>&1', $out, $codigo);
        if ($codigo !== 0) {
            throw new RuntimeException('ImageMagick falló: ' . implode("\n", $out));
        }
    }

    /**
     * Parámetros aleatorios de degradación según un nivel de dificultad.
     *
     * @param string $nivel facil | normal | dificil
     */
    public function parametros(string $nivel, int $ancho, int $alto, float $pxmm): array
    {
        $f = match ($nivel) {
            'limpio' => 0.0,
            'facil' => 0.4,
            'dificil' => 1.6,
            default => 1.0,
        };
        return [
            'ancho' => $ancho,
            'alto' => $alto,
            'giro' => $this->azar(-2.0, 2.0) * $f,
            'escala' => 1 + $this->azar(-0.02, 0.02) * $f,
            'dx' => $this->azar(-3, 3) * $pxmm * $f,
            'dy' => $this->azar(-3, 3) * $pxmm * $f,
            'perspectiva' => $nivel === 'dificil' && $this->probabilidad(0.5) ? $this->azar(10, 35) : 0,
            'estiramiento' => $this->azar(0, 1.2) * $pxmm * $f,
            'sombra' => !in_array($nivel, ['limpio', 'facil'], true) && $this->probabilidad(0.4) ? (int) $this->azar(65, 90) : 0,
            'brillo' => (int) $this->azar(-12, 12) * $f,
            'contraste' => (int) $this->azar(-15, 10) * $f,
            'desenfoque' => $nivel === 'limpio' ? 0.3 : $this->azar(0.3, 0.9) * $f,
            'ruido' => $this->azar(0.2, 0.6) * $f,
            'resolucion' => $nivel === 'limpio' ? 100 : (int) round($this->azar(70, 100)),
            'calidad' => $nivel === 'limpio' ? 92 : (int) $this->azar(55, 90),
            'boca_abajo' => $nivel !== 'limpio' && $this->probabilidad(0.08),
        ];
    }
}
