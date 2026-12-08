<?php
declare(strict_types=1);

/**
 * @file LectorHoja.php
 * @brief Motor de reconocimiento óptico de marcas (OMR) de la hoja de rúbricas.
 *
 * Basado en el motor de Corrector de Test v3 del mismo autor.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Lee una hoja de respuestas escaneada.
 *
 * Proceso:
 *  1. Umbral de Otsu para separar papel y tinta.
 *  2. Localización de las 4 marcas de referencia de las esquinas (imagen integral).
 *  3. Orientación: prueba los 4 giros posibles y elige el que hace coincidir
 *     la marca de orientación (admite hojas boca abajo o apaisadas).
 *  4. Homografía hoja (mm) → imagen (px): corrige giro, escala y perspectiva.
 *  5. Ajuste fino de cada fila de burbujas (estiramiento del alimentador).
 *  6. Relleno de cada burbuja normalizado entre papel local y tinta.
 *  7. Clasificación relativa a la propia hoja (ver Clasificador).
 *
 * Se miden SIEMPRE las 120 filas (12 grupos × 10 aspectos) y todos los campos
 * de identificación; la interpretación según la rúbrica de cada trabajo
 * (número de grupos, aspectos y niveles) se hace después, sin volver a leer.
 */
final class LectorHoja
{
    private Imagen $img;         ///< Imagen que se está leyendo.
    private Homografia $h;       ///< Transformación hoja → imagen.
    private float $tinta = 0.0;  ///< Gris medio de las marcas de referencia.

    /**
     * @brief Constructor.
     * @param Clasificador $clasificador Umbrales de marca y duda.
     */
    public function __construct(private readonly Clasificador $clasificador = new Clasificador())
    {
    }

    /**
     * @brief Lee una hoja completa.
     * @param Imagen $imagen Imagen en gris (lado largo ≈ 1754 px).
     * @return ResultadoLectura Rellenos medidos e interpretación.
     * @throws ErrorLectura Si no se localizan las referencias o la orientación.
     */
    public function leer(Imagen $imagen): ResultadoLectura
    {
        $inicio = microtime(true);
        $this->img = $imagen;
        $umbral = $imagen->umbralOtsu();
        $esquinas = $this->localizarReferencias($umbral);
        [$rotacion, $this->h] = $this->orientar($esquinas, $umbral);
        $medidor = new MedidorBurbujas($imagen, $this->h, $this->tinta);

        // --- Burbujas de valoración: 12 grupos × 10 aspectos ------------------------
        $n = DisenoHoja::MAX_GRUPOS * DisenoHoja::MAX_ASPECTOS;
        $ajustes = [];
        $centros = [];
        for ($g = 1; $g <= DisenoHoja::MAX_GRUPOS; $g++) {
            for ($a = 1; $a <= DisenoHoja::MAX_ASPECTOS; $a++) {
                $i = DisenoHoja::indiceFila($g, $a);
                $centros[$i] = DisenoHoja::fila($g, $a);
                $ajustes[$i] = $medidor->ajusteFila($centros[$i]);
            }
        }
        $ajustes = $medidor->suavizarAjustes($ajustes, $n);
        $rellenos = [];
        for ($i = 1; $i <= $n; $i++) {
            $rellenos[$i] = $medidor->medirFila($centros[$i], $ajustes[$i]);
        }

        // --- Identificación -------------------------------------------------------
        $rellenosId = [];
        foreach (DisenoHoja::CAMPOS_ID as $campo) {
            $puntos = DisenoHoja::burbujasId($campo);
            if ($campo === 'lista') {
                // Dos filas físicas: cada una con su propio ajuste fino.
                $f1 = array_slice($puntos, 0, DisenoHoja::POR_FILA_LISTA);
                $f2 = array_slice($puntos, DisenoHoja::POR_FILA_LISTA);
                $rellenosId[$campo] = array_merge(
                    $medidor->medirFila($f1, $medidor->ajusteFila($f1)),
                    $medidor->medirFila($f2, $medidor->ajusteFila($f2))
                );
            } else {
                $rellenosId[$campo] = $medidor->medirFila($puntos, $medidor->ajusteFila($puntos));
            }
        }
        $casilla = [DisenoHoja::PROFESOR];
        $rellenoProfesor = $medidor->medirFila($casilla, $medidor->ajusteFila($casilla))[0];

        $r3 = fn (array $f) => array_map(fn ($v) => round($v, 3), $f);
        $datos = [
            'version'     => 1,
            'rotacion'    => $rotacion,
            'referencias' => $esquinas,
            'homografia'  => array_map(fn ($v) => round($v, 8), $this->h->matriz()),
            'tinta'       => round($this->tinta, 1),
            'umbralOtsu'  => $umbral,
            'pxmm'        => round($medidor->pxmm(), 3),
            'rellenos'    => array_map($r3, $rellenos),
            'rellenosId'  => array_map($r3, $rellenosId),
            'rellenoProfesor' => round($rellenoProfesor, 3),
            'tiempoMs'    => 0,
        ];
        $resultado = ResultadoLectura::clasificar($datos, $this->clasificador);
        $resultado->datos['tiempoMs'] = (int) round((microtime(true) - $inicio) * 1000);
        return $resultado;
    }

