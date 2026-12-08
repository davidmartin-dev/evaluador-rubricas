<?php
declare(strict_types=1);

/**
 * @file GeneradorInforme.php
 * @brief Informe final en PDF de un trabajo de evaluación por rúbricas.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Pdf;

use EvaluadorRubricas\Evaluacion\Calculadora;
use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Omr\DisenoHoja;

/**
 * @brief Genera el informe a partir de los resultados de Calculadora.
 *
 * Contenido:
 *  1. Portada: datos del trabajo, configuración, resumen, fórmula y avisos.
 *  2. La rúbrica completa (A4 apaisado).
 *  3. Resumen de grupos (tabla y gráfica de barras).
 *  4. Una página por grupo: nota final explicada, gráfica de diana (radar)
 *     con los aspectos, tabla de puntuaciones por criterio, estadísticas,
 *     calibración entre docente, autoevaluación y coevaluación y comparación
 *     entre docentes.
 *  5. Tabla de resultados globales de todo el alumnado.
 *  6. Una página por alumno: identificación, notas, comparaciones, ficha por
 *     criterio y la rúbrica con marcas de color (profesorado, alumno, grupo y
 *     compañeros de otros grupos).
 */
final class GeneradorInforme
{
    /** @brief Documento en construcción. */
    private DocumentoInforme $pdf;
    /** @brief Rúbrica del trabajo. */
    private array $rubrica;
    /** @brief Configuración normalizada del informe. */
    private array $config;

    /** @brief Margen lateral (mm). */
    private const M = 12.0;

    /**
     * @brief Constructor.
     * @param array<string, mixed> $trabajo    Trabajo con su rúbrica.
     * @param array<string, mixed> $resultados Resultado de Calculadora::calcular().
     * @param string               $centro     Nombre del centro (opcional).
     * @param string               $autor      Nombre del profesor que genera el informe.
     */
    public function __construct(
        private readonly array $trabajo,
        private readonly array $resultados,
        private readonly string $centro = '',
        private readonly string $autor = '',
    ) {
        $this->rubrica = $trabajo['rubrica'];
        $this->config = $resultados['config'];
    }

    /**
     * @brief Genera el PDF completo.
     * @return string Contenido binario del PDF.
     */
    public function generar(): string
    {
        $this->pdf = new DocumentoInforme('P');
        $this->pdf->AliasNbPages();
        $this->pdf->SetMargins(self::M, 12, self::M);
        $this->pdf->SetTitle(PdfBase::t('Informe · ' . $this->trabajo['titulo']));
        $this->pdf->SetAuthor(PdfBase::t($this->autor));
        $this->pdf->textoPie = $this->trabajo['titulo'] . ' · Informe generado el ' . date('d/m/Y H:i')
            . ($this->centro !== '' ? ' · ' . $this->centro : '');

        $this->portada();
        $this->paginaRubrica();
        $this->resumenGrupos();
        foreach ($this->resultados['grupos'] as $g) {
            $this->paginaGrupo($g);
        }
        $this->tablaGlobal();
        foreach ($this->resultados['alumnos'] as $a) {
            $this->paginaAlumno($a);
        }
        return $this->pdf->Output('S');
    }

    // =========================================================================== utilidades

    /**
     * @brief Formatea una nota con los decimales configurados.
     * @param float|null $v Nota.
     * @return string Nota o «—» si no hay datos.
     */
    private function n(?float $v): string
    {
        return $v === null ? '—' : number_format($v, $this->config['decimales'], ',', '.');
    }

    /**
     * @brief Formatea una diferencia con signo.
     * @param float|null $v Diferencia.
     * @return string Por ejemplo «+1,25».
     */
    private function dif(?float $v): string
    {
        if ($v === null) {
            return '—';
        }
        return ($v > 0 ? '+' : '') . number_format($v, $this->config['decimales'], ',', '.');
    }

    /**
     * @brief Describe la media de un criterio: valor medio y nivel más cercano.
     * @param array{media: float, indice: float, n: int}|null $c Criterio.
     * @return string Por ejemplo «2,7 (C)».
     */
    private function criterio(?array $c): string
    {
        if ($c === null) {
            return '—';
        }
        $letra = DisenoHoja::LETRAS[(int) round($c['indice'])] ?? '?';
        return number_format($c['media'], 1, ',', '') . " ($letra)";
    }

    /**
     * @brief Escribe un título de sección.
     * @param string $texto Título.
     * @param float  $y     Posición vertical.
     * @return float y siguiente.
     */
    private function titulo(string $texto, float $y): float
    {
        $p = $this->pdf;
        $p->SetFont('Helvetica', 'B', 11);
        $p->SetTextColor(46, 125, 91);
        $p->SetXY(self::M, $y);
        $p->celda(0, 6, $texto, 0, 1);
        $p->SetDrawColor(46, 125, 91);
        $p->SetLineWidth(0.4);
        $p->Line(self::M, $y + 6.3, $p->GetPageWidth() - self::M, $y + 6.3);
        $p->SetTextColor(0, 0, 0);
        return $y + 8.5;
    }

