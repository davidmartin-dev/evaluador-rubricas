<?php
declare(strict_types=1);

/**
 * @file Calculadora.php
 * @brief Cálculo de notas de heteroevaluación, coevaluación y autoevaluación.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Evaluacion;

use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Modelo\Rubrica;

/**
 * @brief Combina las lecturas de todas las hojas en notas explicables.
 *
 * Definiciones (todas las notas sobre @c nota_max):
 *  - **Valor de una marca**: el valor numérico del nivel elegido en la rúbrica.
 *  - **Media por criterio** de una parte: media de los valores recibidos en
 *    ese aspecto (los aspectos en blanco no cuentan).
 *  - **Nota parcial** = Σ(peso_a × media_a) ÷ Σ(peso_a × valor_máximo) × nota_max,
 *    sumando solo los aspectos con datos.
 *  - **Heteroevaluación** (docente): marcas de las hojas de profesorado. Con
 *    varias hojas de profesorado se hace la media de cada valor.
 *  - **Autoevaluación**: marcas que los miembros de un grupo ponen a su propio
 *    grupo (media del grupo). La autoevaluación personal de cada alumno se
 *    muestra solo como comparación.
 *  - **Coevaluación**: media de TODAS las hojas individuales de alumnado de
 *    otros grupos. Si alguien no evalúa, se usa lo que haya llegado.
 *  - **Nota final** = (P_doc × N_doc + P_co × N_co + P_auto × N_auto) ÷ suma de los
 *    pesos de las partes seleccionadas, con peso mayor que 0 y con datos.
 *  - Todos los miembros de un grupo reciben la misma nota final.
 */
final class Calculadora
{
    public const PARTES = ['hetero', 'auto', 'co']; ///< Partes de la evaluación.

    /** @brief Nombres visibles de las partes. */
    public const NOMBRES = [
        'hetero' => 'Heteroevaluación (docente)',
        'auto'   => 'Autoevaluación (grupo)',
        'co'     => 'Coevaluación',
    ];

    /** @brief Trabajo evaluado. */
    private array $trabajo;
    /** @brief Configuración del informe normalizada. */
    private array $config;
    /** @brief Valores de los niveles (índice => valor). */
    private array $valores;
    /** @brief Pesos de los aspectos (1..K => peso). */
    private array $pesos;
    /** @brief Valor máximo de la rúbrica. */
    private float $vmax;

    /**
     * @brief Constructor.
     * @param array<string, mixed> $trabajo Trabajo con su rúbrica.
     * @param array<string, mixed> $config  Configuración del informe (ver normalizarConfig()).
     */
    public function __construct(array $trabajo, array $config)
    {
        $this->trabajo = $trabajo;
        $this->config = self::normalizarConfig($config);
        $this->valores = array_map(fn ($n) => (float) $n['valor'], $trabajo['rubrica']['niveles']);
        $this->pesos = [];
        foreach ($trabajo['rubrica']['aspectos'] as $i => $a) {
            $this->pesos[$i + 1] = (int) $a['peso'];
        }
        $this->vmax = Rubrica::valorMaximo($trabajo['rubrica']);
    }

    /**
     * @brief Valida y completa la configuración del informe.
     *
     * - @c modos: subconjunto de hetero, auto, co (al menos uno).
     * - @c pesos: hetero 1..10; auto y co 0..10 (0 = se muestra pero no cuenta).
     * - @c nota_max 1..100 (10 por defecto), @c decimales 0, 1 o 2.
     * - @c umbral nota por debajo de la cual se marca al alumno en riesgo (opcional).
     *
     * @param array<string, mixed> $c Configuración recibida.
     * @return array<string, mixed> Configuración normalizada.
     */
    public static function normalizarConfig(array $c): array
    {
        $modos = array_values(array_intersect(self::PARTES, (array) ($c['modos'] ?? self::PARTES)));
        if ($modos === []) {
            $modos = ['hetero'];
        }
        $p = (array) ($c['pesos'] ?? []);
        $umbral = $c['umbral'] ?? null;
        $notaMax = max(1, min(100, (int) ($c['nota_max'] ?? 10)));
        return [
            'modos'     => $modos,
            'pesos'     => [
                'hetero' => max(1, min(10, (int) ($p['hetero'] ?? 6))),
                'auto'   => max(0, min(10, (int) ($p['auto'] ?? 1))),
                'co'     => max(0, min(10, (int) ($p['co'] ?? 3))),
            ],
            'nota_max'  => $notaMax,
            'decimales' => in_array((int) ($c['decimales'] ?? 2), [0, 1, 2], true) ? (int) ($c['decimales'] ?? 2) : 2,
            'umbral'    => ($umbral === null || $umbral === '') ? null : max(0.0, min((float) $notaMax, (float) $umbral)),
        ];
    }