    // =====================================================================================
    // Marcas de referencia
    // =====================================================================================

    /**
     * @brief Busca las cuatro marcas de referencia.
     *
     * En cada cuadrante se obtienen varios candidatos (cuadrados oscuros rodeados
     * de claro) y se elige la combinación de cuatro que mejor forma el rectángulo
     * esperado. Así una burbuja rellena o una mancha cerca de una esquina no
     * se confunde con la marca de referencia.
     *
     * @param int $umbral Umbral de Otsu de la imagen.
     * @return array<int, array{0: float, 1: float}> Esquinas de la imagen en orden
     *         superior izq., superior der., inferior der., inferior izq.
     * @throws ErrorLectura Si falta alguna marca o no forman el rectángulo esperado.
     */
    private function localizarReferencias(int $umbral): array
    {
        $w = $this->img->ancho;
        $hgt = $this->img->alto;
        $vertical = $w <= $hgt;
        // Escala aproximada suponiendo que la hoja ocupa casi toda la imagen.
        $pxmm = $vertical ? min($w / DisenoHoja::ANCHO, $hgt / DisenoHoja::ALTO)
                          : min($w / DisenoHoja::ALTO, $hgt / DisenoHoja::ANCHO);
        $lado = DisenoHoja::LADO_REFERENCIA * $pxmm;
        $region = (int) min(round(60 * $pxmm), intdiv($w, 2), intdiv($hgt, 2));
        // Margen blanco virtual alrededor de la imagen: permite encontrar una marca
        // pegada al borde (fuera de la imagen se considera papel).
        $relleno = (int) ceil($lado * 0.7);

        $zonas = [
            [-$relleno, -$relleno],
            [$w - $region, -$relleno],
            [$w - $region, $hgt - $region],
            [-$relleno, $hgt - $region],
        ];
        $nombres = ['superior izquierda', 'superior derecha', 'inferior derecha', 'inferior izquierda'];
        $candidatos = [];
        foreach ($zonas as $i => [$x0, $y0]) {
            $candidatos[$i] = $this->buscarCuadrados($x0, $y0, $region + $relleno, $region + $relleno, $lado, $umbral);
            if ($candidatos[$i] === []) {
                throw new ErrorLectura("No se encuentra la marca de referencia de la esquina {$nombres[$i]}. "
                    . 'Compruebe que la hoja está completa en la imagen y que es una hoja de evaluación por rúbricas.');
            }
        }

        // Distancias esperadas entre marcas (en píxeles) según la orientación de la imagen.
        $ref = DisenoHoja::referencias();
        $anchoMm = $ref[1][0] - $ref[0][0];
        $altoMm = $ref[3][1] - $ref[0][1];
        [$esperadoH, $esperadoV] = $vertical ? [$anchoMm * $pxmm, $altoMm * $pxmm] : [$altoMm * $pxmm, $anchoMm * $pxmm];

        $d = fn ($a, $b) => hypot($a[0] - $b[0], $a[1] - $b[1]);
        $mejor = null;
        $mejorError = INF;
        foreach ($candidatos[0] as $a) {
            foreach ($candidatos[1] as $b) {
                foreach ($candidatos[2] as $c) {
                    foreach ($candidatos[3] as $e) {
                        $arriba = $d($a, $b);
                        $abajo = $d($e, $c);
                        $izq = $d($a, $e);
                        $der = $d($b, $c);
                        // Lados opuestos parecidos, proporción correcta y tamaño coherente.
                        $error = abs($arriba - $abajo) / max($arriba, $abajo)
                               + abs($izq - $der) / max($izq, $der)
                               + abs(($arriba + $abajo) / ($izq + $der) - $esperadoH / $esperadoV)
                               + 0.5 * abs(($arriba + $abajo) / 2 / $esperadoH - 1)
                               - 0.2 * ($a[3] + $b[3] + $c[3] + $e[3]) / 4;
                        if ($error < $mejorError) {
                            $mejorError = $error;
                            $mejor = [$a, $b, $c, $e];
                        }
                    }
                }
            }
        }
        [$a, $b, $c, $e] = $mejor;
        $arriba = $d($a, $b);
        $abajo = $d($e, $c);
        $izq = $d($a, $e);
        $der = $d($b, $c);
        if (abs($arriba - $abajo) > 0.10 * max($arriba, $abajo) || abs($izq - $der) > 0.10 * max($izq, $der)
            || abs(($arriba + $abajo) / ($izq + $der) - $esperadoH / $esperadoV) > 0.08
            || abs(($arriba + $abajo) / 2 / $esperadoH - 1) > 0.25) {
            throw new ErrorLectura('Las marcas de referencia no forman el rectángulo esperado: la hoja está cortada, '
                . 'muy deformada o hay manchas junto a las esquinas.');
        }
        $this->tinta = ($a[2] + $b[2] + $c[2] + $e[2]) / 4;
        return array_map(fn ($p) => [round($p[0], 2), round($p[1], 2)], $mejor);
    }

