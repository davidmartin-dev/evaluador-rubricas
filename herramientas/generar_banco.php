<?php
declare(strict_types=1);

/**
 * @file generar_banco.php
 * @brief Genera un banco de hojas sintéticas que simulan una clase completa (herramienta de desarrollo).
 *
 * Uso:
 * @code
 *   php herramientas/generar_banco.php --salida=/tmp/banco [--grupos=6] [--aspectos=6] [--niveles=4]
 *        [--por-grupo=4] [--profesores=1] [--plantilla=adaptada|generica] [--nivel=normal]
 *        [--semilla=1] [--pdf]
 * @endcode
 *
 * Cada grupo tiene una «calidad real» (nivel medio de desempeño). El profesorado marca
 * esa calidad con poco ruido; cada alumno valora a su grupo con un ligero sesgo al alza
 * y a los demás grupos con más ruido. Se mezclan marcas normales, en blanco, dobles,
 * borradas y parciales, con bolígrafo y lápiz, y se simulan los defectos del escaneo.
 *
 * Resultado: hoja_NNN.jpg, verdad.json (marcas e identificación esperadas) y,
 * con --pdf, escaneos.pdf (todas las hojas en un PDF multipágina).
 *
 * Requiere GD, ImageMagick y pdftoppm (o ImageMagick con Ghostscript).
 */

require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/Sinteticas.php';

use EvaluadorRubricas\Omr\DisenoHoja;
use EvaluadorRubricas\Omr\HerramientasExternas;
use EvaluadorRubricas\Pdf\GeneradorPlantilla;

$op = getopt('', ['salida:', 'grupos::', 'aspectos::', 'niveles::', 'por-grupo::', 'profesores::', 'plantilla::', 'nivel::', 'semilla::', 'pdf']);
$salida = $op['salida'] ?? null;
if (!$salida) {
    fwrite(STDERR, "Indique --salida=carpeta\n");
    exit(1);
}
$grupos = max(1, min(12, (int) ($op['grupos'] ?? 6)));
$aspectos = max(3, min(10, (int) ($op['aspectos'] ?? 6)));
$niveles = max(2, min(5, (int) ($op['niveles'] ?? 4)));
$porGrupo = max(1, (int) ($op['por-grupo'] ?? 4));
$profesores = max(0, (int) ($op['profesores'] ?? 1));
$tipoPlantilla = ($op['plantilla'] ?? 'adaptada') === 'generica' ? 'generica' : 'adaptada';
$nivel = $op['nivel'] ?? 'normal';
$semilla = (int) ($op['semilla'] ?? 1);
const PPP = 200;
$pxmm = PPP / 25.4;

$h = new HerramientasExternas();
$convert = $h->imagemagick ?? throw new RuntimeException('Hace falta ImageMagick.');
@mkdir($salida, 0775, true);

// 1) Plantilla en blanco rasterizada.
$trabajo = [
    'titulo' => 'Banco sintético', 'grupos' => $grupos,
    'rubrica' => [
        'titulo' => 'Rúbrica sintética',
        'niveles' => array_map(fn ($i) => ['titulo' => 'Nivel ' . ($i + 1), 'valor' => $i + 1], range(0, $niveles - 1)),
        'aspectos' => array_map(fn ($i) => ['titulo' => "Aspecto $i", 'peso' => 1, 'descriptores' => []], range(1, $aspectos)),
    ],
];
$pdf = $salida . '/plantilla.pdf';
file_put_contents($pdf, (new GeneradorPlantilla($tipoPlantilla === 'adaptada' ? $trabajo : null))->generar());
$png = $salida . '/plantilla';
if ($h->pdftoppm) {
    exec(escapeshellarg($h->pdftoppm) . ' -r ' . PPP . ' -gray -png -singlefile ' . escapeshellarg($pdf) . ' ' . escapeshellarg($png));
} else {
    exec(escapeshellarg($convert) . ' -density ' . PPP . ' ' . escapeshellarg($pdf) . ' -colorspace Gray ' . escapeshellarg($png . '.png'));
}
$png .= '.png';

$s = new Sinteticas($semilla);
$radio = DisenoHoja::RADIO_BURBUJA * $pxmm;

// 2) Personas: alumnado (curso 3, líneas A y B) y profesorado.
$calidad = [];
for ($g = 1; $g <= $grupos; $g++) {
    $calidad[$g] = $s->azar(0.8, $niveles - 1.0);   // índice medio de nivel (0..niveles-1)
}
$personas = [];
$numeros = ['A' => 0, 'B' => 0];
for ($g = 1; $g <= $grupos; $g++) {
    for ($k = 0; $k < $porGrupo; $k++) {
        $linea = $s->probabilidad(0.5) ? 'A' : 'B';
        $numeros[$linea]++;
        if ($numeros[$linea] > DisenoHoja::MAX_LISTA) {
            $linea = $linea === 'A' ? 'B' : 'A';
            $numeros[$linea]++;
        }
        $personas[] = ['tipo' => 'alumno', 'curso' => 3, 'linea' => $linea, 'lista' => $numeros[$linea], 'grupo' => $g];
    }
}
for ($p = 0; $p < $profesores; $p++) {
    $personas[] = ['tipo' => 'profesor'];
}
shuffle($personas);