    /**
     * @brief Calcula todos los resultados.
     * @param array<int, array<string, mixed>> $hojas Hojas guardadas del trabajo.
     * @return array<string, mixed> Resultados: config, avisos, docentes, alumnos, grupos, global.
     */
    public function calcular(array $hojas): array
    {
        $numGrupos = (int) $this->trabajo['grupos'];
        $avisos = [];
        $docentes = [];   // [i => ['hoja' => id, 'valoraciones' => [g][a] => idx]]
        $alumnos = [];    // clave => datos
        $descartadas = 0;
        $pendientesFilas = 0;

        foreach ($hojas as $h) {
            $i = Escaneos::interpretar($h, $this->trabajo);
            if ($i['ignorada']) {
                continue;
            }
            $pendientesFilas += count($i['pendientes']);
            if ($i['tipo'] === 'profesor') {
                $docentes[] = ['hoja' => $h['id'], 'archivo' => $h['archivo'] ?? '', 'valoraciones' => $i['valoraciones']];
                continue;
            }
            if ($i['id_pendiente'] || $i['clave'] === null) {
                $descartadas++;
                $avisos[] = 'Hoja «' . ($h['archivo'] ?? $h['id']) . '» no incluida: ' . ($i['motivo_id'] ?: 'sin identificar') . '.';
                continue;
            }
            if (isset($alumnos[$i['clave']]) && empty($alumnos[$i['clave']]['sin_hoja'])) {
                $avisos[] = 'El alumno ' . Escaneos::nombreAlumno($i['clave']) . ' tiene varias hojas: se usa la última («'
                    . ($h['archivo'] ?? $h['id']) . '»).';
            }
            $alumnos[$i['clave']] = [
                'clave' => $i['clave'], 'curso' => $i['curso'], 'linea' => $i['linea'], 'lista' => $i['lista'],
                'grupo' => $i['grupo'], 'hoja' => $h['id'], 'sin_hoja' => false, 'valoraciones' => $i['valoraciones'],
            ];
        }
        foreach ((array) ($this->trabajo['alumnos_sin_hoja'] ?? []) as $s) {
            $clave = Escaneos::claveAlumno((int) $s['curso'], (string) $s['linea'], (int) $s['lista']);
            if (!isset($alumnos[$clave]) && (int) $s['grupo'] >= 1 && (int) $s['grupo'] <= $numGrupos) {
                $alumnos[$clave] = [
                    'clave' => $clave, 'curso' => (int) $s['curso'], 'linea' => (string) $s['linea'], 'lista' => (int) $s['lista'],
                    'grupo' => (int) $s['grupo'], 'hoja' => null, 'sin_hoja' => true, 'valoraciones' => [],
                ];
            }
        }
        ksort($alumnos, SORT_NATURAL);
        if ($pendientesFilas > 0) {
            $avisos[] = "Hay $pendientesFilas valoración(es) pendiente(s) de revisión: se han tratado como no respondidas.";
        }
        if ($docentes === [] && in_array('hetero', $this->config['modos'], true)) {
            $avisos[] = 'No hay ninguna hoja de profesorado: la heteroevaluación no cuenta en la nota.';
        }
        $cursos = array_unique(array_map(fn ($a) => $a['curso'], $alumnos));
        if (count($cursos) > 1) {
            $avisos[] = 'Aparecen alumnos de varios cursos (' . implode(', ', $cursos) . '): revise la identificación de las hojas.';
        }

        // --- Resultados por grupo ----------------------------------------------------
        $grupos = [];
        for ($g = 1; $g <= $numGrupos; $g++) {
            $grupos[$g] = $this->calcularGrupo($g, $docentes, $alumnos);
        }

        // --- Alumnado -------------------------------------------------------------------
        $umbral = $this->config['umbral'];
        foreach ($alumnos as $clave => &$a) {
            $g = $grupos[$a['grupo']] ?? null;
            $personal = [];
            foreach ($a['valoraciones'][$a['grupo']] ?? [] as $asp => $idx) {
                if ($idx !== null) {
                    $personal[$asp] = ['n' => 1, 'media' => $this->valores[$idx], 'indice' => (float) $idx, 'desv' => 0.0];
                }
            }
            $a['personal'] = ['criterios' => $personal, 'nota' => $this->notaParcial($personal)];
            $a['final'] = $g['final'] ?? null;
            $a['riesgo'] = $umbral !== null && $a['final'] !== null && $a['final'] < $umbral;
            $a['evaluados'] = 0;
            foreach ($a['valoraciones'] as $gg => $filas) {
                if ($gg !== $a['grupo'] && array_filter($filas, fn ($v) => $v !== null) !== []) {
                    $a['evaluados']++;
                }
            }
        }
        unset($a);

        // --- Global -----------------------------------------------------------------------
        $finales = array_values(array_filter(array_map(fn ($a) => $a['final'], $alumnos), fn ($v) => $v !== null));
        $global = [
            'alumnos'        => count($alumnos),
            'con_hoja'       => count(array_filter($alumnos, fn ($a) => !$a['sin_hoja'])),
            'docentes'       => count($docentes),
            'descartadas'    => $descartadas,
            'pendientes'     => $pendientesFilas,
            'media'          => $finales ? array_sum($finales) / count($finales) : null,
            'desv'           => self::desviacion($finales),
            'minimo'         => $finales ? min($finales) : null,
            'maximo'         => $finales ? max($finales) : null,
            'riesgo'         => count(array_filter($alumnos, fn ($a) => $a['riesgo'])),
            'aprobados'      => count(array_filter($finales, fn ($v) => $v >= $this->config['nota_max'] / 2)),
        ];

        return [
            'config'   => $this->config,
            'avisos'   => $avisos,
            'docentes' => array_map(fn ($d) => ['hoja' => $d['hoja'], 'archivo' => $d['archivo']], $docentes),
            'alumnos'  => $alumnos,
            'grupos'   => $grupos,
            'global'   => $global,
        ];
    }