    /**
     * @brief Localiza dentro de una región los cuadrados oscuros que mejor contrastan con su entorno.
     *
     * Usa una imagen integral de píxeles oscuros: la suma de cualquier
     * rectángulo se obtiene en tiempo constante. Un cuadrado tiene las cuatro
     * esquinas oscuras; una burbuja rellena (redonda) no.
     *
     * @param int   $x0           Esquina x de la región (puede ser negativa: margen virtual blanco).
     * @param int   $y0           Esquina y de la región.
     * @param int   $ancho        Ancho de la región.
     * @param int   $alto         Alto de la región.
     * @param float $ladoEsperado Lado esperado del cuadrado (px).
     * @param int   $umbral       Umbral de tinta.
     * @return array<int, array{0: float, 1: float, 2: float, 3: float}> Hasta 3 candidatos:
     *         centro (x, y), gris medio del interior y puntuación.
     */
    private function buscarCuadrados(int $x0, int $y0, int $ancho, int $alto, float $ladoEsperado, int $umbral): array
    {
        // Imagen integral de píxeles oscuros de la región.
        $integral = array_fill(0, ($ancho + 1) * ($alto + 1), 0);
        $fila = $ancho + 1;
        for ($y = 0; $y < $alto; $y++) {
            $acum = 0;
            for ($x = 0; $x < $ancho; $x++) {
                if ($this->img->valor($x0 + $x, $y0 + $y) < $umbral) {
                    $acum++;
                }
                $integral[($y + 1) * $fila + $x + 1] = $integral[$y * $fila + $x + 1] + $acum;
            }
        }
        $suma = fn (int $x, int $y, int $w, int $h): int =>
            $integral[($y + $h) * $fila + $x + $w] - $integral[$y * $fila + $x + $w]
            - $integral[($y + $h) * $fila + $x] + $integral[$y * $fila + $x];

        $encontrados = [];
        foreach ([0.8, 0.9, 1.0, 1.12, 1.25] as $factor) {
            $s = max(4, (int) round($ladoEsperado * $factor));
            $g = max(2, (int) round($s * 0.45));
            $q = max(1, intdiv($s, 4));
            $area = $s * $s;
            $areaAnillo = ($s + 2 * $g) ** 2 - $area;
            for ($y = $g; $y + $s + $g <= $alto; $y += 2) {
                for ($x = $g; $x + $s + $g <= $ancho; $x += 2) {
                    $dentro = $suma($x, $y, $s, $s);
                    if ($dentro < 0.7 * $area) {
                        continue;
                    }
                    // Un cuadrado tiene las cuatro esquinas oscuras; un círculo relleno no.
                    $esquinas = min(
                        $suma($x, $y, $q, $q),
                        $suma($x + $s - $q, $y, $q, $q),
                        $suma($x, $y + $s - $q, $q, $q),
                        $suma($x + $s - $q, $y + $s - $q, $q, $q),
                    ) / ($q * $q);
                    if ($esquinas < 0.6) {
                        continue;
                    }
                    $anillo = $suma($x - $g, $y - $g, $s + 2 * $g, $s + 2 * $g) - $dentro;
                    $puntos = $dentro / $area - $anillo / $areaAnillo;
                    if ($puntos > 0.55) {
                        $encontrados[] = [$x, $y, $s, $puntos];
                    }
                }
            }
        }
        // Nos quedamos con los mejores candidatos que no se solapen.
        usort($encontrados, fn ($a, $b) => $b[3] <=> $a[3]);
        $elegidos = [];
        foreach ($encontrados as $c) {
            foreach ($elegidos as $e) {
                if (abs($c[0] - $e[0]) < $e[2] && abs($c[1] - $e[1]) < $e[2]) {
                    continue 2;
                }
            }
            $elegidos[] = $c;
            if (count($elegidos) === 3) {
                break;
            }
        }

        $resultado = [];
        foreach ($elegidos as [$bx, $by, $s, $puntos]) {
            // Centro refinado: centroide de los píxeles oscuros del cuadrado ampliado.
            $margen = (int) round($s * 0.25);
            $sx = $sy = 0.0;
            $n = 0;
            $grises = 0;
            $nGris = 0;
            for ($y = $by - $margen; $y < $by + $s + $margen; $y++) {
                for ($x = $bx - $margen; $x < $bx + $s + $margen; $x++) {
                    $v = $this->img->valor($x0 + $x, $y0 + $y);
                    if ($v < $umbral) {
                        $sx += $x;
                        $sy += $y;
                        $n++;
                    }
                    if ($x >= $bx + $s / 4 && $x < $bx + 3 * $s / 4 && $y >= $by + $s / 4 && $y < $by + 3 * $s / 4) {
                        $grises += $v;
                        $nGris++;
                    }
                }
            }
            if ($n > 0) {
                $resultado[] = [$x0 + $sx / $n + 0.5, $y0 + $sy / $n + 0.5, $nGris ? $grises / $nGris : 0.0, $puntos];
            }
        }
        return $resultado;
    }