    /**
     * @brief Dibuja una tabla sencilla con cabecera.
     * @param float                         $y       Posición vertical.
     * @param array<int, array{0: string, 1: float, 2?: string}> $columnas Título, ancho y alineación.
     * @param array<int, array<int, string>> $filas  Celdas de texto.
     * @param float                         $alto    Alto de fila.
     * @param array<int, bool>              $resaltar Índices de filas resaltadas en rojo.
     * @return float y siguiente.
     */
    private function tabla(float $y, array $columnas, array $filas, float $alto = 5.2, array $resaltar = []): float
    {
        $p = $this->pdf;
        $p->SetLineWidth(0.15);
        $p->SetDrawColor(190, 190, 190);
        $p->SetFillColor(232, 242, 236);
        $p->SetFont('Helvetica', 'B', 7.5);
        $p->SetXY(self::M, $y);
        foreach ($columnas as $c) {
            $p->celda($c[1], $alto + 0.6, $c[0], 1, 0, 'C', true);
        }
        $y += $alto + 0.6;
        $p->SetFont('Helvetica', '', 7.5);
        foreach ($filas as $i => $f) {
            $p->SetXY(self::M, $y);
            if (!empty($resaltar[$i])) {
                $p->SetFillColor(253, 232, 231);
            } else {
                $p->SetFillColor($i % 2 ? 255 : 248, $i % 2 ? 255 : 249, $i % 2 ? 255 : 250);
            }
            foreach ($columnas as $k => $c) {
                $p->celda($c[1], $alto, $p->ajustar((string) ($f[$k] ?? ''), $c[1] - 1.5), 1, 0, $c[2] ?? 'C', true);
            }
            $y += $alto;
        }
        return $y + 2;
    }

    /**
     * @brief Caja con una nota destacada.
     * @param float  $x      Esquina x.
     * @param float  $y      Esquina y.
     * @param float  $w      Ancho.
     * @param string $titulo Rótulo superior.
     * @param string $valor  Nota.
     * @param int[]  $color  Color RGB del rótulo.
     * @param string $nota   Texto pequeño inferior.
     */
    private function caja(float $x, float $y, float $w, string $titulo, string $valor, array $color, string $nota = ''): void
    {
        $p = $this->pdf;
        $p->SetDrawColor(...$color);
        $p->SetLineWidth(0.4);
        $p->Rect($x, $y, $w, 19);
        $p->SetFillColor(...$color);
        $p->Rect($x, $y, $w, 5, 'F');
        $p->SetTextColor(255, 255, 255);
        $p->SetFont('Helvetica', 'B', 7);
        $p->SetXY($x, $y);
        $p->celda($w, 5, $p->ajustar($titulo, $w - 2), 0, 0, 'C');
        $p->SetTextColor(0, 0, 0);
        $p->SetFont('Helvetica', 'B', 15);
        $p->SetXY($x, $y + 5.6);
        $p->celda($w, 8, $valor, 0, 0, 'C');
        if ($nota !== '') {
            $p->SetFont('Helvetica', '', 6.3);
            $p->SetTextColor(100, 100, 100);
            $p->SetXY($x, $y + 13.6);
            $p->celda($w, 4, $p->ajustar($nota, $w - 2), 0, 0, 'C');
            $p->SetTextColor(0, 0, 0);
        }
    }

    /**
     * @brief Gráfica de diana (radar) con un eje por aspecto.
     * @param float                                  $cx     Centro x.
     * @param float                                  $cy     Centro y.
     * @param float                                  $r      Radio.
     * @param array<string, array<int, float|null>>  $series Serie => [aspecto => fracción 0..1].
     */
    private function radar(float $cx, float $cy, float $r, array $series): void
    {
        $p = $this->pdf;
        $k = count($this->rubrica['aspectos']);
        $ang = fn (int $i): float => -M_PI / 2 + 2 * M_PI * $i / $k;
        // Anillos al 25, 50, 75 y 100 %.
        $p->SetLineWidth(0.15);
        foreach ([0.25, 0.5, 0.75, 1.0] as $f) {
            $p->SetDrawColor($f === 1.0 ? 150 : 210, $f === 1.0 ? 150 : 210, $f === 1.0 ? 150 : 210);
            $pts = [];
            for ($i = 0; $i < $k; $i++) {
                $pts[] = [$cx + $r * $f * cos($ang($i)), $cy + $r * $f * sin($ang($i))];
            }
            $p->Polygon($pts, 'D');
        }
        $p->SetFont('Helvetica', '', 5.5);
        $p->SetTextColor(150, 150, 150);
        foreach ([0.5, 1.0] as $f) {
            $p->Text($cx + 0.8, $cy - $r * $f + 2.2, ((int) ($f * 100)) . '%');
        }
        // Ejes y rótulos.
        $p->SetFont('Helvetica', 'B', 7);
        for ($i = 0; $i < $k; $i++) {
            $p->SetDrawColor(210, 210, 210);
            $x = $cx + $r * cos($ang($i));
            $y = $cy + $r * sin($ang($i));
            $p->Line($cx, $cy, $x, $y);
            $p->SetTextColor(60, 60, 60);
            $t = (string) ($i + 1);
            $lx = $cx + ($r + 3.5) * cos($ang($i)) - $p->GetStringWidth($t) / 2;
            $ly = $cy + ($r + 3.5) * sin($ang($i)) + 1.2;
            $p->Text($lx, $ly, $t);
        }
        $p->SetTextColor(0, 0, 0);
        // Series.
        foreach ($series as $nombre => $valores) {
            [$cr, $cg, $cb] = DibujoRubrica::SERIES[$nombre]['color'];
            $pts = [];
            $completos = true;
            for ($i = 0; $i < $k; $i++) {
                $v = $valores[$i + 1] ?? null;
                if ($v === null) {
                    $completos = false;
                    $v = 0.0;
                }
                $pts[] = [$cx + $r * $v * cos($ang($i)), $cy + $r * $v * sin($ang($i))];
            }
            $p->SetDrawColor($cr, $cg, $cb);
            $p->SetLineWidth(0.6);
            if (!$completos) {
                $p->SetDash(1.2, 0.8);
            }
            $p->Polygon($pts, 'D');
            $p->SetDash();
            foreach ($pts as $i => [$x, $y]) {
                if (($valores[$i + 1] ?? null) !== null) {
                    DibujoRubrica::simbolo($p, $nombre, $x, $y, 0.9);
                }
            }
        }
        $p->SetLineWidth(0.2);
    }

