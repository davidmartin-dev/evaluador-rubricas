<?php
declare(strict_types=1);

/**
 * @file PdfBase.php
 * @brief Extensión de FPDF con las primitivas gráficas que necesita la aplicación.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Pdf;

require_once dirname(__DIR__, 2) . '/lib/fpdf/fpdf.php';

/**
 * @brief Subclase de FPDF 1.9 (sin modificar la librería) con utilidades comunes.
 *
 * Añade texto UTF-8, círculos, elipses, sectores, polígonos, líneas
 * discontinuas, transparencia simple por color y texto girado.
 */
class PdfBase extends \FPDF
{
    /**
     * @brief Crea un documento A4 en milímetros sin salto de página automático.
     * @param string $orientacion P (vertical) o L (apaisado).
     */
    public function __construct(string $orientacion = 'P')
    {
        parent::__construct($orientacion, 'mm', 'A4');
        $this->SetCreator('Evaluador de Rúbricas');
        $this->SetAutoPageBreak(false);
    }

    /**
     * @brief Convierte texto UTF-8 a Windows-1252 (codificación de las fuentes estándar de PDF).
     *
     * Sustituye a utf8_decode(), obsoleta desde PHP 8.2.
     *
     * @param string $texto Texto en UTF-8.
     * @return string Texto en Windows-1252.
     */
    public static function t(string $texto): string
    {
        $r = @mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
        return is_string($r) ? $r : $texto;
    }

    /**
     * @brief Celda con texto UTF-8 (envoltorio de Cell()).
     * @param float  $w       Ancho (0 = hasta el margen derecho).
     * @param float  $h       Alto.
     * @param string $txt     Texto UTF-8.
     * @param mixed  $borde   0, 1 o combinación de L, T, R, B.
     * @param int    $ln      Posición después: 0 derecha, 1 línea siguiente, 2 debajo.
     * @param string $alin    L, C o R.
     * @param bool   $relleno Rellenar con el color de relleno.
     */
    public function celda(float $w, float $h = 0, string $txt = '', mixed $borde = 0, int $ln = 0, string $alin = '', bool $relleno = false): void
    {
        $this->Cell($w, $h, self::t($txt), $borde, $ln, $alin, $relleno);
    }

    /**
     * @brief Dibuja un círculo.
     * @param float  $x      Centro x (mm).
     * @param float  $y      Centro y (mm).
     * @param float  $r      Radio (mm).
     * @param string $estilo D (contorno), F (relleno) o DF (ambos).
     */
    public function Circle(float $x, float $y, float $r, string $estilo = 'D'): void
    {
        $this->Ellipse($x, $y, $r, $r, $estilo);
    }

    /**
     * @brief Elipse aproximada con cuatro curvas de Bézier.
     * @param float  $x      Centro x (mm).
     * @param float  $y      Centro y (mm).
     * @param float  $rx     Radio horizontal (mm).
     * @param float  $ry     Radio vertical (mm).
     * @param string $estilo D, F o DF.
     */
    public function Ellipse(float $x, float $y, float $rx, float $ry, string $estilo = 'D'): void
    {
        $op = match (strtoupper($estilo)) {
            'F' => 'f',
            'FD', 'DF' => 'B',
            default => 'S',
        };
        $k = $this->k;
        $hp = $this->h;
        $lx = 4 / 3 * (M_SQRT2 - 1) * $rx;
        $ly = 4 / 3 * (M_SQRT2 - 1) * $ry;
        $f = fn (float $v): string => sprintf('%.2F', $v);
        $p = fn (float $px, float $py): string => $f($px * $k) . ' ' . $f(($hp - $py) * $k);
        $this->_out($p($x + $rx, $y) . ' m');
        $this->_out($p($x + $rx, $y - $ly) . ' ' . $p($x + $lx, $y - $ry) . ' ' . $p($x, $y - $ry) . ' c');
        $this->_out($p($x - $lx, $y - $ry) . ' ' . $p($x - $rx, $y - $ly) . ' ' . $p($x - $rx, $y) . ' c');
        $this->_out($p($x - $rx, $y + $ly) . ' ' . $p($x - $lx, $y + $ry) . ' ' . $p($x, $y + $ry) . ' c');
        $this->_out($p($x + $lx, $y + $ry) . ' ' . $p($x + $rx, $y + $ly) . ' ' . $p($x + $rx, $y) . ' c');
        $this->_out($op);
    }