    /**
     * @brief Prueba los cuatro giros posibles y devuelve el que encaja con la marca de orientación.
     *
     * @param array<int, array{0: float, 1: float}> $esquinasImagen Esquinas encontradas.
     * @param int                                   $umbral         Umbral de tinta.
     * @return array{0: int, 1: Homografia} Giro en grados y homografía hoja->imagen.
     * @throws ErrorLectura Si no se encuentra la marca de orientación.
     */
    private function orientar(array $esquinasImagen, int $umbral): array
    {
        $referencias = DisenoHoja::referencias();
        $proporcion = (DisenoHoja::referencias()[1][0] - $referencias[0][0])
                    / ($referencias[3][1] - $referencias[0][1]); // ancho/alto entre marcas
        $mejor = null;
        $mejorOscuridad = -1.0;
        $papel = (float) $this->img->percentil(90);
        for ($k = 0; $k < 4; $k++) {
            $destino = [];
            for ($i = 0; $i < 4; $i++) {
                $destino[] = $esquinasImagen[($i + $k) % 4];
            }
            $anchoImg = hypot($destino[1][0] - $destino[0][0], $destino[1][1] - $destino[0][1]);
            $altoImg = hypot($destino[3][0] - $destino[0][0], $destino[3][1] - $destino[0][1]);
            if ($altoImg <= 0 || abs($anchoImg / $altoImg - $proporcion) > 0.15) {
                continue; // la proporción no encaja con este giro
            }
            $h = Homografia::desdePuntos($referencias, $destino);
            [$cx, $cy] = $h->aplicar(DisenoHoja::ORIENTACION[0], DisenoHoja::ORIENTACION[1]);
            $radio = DisenoHoja::LADO_ORIENTACION * 0.3 * $h->escalaLocal(DisenoHoja::ORIENTACION[0], DisenoHoja::ORIENTACION[1]);
            $oscuridad = (new MedidorBurbujas($this->img, $h, $this->tinta))->oscuridadDisco($cx, $cy, $radio, $papel);
            if ($oscuridad > $mejorOscuridad) {
                $mejorOscuridad = $oscuridad;
                $mejor = [$k * 90, $h];
            }
        }
        if ($mejor === null || $mejorOscuridad < 0.5) {
            throw new ErrorLectura('No se encuentra la marca de orientación (cuadrado pequeño junto a la esquina superior izquierda).');
        }
        return $mejor;
    }

}