    /**
     * @brief Fracción (0..1) de la media de cada criterio de una parte.
     * @param array<int, array{media: float}> $criterios Criterios.
     * @return array<int, float> Aspecto => fracción.
     */
    private function fracciones(array $criterios): array
    {
        $vmax = max(0.000001, max(array_map(fn ($n) => (float) $n['valor'], $this->rubrica['niveles'])));
        return array_map(fn ($c) => $c['media'] / $vmax, $criterios);
    }

    // =========================================================================== secciones

    /**
     * @brief Portada con datos, configuración, resumen, fórmula y avisos.
     */
    private function portada(): void
    {
        $p = $this->pdf;
        $g = $this->resultados['global'];
        $c = $this->config;
        $p->AddPage('P');
        $p->SetFillColor(46, 125, 91);
        $p->Rect(0, 0, $p->GetPageWidth(), 34, 'F');
        $p->SetTextColor(255, 255, 255);
        $p->SetFont('Helvetica', '', 10);
        $p->SetXY(self::M, 8);
        $p->celda(0, 5, 'Informe de evaluación por rúbricas' . ($this->centro !== '' ? ' · ' . $this->centro : ''), 0, 1);
        $p->SetFont('Helvetica', 'B', 17);
        $p->SetX(self::M);
        $p->celda(0, 10, $p->ajustar($this->trabajo['titulo'], 185), 0, 1);
        $p->SetFont('Helvetica', '', 9);
        $p->SetX(self::M);
        $p->celda(0, 5, 'Generado el ' . date('d/m/Y \a \l\a\s H:i') . ($this->autor !== '' ? ' por ' . $this->autor : ''), 0, 1);
        $p->SetTextColor(0, 0, 0);

        $y = 40;
        if (trim((string) ($this->trabajo['descripcion'] ?? '')) !== '') {
            $p->SetFont('Helvetica', '', 9);
            $p->SetXY(self::M, $y);
            $p->multicelda(186, 4.4, DibujoRubrica::recortar($p, (string) ($this->trabajo['descripcion'] ?? ''), 186, 6));
            $y = $p->GetY() + 3;
        }

        $y = $this->titulo('Datos del trabajo', $y);
        $filas = [
            ['Rúbrica', $this->rubrica['titulo'] . ' (' . $this->rubrica['nivel_educativo'] . ')'],
            ['Tamaño de la rúbrica', count($this->rubrica['aspectos']) . ' aspectos × ' . count($this->rubrica['niveles']) . ' niveles'],
            ['Grupos de trabajo', (string) $this->trabajo['grupos']],
            ['Alumnado', $g['alumnos'] . ' (' . $g['con_hoja'] . ' con hoja' . ($g['alumnos'] - $g['con_hoja'] ? ', ' . ($g['alumnos'] - $g['con_hoja']) . ' sin hoja' : '') . ')'],
            ['Hojas de profesorado', (string) $g['docentes']],
        ];
        $y = $this->tabla($y, [['Dato', 50, 'L'], ['Valor', 136, 'L']], $filas);

        $y = $this->titulo('¿Quién evalúa y cuánto pesa cada parte?', $y);
        $filas = [];
        foreach (Calculadora::PARTES as $parte) {
            $activa = in_array($parte, $c['modos'], true);
            $peso = $c['pesos'][$parte];
            $filas[] = [Calculadora::NOMBRES[$parte], $activa ? 'Sí' : 'No', $activa ? (string) $peso : '—',
                !$activa ? 'No seleccionada' : ($peso === 0 ? 'Se muestra, pero no cuenta para la nota' : 'Cuenta para la nota')];
        }
        $y = $this->tabla($y, [['Parte', 62, 'L'], ['Seleccionada', 26], ['Peso', 18], ['Efecto', 80, 'L']], $filas);
        $p->SetFont('Helvetica', '', 8.5);
        $p->SetXY(self::M, $y);
        $p->multicelda(186, 4.2, 'Nota máxima: ' . $c['nota_max'] . ' · Decimales: ' . $c['decimales']
            . ' · Umbral de riesgo: ' . ($c['umbral'] === null ? 'no se usa' : $this->n($c['umbral'])));
        $y = $p->GetY() + 3;

        $y = $this->titulo('Resultados de la clase', $y);
        $filas = [[
            $this->n($g['media']), $this->n($g['desv']), $this->n($g['minimo']), $this->n($g['maximo']),
            $g['aprobados'] . ' de ' . $g['alumnos'], $c['umbral'] === null ? '—' : (string) $g['riesgo'],
        ]];
        $y = $this->tabla($y, [['Media', 31], ['Desviación', 31], ['Mínima', 31], ['Máxima', 31], ['Aprueban', 31], ['En riesgo', 31]], $filas);

        $y = $this->titulo('Cómo se calcula la nota', $y);
        $p->SetFont('Helvetica', '', 8.3);
        $p->SetXY(self::M, $y);
        $p->multicelda(186, 4.1,
            "• Cada marca vale lo que el nivel elegido en la rúbrica (" . implode(', ', array_map(fn ($n, $i) => DisenoHoja::LETRAS[$i] . ' = ' . formato_numero((float) $n['valor']), $this->rubrica['niveles'], array_keys($this->rubrica['niveles']))) . ").\n"
            . "• Nota parcial = suma de (peso del aspecto × valor medio recibido) ÷ suma de (peso × valor máximo) × nota máxima. Los aspectos sin respuesta no cuentan.\n"
            . "• Heteroevaluación: hojas con la casilla Profesor (P); si hay varias, se hace la media de cada valor.\n"
            . "• Autoevaluación: marcas que los miembros de un grupo ponen a su propio grupo (media del grupo). La autoevaluación personal se muestra como comparación.\n"
            . "• Coevaluación: media de todas las hojas del alumnado de otros grupos. Si alguien no evalúa, se usan las que han llegado.\n"
            . "• Nota final = (peso docente × nota docente + peso coevaluación × nota coevaluación + peso autoevaluación × nota autoevaluación) ÷ suma de los pesos de las partes con datos. Todos los miembros de un grupo reciben la misma nota final.");
        $y = $p->GetY() + 3;

        $avisos = $this->resultados['avisos'];
        if ($avisos !== []) {
            if ($y > 250) {
                $p->AddPage('P');
                $y = 14;
            }
            $y = $this->titulo('Avisos', $y);
            $p->SetFont('Helvetica', '', 8);
            $p->SetTextColor(163, 95, 0);
            foreach ($avisos as $i => $a) {
                if ($p->GetY() > 275 || $y > 275) {
                    $p->AddPage('P');
                    $y = 14;
                }
                $p->SetXY(self::M, $y);
                $p->multicelda(186, 3.9, '• ' . $a);
                $y = $p->GetY() + 0.5;
                if ($i >= 40) {
                    $p->SetXY(self::M, $y);
                    $p->multicelda(186, 3.9, '… y ' . (count($avisos) - 41) . ' aviso(s) más.');
                    break;
                }
            }
            $p->SetTextColor(0, 0, 0);
        }
    }