    /**
     * @brief Sector circular entre dos ángulos (grados, sentido horario desde las 12).
     * @param float  $xc     Centro x (mm).
     * @param float  $yc     Centro y (mm).
     * @param float  $r      Radio (mm).
     * @param float  $desde  Ángulo inicial.
     * @param float  $hasta  Ángulo final.
     * @param string $estilo D, F o FD.
     */
    public function Sector(float $xc, float $yc, float $r, float $desde, float $hasta, string $estilo = 'FD'): void
    {
        if ($hasta - $desde >= 360) {
            $this->Circle($xc, $yc, $r, $estilo);
            return;
        }
        $op = match (strtoupper($estilo)) {
            'F' => 'f',
            'D' => 's',
            default => 'b',
        };
        $k = $this->k;
        $hp = $this->h;
        $f = fn (float $v): string => sprintf('%.2F', $v);
        $p = fn (float $px, float $py): string => $f($px * $k) . ' ' . $f(($hp - $py) * $k);
        // Convertimos a ángulos matemáticos (antihorario desde las 3) en radianes.
        $a = deg2rad(90 - $hasta);
        $b = deg2rad(90 - $desde);
        $this->_out($p($xc, $yc) . ' m');
        $this->_out($p($xc + $r * cos($a), $yc - $r * sin($a)) . ' l');
        // Arcos de como máximo 90 grados con Bézier.
        $segmentos = max(1, (int) ceil(($b - $a) / (M_PI / 2)));
        $paso = ($b - $a) / $segmentos;
        for ($i = 0; $i < $segmentos; $i++) {
            $t1 = $a + $i * $paso;
            $t2 = $t1 + $paso;
            $alfa = 4 / 3 * tan(($t2 - $t1) / 4);
            $x1 = $xc + $r * (cos($t1) - $alfa * sin($t1));
            $y1 = $yc - $r * (sin($t1) + $alfa * cos($t1));
            $x2 = $xc + $r * (cos($t2) + $alfa * sin($t2));
            $y2 = $yc - $r * (sin($t2) - $alfa * cos($t2));
            $this->_out($p($x1, $y1) . ' ' . $p($x2, $y2) . ' ' . $p($xc + $r * cos($t2), $yc - $r * sin($t2)) . ' c');
        }
        $this->_out($op);
    }

    /**
     * @brief Activa una línea discontinua.
     * @param float $trazo Longitud del trazo (mm); 0 = línea continua.
     * @param float $hueco Longitud del hueco (mm).
     */
    public function SetDash(float $trazo = 0, float $hueco = 0): void
    {
        if ($trazo > 0) {
            $this->_out(sprintf('[%.3F %.3F] 0 d', $trazo * $this->k, $hueco * $this->k));
        } else {
            $this->_out('[] 0 d');
        }
    }

    /**
     * @brief Dibuja un polígono cerrado.
     * @param array<int, array{0: float, 1: float}> $puntos Vértices (mm).
     * @param string                                $estilo D (contorno), F (relleno) o DF.
     */
    public function Polygon(array $puntos, string $estilo = 'D'): void
    {
        if (count($puntos) < 2) {
            return;
        }
        $op = match (strtoupper($estilo)) {
            'F' => 'f',
            'FD', 'DF' => 'b',
            default => 's',
        };
        $k = $this->k;
        $hp = $this->h;
        $s = '';
        foreach ($puntos as $i => [$x, $y]) {
            $s .= sprintf('%.2F %.2F %s ', $x * $k, ($hp - $y) * $k, $i === 0 ? 'm' : 'l');
        }
        $this->_out($s . $op);
    }

    /**
     * @brief Escribe un texto girado (en grados, sentido antihorario) en una posición.
     * @param float  $x      Punto x de la línea base (mm).
     * @param float  $y      Punto y de la línea base (mm).
     * @param string $texto  Texto UTF-8.
     * @param float  $angulo Ángulo de giro.
     */
    public function TextoGirado(float $x, float $y, string $texto, float $angulo): void
    {
        $a = deg2rad($angulo);
        $c = cos($a);
        $s = sin($a);
        $k = $this->k;
        $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm', $c, $s, -$s, $c, $x * $k, ($this->h - $y) * $k));
        $color = $this->ColorFlag ? $this->TextColor . ' ' : '';
        $this->_out($color . sprintf('BT %.2F %.2F Td (%s) Tj ET Q', 0, 0, $this->_escape(self::t($texto))));
    }

    /**
     * @brief Escribe texto UTF-8 en varias líneas (envoltorio de MultiCell()).
     * @param float  $w    Ancho de la columna (mm).
     * @param float  $h    Alto de cada línea (mm).
     * @param string $txt  Texto UTF-8.
     * @param mixed  $borde Borde.
     * @param string $alin L, C, R o J.
     * @param bool   $relleno Rellenar.
     */
    public function multicelda(float $w, float $h, string $txt, mixed $borde = 0, string $alin = 'L', bool $relleno = false): void
    {
        $this->MultiCell($w, $h, self::t($txt), $borde, $alin, $relleno);
    }

    /**
     * @brief Recorta un texto para que quepa en un ancho, añadiendo puntos suspensivos.
     * @param string $texto Texto UTF-8.
     * @param float  $ancho Ancho disponible (mm) con la fuente actual.
     * @return string Texto (UTF-8) que cabe.
     */
    public function ajustar(string $texto, float $ancho): string
    {
        if ($this->GetStringWidth(self::t($texto)) <= $ancho) {
            return $texto;
        }
        while ($texto !== '' && $this->GetStringWidth(self::t($texto . '…')) > $ancho) {
            $texto = mb_substr($texto, 0, -1);
        }
        return rtrim($texto) . '…';
    }

    /**
     * @brief Número de líneas que ocupará un texto en MultiCell().
     * @param float  $w   Ancho de la columna (mm).
     * @param string $txt Texto UTF-8.
     * @return int Número de líneas.
     */
    public function numLineas(float $w, string $txt): int
    {
        $txt = self::t($txt);
        $cw = $this->CurrentFont['cw'];
        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", '', $txt);
        $nb = strlen($s);
        if ($nb > 0 && $s[$nb - 1] === "\n") {
            $nb--;
        }
        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $nl = 1;
        while ($i < $nb) {
            $c = $s[$i];
            if ($c === "\n") {
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
                continue;
            }
            if ($c === ' ') {
                $sep = $i;
            }
            $l += $cw[$c] ?? 500;
            if ($l > $wmax) {
                if ($sep === -1) {
                    if ($i === $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
            } else {
                $i++;
            }
        }
        return $nl;
    }
}