    /**
     * @brief Resultados de un grupo evaluado.
     * @param int                                $g        Grupo.
     * @param array<int, array<string, mixed>>   $docentes Hojas de profesorado.
     * @param array<string, array<string, mixed>> $alumnos Alumnado (clave => datos).
     * @return array<string, mixed> Partes, criterios, estadísticas, calibración y nota final.
     */
    private function calcularGrupo(int $g, array $docentes, array $alumnos): array
    {
        // Recogida de valoraciones de cada parte: lista de hojas, cada una aspecto => índice.
        $fuentes = ['hetero' => [], 'auto' => [], 'co' => []];
        foreach ($docentes as $d) {
            $fuentes['hetero'][] = $d['valoraciones'][$g] ?? [];
        }
        $miembros = [];
        foreach ($alumnos as $a) {
            if ($a['grupo'] === $g) {
                $miembros[] = $a['clave'];
            }
            if ($a['sin_hoja']) {
                continue;
            }
            $fuentes[$a['grupo'] === $g ? 'auto' : 'co'][] = $a['valoraciones'][$g] ?? [];
        }

        $partes = [];
        foreach (self::PARTES as $parte) {
            $hojas = array_values(array_filter($fuentes[$parte], fn ($f) => array_filter($f, fn ($v) => $v !== null) !== []));
            $criterios = $this->criterios($hojas);
            $notasHoja = array_values(array_filter(array_map(fn ($f) => $this->notaParcial($this->criterios([$f])), $hojas), fn ($v) => $v !== null));
            $partes[$parte] = [
                'n'         => count($hojas),
                'criterios' => $criterios,
                'nota'      => $this->notaParcial($criterios),
                'notas'     => $notasHoja,
                'desv'      => self::desviacion($notasHoja),
                'minimo'    => $notasHoja ? min($notasHoja) : null,
                'maximo'    => $notasHoja ? max($notasHoja) : null,
            ];
        }

        // Nota final ponderada.
        $suma = 0.0;
        $pesos = 0;
        $detalle = [];
        foreach (self::PARTES as $parte) {
            $peso = $this->config['pesos'][$parte];
            $activa = in_array($parte, $this->config['modos'], true);
            $nota = $partes[$parte]['nota'];
            $cuenta = $activa && $peso > 0 && $nota !== null;
            $detalle[$parte] = ['activa' => $activa, 'peso' => $peso, 'nota' => $nota, 'cuenta' => $cuenta];
            if ($cuenta) {
                $suma += $peso * $nota;
                $pesos += $peso;
            }
        }
        $final = $pesos > 0 ? $suma / $pesos : null;

        // Calibración: diferencias entre partes (en nota) y por criterio (en % del máximo).
        $cal = [];
        foreach ([['auto', 'hetero'], ['co', 'hetero'], ['auto', 'co']] as [$x, $y]) {
            $nx = $partes[$x]['nota'];
            $ny = $partes[$y]['nota'];
            $porCriterio = [];
            foreach ($this->pesos as $asp => $_) {
                $mx = $partes[$x]['criterios'][$asp]['media'] ?? null;
                $my = $partes[$y]['criterios'][$asp]['media'] ?? null;
                $porCriterio[$asp] = ($mx === null || $my === null) ? null : ($mx - $my) / $this->vmax * 100;
            }
            $cal[$x . '_' . $y] = ['diferencia' => ($nx === null || $ny === null) ? null : $nx - $ny, 'criterios' => $porCriterio];
        }

        // Comparación entre docentes.
        $porDocente = [];
        foreach ($docentes as $k => $d) {
            $porDocente[$k + 1] = $this->notaParcial($this->criterios([$d['valoraciones'][$g] ?? []]));
        }

        return [
            'grupo'      => $g,
            'miembros'   => $miembros,
            'partes'     => $partes,
            'detalle'    => $detalle,
            'final'      => $final,
            'calibracion'=> $cal,
            'docentes'   => $porDocente,
        ];
    }