    /**
     * @brief Página apaisada con la rúbrica completa.
     */
    private function paginaRubrica(): void
    {
        $p = $this->pdf;
        $p->AddPage('L');
        $y = $this->titulo('Rúbrica: ' . $this->rubrica['titulo'], 12);
        DibujoRubrica::tabla($p, $this->rubrica, self::M, $y, $p->GetPageWidth() - 2 * self::M, 180 - $y, [], 7.3);
    }

    /**
     * @brief Tabla y gráfica de barras con las notas de todos los grupos.
     */
    private function resumenGrupos(): void
    {
        $p = $this->pdf;
        $p->AddPage('P');
        $y = $this->titulo('Resumen por grupos', 12);
        $filas = [];
        foreach ($this->resultados['grupos'] as $g) {
            $filas[] = [
                'Grupo ' . $g['grupo'], (string) count($g['miembros']),
                $this->n($g['partes']['hetero']['nota']), $this->n($g['partes']['co']['nota']) . ' (' . $g['partes']['co']['n'] . ')',
                $this->n($g['partes']['auto']['nota']) . ' (' . $g['partes']['auto']['n'] . ')', $this->n($g['final']),
            ];
        }
        $y = $this->tabla($y, [['Grupo', 26], ['Miembros', 22], ['Docente', 32], ['Coevaluación (hojas)', 38], ['Autoevaluación (hojas)', 38], ['Nota final', 30]], $filas);

        // Gráfica de barras agrupadas.
        $y += 4;
        $p->SetFont('Helvetica', 'B', 9);
        $p->SetXY(self::M, $y);
        $p->celda(0, 5, 'Notas por grupo y parte', 0, 1);
        $y += 8;
        $alto = 70.0;
        $x0 = self::M + 10;
        $ancho = 176.0;
        $max = (float) $this->config['nota_max'];
        $p->SetLineWidth(0.15);
        $p->SetFont('Helvetica', '', 6.5);
        for ($k = 0; $k <= 4; $k++) {
            $yy = $y + $alto - $alto * $k / 4;
            $p->SetDrawColor(225, 225, 225);
            $p->Line($x0, $yy, $x0 + $ancho, $yy);
            $p->SetTextColor(120, 120, 120);
            $t = formato_numero($max * $k / 4);
            $p->Text($x0 - 1.5 - $p->GetStringWidth($t), $yy + 1, $t);
        }
        $grupos = $this->resultados['grupos'];
        $paso = $ancho / max(1, count($grupos));
        $series = ['hetero', 'co', 'auto'];
        $barra = min(7.0, ($paso - 4) / 4);
        foreach (array_values($grupos) as $i => $g) {
            $xg = $x0 + $i * $paso + ($paso - 4 * $barra) / 2;
            foreach ($series as $s => $parte) {
                $v = $g['partes'][$parte]['nota'];
                if ($v === null) {
                    continue;
                }
                [$cr, $cg, $cb] = DibujoRubrica::SERIES[$parte]['color'];
                $p->SetFillColor($cr, $cg, $cb);
                $h = $alto * $v / $max;
                $p->Rect($xg + $s * $barra, $y + $alto - $h, $barra - 0.6, $h, 'F');
            }
            if ($g['final'] !== null) {
                $p->SetFillColor(40, 40, 40);
                $h = $alto * $g['final'] / $max;
                $p->Rect($xg + 3 * $barra, $y + $alto - $h, $barra - 0.6, $h, 'F');
            }
            $p->SetTextColor(0, 0, 0);
            $p->SetFont('Helvetica', 'B', 7);
            $t = 'G' . $g['grupo'];
            $p->Text($x0 + $i * $paso + $paso / 2 - $p->GetStringWidth($t) / 2, $y + $alto + 4, $t);
            $p->SetFont('Helvetica', '', 6.5);
        }
        // Leyenda.
        $ly = $y + $alto + 10;
        $lx = $x0;
        foreach ([['Docente', DibujoRubrica::SERIES['hetero']['color']], ['Coevaluación', DibujoRubrica::SERIES['co']['color']],
                  ['Autoevaluación', DibujoRubrica::SERIES['auto']['color']], ['Nota final', [40, 40, 40]]] as [$t, $col]) {
            $p->SetFillColor(...$col);
            $p->Rect($lx, $ly - 2, 3, 3, 'F');
            $p->SetTextColor(0, 0, 0);
            $p->SetFont('Helvetica', '', 7.5);
            $p->Text($lx + 4, $ly + 0.6, PdfBase::t($t));
            $lx += 8 + $p->GetStringWidth(PdfBase::t($t));
        }
    }

