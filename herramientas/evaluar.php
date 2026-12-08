<?php
declare(strict_types=1);

/**
 * @file evaluar.php
 * @brief Mide la precisión del lector OMR sobre un banco sintético (ver generar_banco.php).
 *
 * Uso:
 * @code
 *   php herramientas/evaluar.php --dir=/tmp/banco [--json=resultado.json]
 * @endcode
 *
 * Métricas por fila (aspecto de un grupo):
 *  - correctas: la lectura coincide con lo que marcó el evaluador.
 *  - a revisar: el lector avisa de que la fila es dudosa (la revisión manual la resolverá).
 *  - errores:   la lectura NO coincide y el lector no avisa (error silencioso: falsea la nota).
 * Además se comprueba la identificación (curso, línea, nº de lista, grupo o casilla P) y
 * que no aparezcan marcas en filas sin uso.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use EvaluadorRubricas\Omr\CargadorImagen;
use EvaluadorRubricas\Omr\HerramientasExternas;
use EvaluadorRubricas\Omr\LectorHoja;

$op = getopt('', ['dir:', 'json::']);
$dir = rtrim($op['dir'] ?? '', '/');
$verdad = json_decode((string) @file_get_contents($dir . '/verdad.json'), true);
if (!$verdad) {
    fwrite(STDERR, "No se encuentra verdad.json en $dir\n");
    exit(1);
}
$tmp = sys_get_temp_dir() . '/er_eval_' . getmypid();
@mkdir($tmp);
$cargador = new CargadorImagen(new HerramientasExternas(), 'auto', 1754, $tmp);
$lector = new LectorHoja();

$tot = ['hojas' => 0, 'fallidas' => 0, 'filas' => 0, 'correctas' => 0, 'revisar' => 0, 'errores' => 0, 'id_ok' => 0, 'id_dudoso' => 0, 'fantasmas' => 0, 'tiempo' => 0.0];
$porTipo = [];
$porUtil = [];
$detalle = [];
foreach ($verdad['hojas'] as $nombre => $v) {
    $tot['hojas']++;
    $t0 = microtime(true);
    try {
        $d = $lector->leer($cargador->cargar($dir . '/' . $nombre))->datos;
    } catch (Throwable $e) {
        $tot['fallidas']++;
        $detalle[] = "$nombre: NO PROCESADA (" . $e->getMessage() . ')';
        continue;
    } finally {
        $tot['tiempo'] += microtime(true) - $t0;
    }
    $esProfesor = $v['tipo'] === 'profesor';
    $idOk = $esProfesor ? $d['profesor'] === true
        : (!$d['profesor'] && (int) $d['curso'] === $v['curso'] && $d['linea'] === $v['linea'] && (int) $d['lista'] === $v['lista'] && (int) $d['grupo'] === $v['grupo']);
    if ($idOk) {
        $tot['id_ok']++;
    } elseif (!empty($d['idDudoso'])) {
        $tot['id_dudoso']++;
    } else {
        $detalle[] = sprintf('%s: identificación errónea (esperado %s, leído %s)', $nombre,
            $esProfesor ? 'P' : "{$v['curso']}{$v['linea']}-{$v['lista']} g{$v['grupo']}",
            $d['profesor'] ? 'P' : "{$d['curso']}{$d['linea']}-{$d['lista']} g{$d['grupo']}");
    }
    $dudosas = array_map('intval', array_keys($d['confianza'] ?? []));
    foreach ($v['marcas'] as $fila => $esperadas) {
        $fila = (int) $fila;
        $leidas = $d['marcas'][(string) $fila] ?? $d['marcas'][$fila] ?? [];
        sort($leidas);
        sort($esperadas);
        $tipo = $v['tipos'][(string) $fila];
        foreach ([&$porTipo[$tipo], &$porUtil[$v['util']]] as &$ref) {
            $ref ??= ['n' => 0, 'correctas' => 0, 'revisar' => 0, 'errores' => 0];
        }
        unset($ref);
        $clave = in_array($fila, $dudosas, true) ? 'revisar' : ($leidas === $esperadas ? 'correctas' : 'errores');
        if ($clave === 'errores' && count($detalle) < 60) {
            $detalle[] = sprintf('%s fila %d (%s, %s): esperado [%s] leído [%s]', $nombre, $fila, $tipo, $v['util'], implode(',', $esperadas), implode(',', $leidas));
        }
        $tot['filas']++;
        $tot[$clave]++;
        $porTipo[$tipo]['n']++;
        $porTipo[$tipo][$clave]++;
        $porUtil[$v['util']]['n']++;
        $porUtil[$v['util']][$clave]++;
    }
    foreach ($d['marcas'] as $fila => $ops) {
        if (!isset($v['marcas'][(string) $fila]) && $ops !== []) {
            $tot['fantasmas']++;
        }
    }
}
@array_map('unlink', glob($tmp . '/*') ?: []);
@rmdir($tmp);

$pct = fn ($a, $b) => $b > 0 ? sprintf('%6.2f %%', 100 * $a / $b) : '   -   ';
$procesadas = $tot['hojas'] - $tot['fallidas'];
echo "\n=== Banco $dir (plantilla {$verdad['plantilla']}, nivel {$verdad['nivel']}) ===\n";
printf("Hojas: %d  procesadas: %d  fallidas: %d  tiempo medio: %.2f s\n", $tot['hojas'], $procesadas, $tot['fallidas'], $tot['hojas'] ? $tot['tiempo'] / $tot['hojas'] : 0);
printf("Identificación correcta: %s  (dudosa, a revisar: %d)\n", $pct($tot['id_ok'], $procesadas), $tot['id_dudoso']);
printf("Filas: %d  correctas: %s  a revisar: %s  errores silenciosos: %s  marcas fantasma: %d\n", $tot['filas'],
    $pct($tot['correctas'], $tot['filas']), $pct($tot['revisar'], $tot['filas']), $pct($tot['errores'], $tot['filas']), $tot['fantasmas']);
echo "\nPor tipo de marca:\n";
foreach ($porTipo as $t => $x) {
    printf("  %-8s n=%5d  correctas %s  revisar %s  errores %s\n", $t, $x['n'], $pct($x['correctas'], $x['n']), $pct($x['revisar'], $x['n']), $pct($x['errores'], $x['n']));
}
echo "Por útil de escritura:\n";
foreach ($porUtil as $t => $x) {
    printf("  %-11s n=%5d  correctas %s  revisar %s  errores %s\n", $t, $x['n'], $pct($x['correctas'], $x['n']), $pct($x['revisar'], $x['n']), $pct($x['errores'], $x['n']));
}
if ($detalle) {
    echo "\nPrimeras incidencias:\n  " . implode("\n  ", array_slice($detalle, 0, 20)) . "\n";
}
if (!empty($op['json'])) {
    file_put_contents($op['json'], json_encode(['dir' => $dir, 'plantilla' => $verdad['plantilla'], 'nivel' => $verdad['nivel'],
        'totales' => $tot, 'porTipo' => $porTipo, 'porUtil' => $porUtil, 'incidencias' => $detalle], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