    /**
     * @brief Media, desviación e índice medio de cada aspecto a partir de varias hojas.
     * @param array<int, array<int, ?int>> $hojas Cada hoja: aspecto => índice de nivel (o null).
     * @return array<int, array{n: int, media: float, indice: float, desv: float}> Solo aspectos con datos.
     */
    private function criterios(array $hojas): array
    {
        $r = [];
        foreach ($this->pesos as $asp => $_) {
            $vals = [];
            $idx = [];
            foreach ($hojas as $f) {
                $v = $f[$asp] ?? null;
                if ($v !== null && isset($this->valores[$v])) {
                    $vals[] = $this->valores[$v];
                    $idx[] = $v;
                }
            }
            if ($vals !== []) {
                $r[$asp] = [
                    'n'      => count($vals),
                    'media'  => array_sum($vals) / count($vals),
                    'indice' => array_sum($idx) / count($idx),
                    'desv'   => (float) self::desviacion($vals),
                ];
            }
        }
        return $r;
    }

    /**
     * @brief Nota parcial: media ponderada de los criterios con datos.
     * @param array<int, array{media: float}> $criterios Aspecto => media de valores.
     * @return float|null Nota sobre nota_max o null si no hay datos.
     */
    public function notaParcial(array $criterios): ?float
    {
        $num = 0.0;
        $den = 0.0;
        foreach ($criterios as $asp => $c) {
            $w = $this->pesos[$asp] ?? 0;
            $num += $w * $c['media'];
            $den += $w * $this->vmax;
        }
        return $den > 0 ? $num / $den * $this->config['nota_max'] : null;
    }

    /**
     * @brief Desviación típica poblacional.
     * @param float[] $v Valores.
     * @return float|null Desviación o null si no hay valores.
     */
    public static function desviacion(array $v): ?float
    {
        $n = count($v);
        if ($n === 0) {
            return null;
        }
        $m = array_sum($v) / $n;
        return sqrt(array_sum(array_map(fn ($x) => ($x - $m) ** 2, $v)) / $n);
    }
}