    /**
     * @brief Página de un grupo evaluado.
     * @param array<string, mixed> $g Resultados del grupo.
     */
    private function paginaGrupo(array $g): void
    {
        $p = $this->pdf;
        $p->AddPage('P');
        $y = $this->titulo('Grupo ' . $g['grupo'], 12);
        $p->SetFont('Helvetica', '', 8);
        $p->SetXY(self::M, $y - 1);
        $miembros = $g['miembros'] ? implode(', ', array_map([Escaneos::class, 'nombreAlumno'], $g['miembros'])) : 'sin alumnado identificado';
        $p->multicelda(186, 4, 'Miembros (' . count($g['miembros']) . '): ' . $miembros);
        $y = $p->GetY() + 2;

        // Nota final y su explicación.
        $this->caja(self::M, $y, 40, 'NOTA FINAL DEL GRUPO', $this->n($g['final']), [40, 40, 40], 'sobre ' . $this->config['nota_max']);
        $p->SetXY(self::M, $y + 22);
        $p->SetFont('Helvetica', 'B', 8);
        $p->celda(80, 4.5, 'Detalle del cálculo', 0, 1);
        $num = [];
        $den = [];
        $yy = $y + 27;
        foreach (['hetero', 'co', 'auto'] as $parte) {
            $d = $g['detalle'][$parte];
            $p->SetXY(self::M, $yy);
            [$cr, $cg, $cb] = DibujoRubrica::SERIES[$parte]['color'];
            $p->SetTextColor($cr, $cg, $cb);
            $p->SetFont('Helvetica', 'B', 7.8);
            $p->celda(38, 4.2, Calculadora::NOMBRES[$parte], 0, 0, 'L');
            $p->SetTextColor(0, 0, 0);
            $p->SetFont('Helvetica', '', 7.8);
            $estado = !$d['activa'] ? 'no seleccionada' : ($d['nota'] === null ? 'sin datos' : ($d['peso'] === 0 ? 'peso 0: no cuenta' : 'peso ' . $d['peso']));
            $p->celda(50, 4.2, $this->n($d['nota']) . '  (' . $estado . ')', 0, 0, 'L');
            if ($d['cuenta']) {
                $num[] = $d['peso'] . ' × ' . $this->n($d['nota']);
                $den[] = (string) $d['peso'];
            }
            $yy += 4.4;
        }
        $p->SetXY(self::M, $yy + 0.5);
        $p->SetFont('Helvetica', 'I', 7.5);
        $p->multicelda(92, 3.8, $num ? '(' . implode(' + ', $num) . ') ÷ ' . array_sum(array_map('intval', $den)) . ' = ' . $this->n($g['final'])
            : 'No hay datos suficientes para calcular la nota.');

        // Radar.
        $series = [];
        foreach (['hetero', 'auto', 'co'] as $parte) {
            if ($g['partes'][$parte]['criterios'] !== []) {
                $series[$parte] = $this->fracciones($g['partes'][$parte]['criterios']);
            }
        }
        $this->radar(150, $y + 31, 29, $series);
        DibujoRubrica::leyenda($p, 104, $y + 67, array_keys($series) ?: ['hetero']);
        $y += 72;

        // Puntuaciones por criterio.
        $y = $this->titulo('Puntuaciones por criterio (valor medio y nivel más cercano)', $y);
        $filas = [];
        foreach ($this->rubrica['aspectos'] as $i => $a) {
            $k = $i + 1;
            $h = $g['partes']['hetero']['criterios'][$k] ?? null;
            $au = $g['partes']['auto']['criterios'][$k] ?? null;
            $co = $g['partes']['co']['criterios'][$k] ?? null;
            $filas[] = [
                $k . '. ' . $a['titulo'], (string) $a['peso'], $this->criterio($h),
                $this->criterio($au) . ($au ? ' n=' . $au['n'] : ''), $this->criterio($co) . ($co ? ' n=' . $co['n'] : ''),
                $co ? number_format($co['desv'], 2, ',', '') : '—',
                $this->porcentaje($g['calibracion']['auto_hetero']['criterios'][$k] ?? null),
                $this->porcentaje($g['calibracion']['co_hetero']['criterios'][$k] ?? null),
            ];
        }
        $y = $this->tabla($y, [['Aspecto', 52, 'L'], ['Peso', 11], ['Docente', 20], ['Autoev.', 25], ['Coev.', 25], ['Desv. coev.', 17], ['Auto - doc.', 18], ['Coev. - doc.', 18]], $filas);

        // Estadísticas.
        $y = $this->titulo('Estadísticas de las evaluaciones recibidas', $y);
        $filas = [];
        foreach (['hetero', 'co', 'auto'] as $parte) {
            $s = $g['partes'][$parte];
            $filas[] = [Calculadora::NOMBRES[$parte], (string) $s['n'], $this->n($s['nota']), $this->n($s['desv']), $this->n($s['minimo']), $this->n($s['maximo'])];
        }
        $y = $this->tabla($y, [['Parte', 62, 'L'], ['Hojas', 20], ['Nota (media)', 26], ['Desviación', 26], ['Mínima', 26], ['Máxima', 26]], $filas);

        // Calibración.
        $y = $this->titulo('Calibración entre docente, autoevaluación y coevaluación', $y);
        $p->SetFont('Helvetica', '', 8.2);
        $p->SetXY(self::M, $y);
        $p->multicelda(186, 4.1, implode("\n", $this->frasesCalibracion($g)));
        $y = $p->GetY() + 2;

        if (count($g['docentes']) > 1) {
            $y = $this->titulo('Comparación entre docentes', $y);
            $filas = [];
            foreach ($g['docentes'] as $k => $nota) {
                $filas[] = ['Docente ' . $k . ' (' . ($this->resultados['docentes'][$k - 1]['archivo'] ?? '') . ')', $this->n($nota)];
            }
            $notas = array_values(array_filter($g['docentes'], fn ($v) => $v !== null));
            $filas[] = ['Diferencia máxima entre docentes', $notas ? $this->n(max($notas) - min($notas)) : '—'];
            $this->tabla($y, [['Docente', 140, 'L'], ['Nota', 46]], $filas);
        }
    }