/**
 * @brief Nivel que marca un evaluador para una fila, con ruido y sesgo.
 */
$elegir = function (float $base, float $ruido, float $sesgo) use ($s, $niveles): int {
    $v = $base + $sesgo + $s->azar(-$ruido, $ruido);
    return max(0, min($niveles - 1, (int) round($v)));
};

$verdades = [];
$imagenes = [];
foreach ($personas as $i => $per) {
    $img = imagecreatefrompng($png);
    imagepalettetotruecolor($img);
    $util = $s->azar(0, 1) < 0.6 ? 'boligrafo' : ($s->azar(0, 1) < 0.75 ? 'lapiz' : 'lapiz_flojo');
    $marcas = [];
    $tipos = [];
    for ($g = 1; $g <= $grupos; $g++) {
        $propio = $per['tipo'] === 'alumno' && $per['grupo'] === $g;
        [$ruido, $sesgo] = $per['tipo'] === 'profesor' ? [0.6, 0.0] : ($propio ? [0.7, 0.5] : [1.1, 0.0]);
        for ($a = 1; $a <= $aspectos; $a++) {
            $fila = DisenoHoja::indiceFila($g, $a);
            $n = $elegir($calidad[$g], $ruido, $sesgo);
            $otra = ($n + mt_rand(1, $niveles - 1)) % $niveles;
            $x = $s->azar(0, 1);
            if ($x < 0.86) {
                $tipo = 'normal';
                $trazos = [$n => 'normal'];
                $esperado = [$n];
            } elseif ($x < 0.90) {
                $tipo = 'blanco';
                $trazos = [];
                $esperado = [];
            } elseif ($x < 0.92) {
                $tipo = 'doble';
                $trazos = [$n => 'normal', $otra => 'normal'];
                $esperado = [min($n, $otra), max($n, $otra)];
            } elseif ($x < 0.96) {
                $tipo = 'borrado';
                $trazos = [$n => 'normal', $otra => 'borrado'];
                $esperado = [$n];
            } else {
                $tipo = 'parcial';
                $trazos = [$n => 'parcial'];
                $esperado = [$n];
            }
            foreach ($trazos as $o => $estilo) {
                [$bx, $by] = DisenoHoja::burbuja($g, $a, $o);
                $s->dibujarMarca($img, $bx * $pxmm, $by * $pxmm, $radio, $estilo, $util);
            }
            $marcas[$fila] = $esperado;
            $tipos[$fila] = $tipo;
        }
    }
    // Identificación.
    if ($per['tipo'] === 'profesor') {
        $id = [DisenoHoja::PROFESOR];
    } else {
        $id = [
            DisenoHoja::burbujasId('curso')[$per['curso'] - 1],
            DisenoHoja::burbujasId('linea')[array_search($per['linea'], DisenoHoja::LINEAS, true)],
            DisenoHoja::burbujasId('lista')[$per['lista'] - 1],
            DisenoHoja::burbujasId('grupo')[$per['grupo'] - 1],
        ];
    }
    foreach ($id as [$x, $y]) {
        $s->dibujarMarca($img, $x * $pxmm, $y * $pxmm, $radio, 'normal', $util === 'lapiz_flojo' ? 'lapiz' : $util);
    }

    $param = $s->parametros($nivel, imagesx($img), imagesy($img), $pxmm);
    if ($param['estiramiento'] > 0) {
        $img = $s->estirarAlimentador($img, $param['estiramiento']);
    }
    $tmp = $salida . '/tmp.png';
    imagepng($img, $tmp, 1);
    $nombre = sprintf('hoja_%03d.jpg', $i + 1);
    $s->degradar($convert, $tmp, $salida . '/' . $nombre, $param);
    unlink($tmp);
    $imagenes[] = $salida . '/' . $nombre;
    $verdades[$nombre] = $per + ['marcas' => $marcas, 'tipos' => $tipos, 'util' => $util, 'parametros' => $param];
    fwrite(STDERR, "\r$nombre ({$per['tipo']}, $util)      ");
}

if (isset($op['pdf'])) {
    $orden = escapeshellarg($convert);
    foreach ($imagenes as $f) {
        $orden .= ' ' . escapeshellarg($f);
    }
    exec($orden . ' -density 150 -units PixelsPerInch -compress jpeg -quality 80 ' . escapeshellarg($salida . '/escaneos.pdf') . ' 2>&1', $out, $codigo);
    if ($codigo !== 0) {
        fwrite(STDERR, "\nNo se pudo crear el PDF: " . implode("\n", $out) . "\n");
    }
}

file_put_contents($salida . '/verdad.json', json_encode([
    'plantilla' => $tipoPlantilla, 'nivel' => $nivel, 'semilla' => $semilla,
    'grupos' => $grupos, 'aspectos' => $aspectos, 'niveles' => $niveles, 'calidad' => $calidad,
    'rubrica' => $trabajo['rubrica'], 'hojas' => $verdades,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
fwrite(STDERR, "\nBanco de " . count($personas) . " hojas generado en $salida\n");
