<?php
declare(strict_types=1);

/**
 * @file Anotador.php
 * @brief Dibuja sobre la hoja enderezada lo que ha entendido el lector.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Servicio;

use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Omr\DisenoHoja;
use EvaluadorRubricas\Omr\Rectificador;

/**
 * @brief Anotaciones de revisión dibujadas al vuelo con GD.
 *
 * - Anillo verde: valoración aceptada en cada fila activa.
 * - Recuadro magenta: fila pendiente de revisión.
 * - Anillo azul: identificación (curso, línea, número, grupo o casilla P).
 *
 * Como se dibujan cada vez a partir del JSON, reflejan siempre las
 * correcciones manuales más recientes.
 */
final class Anotador
{
    /**
     * @brief Genera el JPG anotado.
     * @param string               $ruta    Imagen enderezada (840 × 1188 px).
     * @param array<string, mixed> $hoja    Hoja guardada.
     * @param array<string, mixed> $trabajo Trabajo con su rúbrica.
     * @return string Contenido JPEG.
     */
    public static function anotar(string $ruta, array $hoja, array $trabajo): string
    {
        $img = imagecreatefromjpeg($ruta);
        if ($img === false) {
            return (string) file_get_contents($ruta);
        }
        imagepalettetotruecolor($img);
        $k = Rectificador::PX_POR_MM;
        $r = (int) round(DisenoHoja::RADIO_BURBUJA * $k * 2 + 6);
        $verde = imagecolorallocatealpha($img, 22, 163, 74, 0);
        $magenta = imagecolorallocatealpha($img, 219, 39, 119, 0);
        $azul = imagecolorallocatealpha($img, 37, 99, 235, 0);
        $velo = imagecolorallocatealpha($img, 255, 255, 255, 50);
        imagesetthickness($img, 3);
        $i = Escaneos::interpretar($hoja, $trabajo);

        // Bloques sin uso en este trabajo: velo blanco para que no distraigan.
        $numGrupos = (int) $trabajo['grupos'];
        for ($g = $numGrupos + 1; $g <= DisenoHoja::MAX_GRUPOS; $g++) {
            [$x, $y] = DisenoHoja::inicioFila($g, 1);
            imagefilledrectangle($img, (int) (($x - 5) * $k), (int) (($y - 5) * $k), (int) (($x + 28) * $k), (int) (($y + 57) * $k), $velo);
        }

        foreach ($i['valoraciones'] as $g => $filas) {
            foreach ($filas as $a => $v) {
                if ($v !== null) {
                    [$x, $y] = DisenoHoja::burbuja($g, $a, $v);
                    imageellipse($img, (int) round($x * $k), (int) round($y * $k), $r, $r, $verde);
                }
            }
        }
        foreach ($i['pendientes'] as $p) {
            [$g, $a] = array_map('intval', explode('-', $p));
            [$x, $y] = DisenoHoja::inicioFila($g, $a);
            imagerectangle($img, (int) (($x - 3.6) * $k), (int) (($y - 3.0) * $k),
                (int) (($x + 4 * DisenoHoja::PASO_OPCION + 3.6) * $k), (int) (($y + 3.0) * $k), $magenta);
        }
        if ($i['tipo'] === 'profesor') {
            [$x, $y] = DisenoHoja::PROFESOR;
            imageellipse($img, (int) round($x * $k), (int) round($y * $k), $r, $r, $azul);
        } else {
            $sel = [
                'curso' => $i['curso'] === null ? null : array_search((string) $i['curso'], DisenoHoja::CURSOS, true),
                'linea' => $i['linea'] === null ? null : array_search($i['linea'], DisenoHoja::LINEAS, true),
                'lista' => $i['lista'] === null ? null : $i['lista'] - 1,
                'grupo' => $i['grupo'] === null ? null : $i['grupo'] - 1,
            ];
            foreach ($sel as $campo => $idx) {
                $puntos = DisenoHoja::burbujasId($campo);
                if ($idx !== null && $idx !== false && isset($puntos[$idx])) {
                    [$x, $y] = $puntos[$idx];
                    imageellipse($img, (int) round($x * $k), (int) round($y * $k), $r, $r, $azul);
                }
            }
        }
        ob_start();
        imagejpeg($img, null, 82);
        return (string) ob_get_clean();
    }
}