    /**
     * @brief Diferencia por criterio en porcentaje del valor máximo.
     * @param float|null $v Diferencia (%).
     * @return string Por ejemplo «+12 %».
     */
    private function porcentaje(?float $v): string
    {
        return $v === null ? '—' : (($v > 0 ? '+' : '') . number_format($v, 0, ',', '') . ' %');
    }

    /**
     * @brief Frases que interpretan la calibración de un grupo.
     * @param array<string, mixed> $g Resultados del grupo.
     * @return string[] Frases.
     */
    private function frasesCalibracion(array $g): array
    {
        $umbral = $this->config['nota_max'] * 0.05;
        $f = [];
        $texto = function (?float $d, string $quien, string $respecto) use ($umbral): string {
            if ($d === null) {
                return "• No hay datos suficientes para comparar $quien con $respecto.";
            }
            if (abs($d) <= $umbral) {
                return "• $quien coincide con $respecto (diferencia " . $this->dif($d) . ').';
            }
            return "• $quien está " . $this->n(abs($d)) . ' puntos ' . ($d > 0 ? 'por encima' : 'por debajo') . " de $respecto.";
        };
        $f[] = $texto($g['calibracion']['auto_hetero']['diferencia'], 'La autoevaluación del grupo', 'la valoración docente');
        $f[] = $texto($g['calibracion']['co_hetero']['diferencia'], 'La coevaluación', 'la valoración docente');
        $f[] = $texto($g['calibracion']['auto_co']['diferencia'], 'La autoevaluación del grupo', 'la coevaluación');
        $desv = $g['partes']['co']['desv'];
        if ($desv !== null && $g['partes']['co']['n'] > 1) {
            $rel = $desv / $this->config['nota_max'];
            $f[] = '• Acuerdo entre compañeros: ' . ($rel < 0.08 ? 'alto' : ($rel < 0.15 ? 'medio' : 'bajo'))
                . ' (desviación de ' . $this->n($desv) . ' entre ' . $g['partes']['co']['n'] . ' hojas).';
        }
        // Criterios con mayor discrepancia docente/coevaluación.
        $crit = array_filter($g['calibracion']['co_hetero']['criterios'], fn ($v) => $v !== null && abs($v) >= 25);
        foreach ($crit as $k => $v) {
            $f[] = '• Aspecto «' . $this->rubrica['aspectos'][$k - 1]['titulo'] . '»: la coevaluación difiere ' . $this->porcentaje($v) . ' respecto al docente.';
        }
        return $f;
    }

    /**
     * @brief Tabla con los resultados de todo el alumnado (varias páginas si hace falta).
     */
    private function tablaGlobal(): void
    {
        $p = $this->pdf;
        $alumnos = array_values($this->resultados['alumnos']);
        $porPagina = 44;
        $columnas = [['Alumno', 30, 'L'], ['Grupo', 14], ['Docente', 22], ['Coevaluación', 24], ['Autoev. grupo', 24],
                     ['Autoev. personal', 26], ['Nota final', 22], ['Observaciones', 24, 'L']];
        $paginas = max(1, (int) ceil(count($alumnos) / $porPagina));
        for ($pg = 0; $pg < $paginas; $pg++) {
            $p->AddPage('P');
            $y = $this->titulo('Resultados globales del alumnado' . ($paginas > 1 ? ' (' . ($pg + 1) . '/' . $paginas . ')' : ''), 12);
            $filas = [];
            $resaltar = [];
            foreach (array_slice($alumnos, $pg * $porPagina, $porPagina) as $i => $a) {
                $g = $this->resultados['grupos'][$a['grupo']] ?? null;
                $obs = [];
                if ($a['riesgo']) {
                    $obs[] = 'EN RIESGO';
                    $resaltar[$i] = true;
                }
                if ($a['sin_hoja']) {
                    $obs[] = 'sin hoja';
                }
                $filas[] = [
                    Escaneos::nombreAlumno($a['clave']), (string) $a['grupo'],
                    $this->n($g['partes']['hetero']['nota'] ?? null), $this->n($g['partes']['co']['nota'] ?? null),
                    $this->n($g['partes']['auto']['nota'] ?? null), $this->n($a['personal']['nota']),
                    $this->n($a['final']), implode(', ', $obs),
                ];
            }
            $this->tabla($y, $columnas, $filas, 5.2, $resaltar);
        }
    }

    /**
     * @brief Página individual de un alumno.
     * @param array<string, mixed> $a Resultados del alumno.
     */
    private function paginaAlumno(array $a): void
    {
        $p = $this->pdf;
        $g = $this->resultados['grupos'][$a['grupo']];
        $p->AddPage('P');
        // Cabecera.
        $p->SetFillColor(46, 125, 91);
        $p->Rect(self::M, 10, 186, 16, 'F');
        $p->SetTextColor(255, 255, 255);
        $p->SetFont('Helvetica', 'B', 14);
        $p->SetXY(self::M + 3, 11.5);
        $p->celda(120, 7, 'Alumno ' . Escaneos::nombreAlumno($a['clave']), 0, 0, 'L');
        $p->SetFont('Helvetica', '', 8.5);
        $p->SetXY(self::M + 3, 18.5);
        $p->celda(150, 5, 'Curso ' . $a['curso'] . 'º · Línea ' . $a['linea'] . ' · Nº de lista ' . $a['lista'] . ' · Grupo de trabajo ' . $a['grupo']
            . ($a['sin_hoja'] ? ' · No entregó hoja' : ''), 0, 0, 'L');
        if ($a['riesgo']) {
            $p->SetFillColor(179, 38, 30);
            $p->Rect(self::M + 150, 13, 33, 10, 'F');
            $p->SetFont('Helvetica', 'B', 9);
            $p->SetXY(self::M + 150, 13);
            $p->celda(33, 10, 'EN RIESGO', 0, 0, 'C');
        }
        $p->SetTextColor(0, 0, 0);

        // Notas.
        $y = 30;
        $w = 35.6;
        $esp = 2.0;
        $pc = $this->config['pesos'];
        $peso = fn (string $parte): string => !in_array($parte, $this->config['modos'], true) ? 'no seleccionada'
            : ($pc[$parte] === 0 ? 'peso 0 (no cuenta)' : 'peso ' . $pc[$parte]);
        $this->caja(self::M, $y, $w, 'NOTA FINAL', $this->n($a['final']), [40, 40, 40], 'sobre ' . $this->config['nota_max']);
        $this->caja(self::M + ($w + $esp), $y, $w, 'DOCENTE', $this->n($g['partes']['hetero']['nota']), DibujoRubrica::SERIES['hetero']['color'], $peso('hetero'));
        $this->caja(self::M + 2 * ($w + $esp), $y, $w, 'COEVALUACIÓN', $this->n($g['partes']['co']['nota']), DibujoRubrica::SERIES['co']['color'], $peso('co') . ' · ' . $g['partes']['co']['n'] . ' hojas');
        $this->caja(self::M + 3 * ($w + $esp), $y, $w, 'AUTOEV. DEL GRUPO', $this->n($g['partes']['auto']['nota']), DibujoRubrica::SERIES['auto']['color'], $peso('auto'));
        $this->caja(self::M + 4 * ($w + $esp), $y, $w, 'AUTOEV. PERSONAL', $this->n($a['personal']['nota']), DibujoRubrica::SERIES['personal']['color'], 'solo comparación');
        $y += 22;

        // Comparaciones.
        $frases = [];
        $h = $g['partes']['hetero']['nota'];
        $pers = $a['personal']['nota'];
        if ($pers !== null && $h !== null) {
            $d = $pers - $h;
            $frases[] = abs($d) <= $this->config['nota_max'] * 0.05
                ? 'Tu autoevaluación personal coincide con la valoración docente (' . $this->dif($d) . ').'
                : 'Tu autoevaluación personal está ' . $this->n(abs($d)) . ' puntos ' . ($d > 0 ? 'por encima' : 'por debajo') . ' de la valoración docente.';
        }
        if ($pers !== null && $g['partes']['auto']['nota'] !== null) {
            $frases[] = 'Respecto a la media de tu grupo (' . $this->n($g['partes']['auto']['nota']) . '), tu autoevaluación difiere ' . $this->dif($pers - $g['partes']['auto']['nota']) . '.';
        }
        if (count($g['docentes']) > 1) {
            $frases[] = 'Comparación entre docentes: ' . implode(' · ', array_map(fn ($k, $v) => "docente $k: " . $this->n($v), array_keys($g['docentes']), $g['docentes'])) . '.';
        }
        if (!$a['sin_hoja']) {
            $frases[] = 'Has evaluado a ' . $a['evaluados'] . ' de ' . ($this->trabajo['grupos'] - 1) . ' grupos compañeros.';
        }
        if ($frases) {
            $p->SetFont('Helvetica', '', 8);
            $p->SetXY(self::M, $y);
            $p->multicelda(186, 3.9, implode(' ', $frases));
            $y = $p->GetY() + 2;
        }

        // Ficha por criterio.
        $y = $this->titulo('Ficha por criterio', $y);
        $filas = [];
        foreach ($this->rubrica['aspectos'] as $i => $asp) {
            $k = $i + 1;
            $filas[] = [
                $k . '. ' . $asp['titulo'], (string) $asp['peso'],
                $this->criterio($g['partes']['hetero']['criterios'][$k] ?? null),
                $this->criterio($a['personal']['criterios'][$k] ?? null),
                $this->criterio($g['partes']['auto']['criterios'][$k] ?? null),
                $this->criterio($g['partes']['co']['criterios'][$k] ?? null),
            ];
        }
        $y = $this->tabla($y, [['Aspecto', 70, 'L'], ['Peso', 12], ['Docentes', 26], ['Tú', 26], ['Tu grupo', 26], ['Otros grupos', 26]], $filas, 4.8);

        // Rúbrica con marcas.
        $marcas = [
            'hetero'   => array_map(fn ($c) => $c['indice'], $g['partes']['hetero']['criterios']),
            'personal' => array_map(fn ($c) => $c['indice'], $a['personal']['criterios']),
            'auto'     => array_map(fn ($c) => $c['indice'], $g['partes']['auto']['criterios']),
            'co'       => array_map(fn ($c) => $c['indice'], $g['partes']['co']['criterios']),
        ];
        $p->SetFont('Helvetica', 'B', 9);
        $p->SetXY(self::M, $y);
        $p->celda(60, 5, 'Rúbrica con las valoraciones', 0, 0, 'L');
        DibujoRubrica::leyenda($p, self::M + 52, $y + 2.5, ['hetero', 'personal', 'auto', 'co']);
        $y += 6.5;
        DibujoRubrica::tabla($p, $this->rubrica, self::M, $y, 186, 297 - 13 - $y, $marcas, 6.2);
    }
}
