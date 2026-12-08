<?php
declare(strict_types=1);

/**
 * @file ejecutar.php
 * @brief Pruebas automáticas del Evaluador de Rúbricas (sin dependencias externas).
 *
 * Uso:
 * @code
 *   php tests/ejecutar.php
 * @endcode
 *
 * Solo necesita PHP 8.3 con GD: la hoja de prueba se dibuja con GD a partir de
 * DisenoHoja, así que no hacen falta ImageMagick, GraphicsMagick ni Poppler.
 * Devuelve código 0 si todo va bien y 1 si alguna prueba falla.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use EvaluadorRubricas\Evaluacion\Calculadora;
use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Modelo\Rubrica;
use EvaluadorRubricas\Modelo\Usuarios;
use EvaluadorRubricas\Nucleo\AlmacenJson;
use EvaluadorRubricas\Omr\Clasificador;
use EvaluadorRubricas\Omr\DisenoHoja;
use EvaluadorRubricas\Omr\ErrorLectura;
use EvaluadorRubricas\Omr\Homografia;
use EvaluadorRubricas\Omr\Imagen;
use EvaluadorRubricas\Omr\LectorHoja;
use EvaluadorRubricas\Pdf\DibujoRubrica;
use EvaluadorRubricas\Pdf\GeneradorInforme;
use EvaluadorRubricas\Pdf\GeneradorPlantilla;
use EvaluadorRubricas\Pdf\GeneradorRubrica;

$total = 0;
$fallos = 0;

/**
 * @brief Ejecuta una prueba y muestra su resultado.
 * @param string   $nombre Descripción.
 * @param callable $f      Cuerpo de la prueba (lanza una excepción si falla).
 */
function prueba(string $nombre, callable $f): void
{
    global $total, $fallos;
    $total++;
    try {
        $f();
        echo "  ✓ $nombre\n";
    } catch (\Throwable $e) {
        $fallos++;
        echo "  ✗ $nombre\n      " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}

/** @brief Falla si la condición es falsa. */
function afirmar(bool $condicion, string $mensaje = 'la condición no se cumple'): void
{
    if (!$condicion) {
        throw new \RuntimeException($mensaje);
    }
}

/** @brief Falla si los valores no son idénticos. */
function igual(mixed $esperado, mixed $obtenido, string $que = ''): void
{
    if ($esperado !== $obtenido) {
        throw new \RuntimeException(($que ? "$que: " : '') . 'se esperaba ' . json_encode($esperado) . ' y se obtuvo ' . json_encode($obtenido));
    }
}

/** @brief Falla si dos números difieren más que la tolerancia. */
function cerca(float $esperado, ?float $obtenido, float $tolerancia = 0.001, string $que = ''): void
{
    if ($obtenido === null || abs($esperado - $obtenido) > $tolerancia) {
        throw new \RuntimeException(($que ? "$que: " : '') . "se esperaba $esperado y se obtuvo " . json_encode($obtenido));
    }
}

/**
 * @brief Dibuja con GD una hoja de respuestas «escaneada» con las marcas indicadas.
 * @param array<int, int[]>  $marcas fila (1..120) => niveles rellenos (0..4)
 * @param array<string, int> $id     campo => índice marcado (curso, linea, lista, grupo)
 * @param bool               $profesor Marcar la casilla P.
 * @param float              $pxmm   Resolución (píxeles por mm).
 * @param array<int, int[]>  $borradas fila => niveles con un borrón.
 * @return \GdImage
 */
function hojaSintetica(array $marcas, array $id, bool $profesor = false, float $pxmm = 6.0, array $borradas = []): \GdImage
{
    $img = imagecreatetruecolor((int) round(DisenoHoja::ANCHO * $pxmm), (int) round(DisenoHoja::ALTO * $pxmm));
    $blanco = imagecolorallocate($img, 250, 250, 248);
    $negro = imagecolorallocate($img, 20, 20, 25);
    $gris = imagecolorallocate($img, 120, 120, 120);
    $tinta = imagecolorallocate($img, 30, 40, 120);
    $borron = imagecolorallocate($img, 200, 202, 215);
    imagefill($img, 0, 0, $blanco);
    $px = fn (float $mm) => (int) round($mm * $pxmm);
    $cuadrado = function (float $cx, float $cy, float $lado) use ($img, $negro, $px) {
        imagefilledrectangle($img, $px($cx - $lado / 2), $px($cy - $lado / 2), $px($cx + $lado / 2), $px($cy + $lado / 2), $negro);
    };
    foreach (DisenoHoja::referencias() as [$x, $y]) {
        $cuadrado($x, $y, DisenoHoja::LADO_REFERENCIA);
    }
    $cuadrado(DisenoHoja::ORIENTACION[0], DisenoHoja::ORIENTACION[1], DisenoHoja::LADO_ORIENTACION);
    imagesetthickness($img, 2);
    $d = $px(2 * DisenoHoja::RADIO_BURBUJA);
    $burbuja = function (array $c, int $relleno) use ($img, $gris, $tinta, $borron, $px, $d) {
        imageellipse($img, $px($c[0]), $px($c[1]), $d, $d, $gris);
        if ($relleno === 1) {
            imagefilledellipse($img, $px($c[0]), $px($c[1]), (int) ($d * 0.92), (int) ($d * 0.92), $tinta);
        } elseif ($relleno === 2) {
            imagefilledellipse($img, $px($c[0]), $px($c[1]), (int) ($d * 0.85), (int) ($d * 0.85), $borron);
        }
    };
    for ($g = 1; $g <= DisenoHoja::MAX_GRUPOS; $g++) {
        for ($a = 1; $a <= DisenoHoja::MAX_ASPECTOS; $a++) {
            $f = DisenoHoja::indiceFila($g, $a);
            for ($n = 0; $n < DisenoHoja::MAX_NIVELES; $n++) {
                $r = in_array($n, $marcas[$f] ?? [], true) ? 1 : (in_array($n, $borradas[$f] ?? [], true) ? 2 : 0);
                $burbuja(DisenoHoja::burbuja($g, $a, $n), $r);
            }
        }
    }
    foreach (DisenoHoja::CAMPOS_ID as $campo) {
        foreach (DisenoHoja::burbujasId($campo) as $i => $c) {
            $burbuja($c, ($id[$campo] ?? -1) === $i ? 1 : 0);
        }
    }
    $burbuja(DisenoHoja::PROFESOR, $profesor ? 1 : 0);
    return $img;
}

/**
 * @brief Construye una hoja guardada (como la produce Procesador) a partir de sus marcas.
 */
function hojaGuardada(string $id, array $marcas, bool $profesor, ?int $curso = null, ?string $linea = null, ?int $lista = null, ?int $grupo = null, array $confianza = []): array
{
    $m = [];
    foreach ($marcas as $f => $ops) {
        $m[(string) $f] = $ops;
    }
    return ['id' => $id, 'archivo' => $id, 'lectura' => ['marcas' => $m, 'confianza' => $confianza, 'curso' => $curso,
        'linea' => $linea, 'lista' => $lista, 'grupo' => $grupo, 'profesor' => $profesor, 'idDudoso' => []],
        'correcciones' => [], 'id_manual' => [], 'revisado' => null, 'ignorada' => false];
}

$tmp = sys_get_temp_dir() . '/er_pruebas_' . getmypid();
@mkdir($tmp, 0775, true);

// Trabajo de referencia: 2 grupos, 3 aspectos de pesos 1-2-1, niveles de valor 1..4.
$trabajo = [
    'id' => 'prueba', 'titulo' => 'Prueba', 'grupos' => 2, 'alumnos_sin_hoja' => [],
    'rubrica' => Rubrica::normalizar([
        'titulo' => 'Rúbrica de prueba', 'nivel_educativo' => 'ESO',
        'niveles' => [['titulo' => 'A', 'valor' => 1], ['titulo' => 'B', 'valor' => 2], ['titulo' => 'C', 'valor' => 3], ['titulo' => 'D', 'valor' => 4]],
        'aspectos' => [
            ['titulo' => 'Uno', 'peso' => 1, 'descriptores' => ['a', 'b', 'c', 'd']],
            ['titulo' => 'Dos', 'peso' => 2, 'descriptores' => ['a', 'b', 'c', 'd']],
            ['titulo' => 'Tres', 'peso' => 1, 'descriptores' => ['a', 'b', 'c', 'd']],
        ],
    ]),
];
$f = fn (int $g, int $a) => DisenoHoja::indiceFila($g, $a);

// ---------------------------------------------------------------------------------------------
echo "Geometría de la hoja\n";
prueba('filas, burbujas e identificación según la plantilla', function () use ($f) {
    igual(1, $f(1, 1));
    igual(120, $f(12, 10));
    igual(54, $f(6, 4), 'grupo 6, aspecto 4');
    igual([34.5, 74.0], DisenoHoja::burbuja(1, 1, 0), 'grupo 1, A');
    cerca(76.5 + 4 * 6.2, DisenoHoja::burbuja(2, 1, 4)[0], 0.001, 'grupo 2, E');
    cerca(140.0 + 9 * 6.0, DisenoHoja::burbuja(5, 10, 0)[1], 0.001, 'grupo 5, aspecto 10');
    igual(34, count(DisenoHoja::burbujasId('lista')));
    igual(12, count(DisenoHoja::burbujasId('grupo')));
    igual(9, count(DisenoHoja::burbujasId('linea')));
});

// ---------------------------------------------------------------------------------------------
echo "Homografía y clasificación\n";
prueba('la homografía transforma exactamente las cuatro esquinas', function () {
    $o = [[0, 0], [100, 0], [100, 200], [0, 200]];
    $d = [[10, 12], [215, 8], [220, 410], [5, 405]];
    $h = Homografia::desdePuntos($o, $d);
    foreach ($o as $i => [$x, $y]) {
        [$u, $v] = $h->aplicar($x, $y);
        cerca($d[$i][0], $u, 1e-6);
        cerca($d[$i][1], $v, 1e-6);
    }
});
$cl = new Clasificador();
prueba('una marca clara es una valoración segura', function () use ($cl) {
    $r = $cl->fila([0.05, 0.06, 0.85, 0.07, 0.05], 0.06);
    igual([2], $r['marcadas']);
    igual(Clasificador::ALTA, $r['confianza']);
});
prueba('una fila vacía queda en blanco', function () use ($cl) {
    igual([], $cl->fila([0.05, 0.06, 0.05, 0.07, 0.05], 0.06)['marcadas']);
});
prueba('dos marcas claras se detectan como doble marca', function () use ($cl) {
    igual([1, 3], $cl->fila([0.05, 0.80, 0.06, 0.82, 0.05], 0.06)['marcadas']);
});

// ---------------------------------------------------------------------------------------------
echo "Rúbricas\n";
prueba('normalizar recorta límites y completa descriptores', function () {
    $r = Rubrica::normalizar(['titulo' => '  T  ', 'niveles' => array_fill(0, 7, ['titulo' => 'n', 'valor' => '2,5']),
        'aspectos' => [['titulo' => 'x', 'peso' => 99, 'descriptores' => ['uno']]]]);
    igual('T', $r['titulo']);
    igual(Rubrica::MAX_NIVELES, count($r['niveles']));
    igual(2.5, $r['niveles'][0]['valor']);
    igual(10, $r['aspectos'][0]['peso']);
    igual(Rubrica::MAX_NIVELES, count($r['aspectos'][0]['descriptores']));
});
prueba('errores impide confirmar rúbricas incompletas', function () use ($trabajo) {
    igual([], Rubrica::errores($trabajo['rubrica']), 'rúbrica válida');
    $mal = $trabajo['rubrica'];
    $mal['titulo'] = '';
    $mal['niveles'][1]['valor'] = 1;
    $mal['aspectos'] = array_slice($mal['aspectos'], 0, 2);
    afirmar(count(Rubrica::errores($mal)) >= 3, 'deben detectarse título, valores repetidos y pocos aspectos');
});
prueba('los modelos predefinidos son rúbricas válidas', function () {
    $ficheros = glob(ER_RAIZ . '/modelos/*.json') ?: [];
    afirmar(count($ficheros) >= 6, 'faltan modelos');
    foreach ($ficheros as $fi) {
        $m = json_decode((string) file_get_contents($fi), true);
        igual([], Rubrica::errores(Rubrica::normalizar($m['rubrica'] ?? [])), basename($fi));
    }
});

// ---------------------------------------------------------------------------------------------
echo "Interpretación de hojas\n";
prueba('la propia hoja es autoevaluación y las demás coevaluación', function () use ($trabajo, $f) {
    $h = hojaGuardada('h1', [$f(1, 1) => [2], $f(2, 3) => [1]], false, 3, 'A', 7, 1);
    $i = Escaneos::interpretar($h, $trabajo);
    igual('alumno', $i['tipo']);
    igual('3A-07', $i['clave']);
    igual(1, $i['grupo']);
    igual([], $i['pendientes']);
});
prueba('la casilla P ignora la identificación del alumno', function () use ($trabajo) {
    $i = Escaneos::interpretar(hojaGuardada('h2', [], true, 3, 'A', 7, 1), $trabajo);
    igual('profesor', $i['tipo']);
    igual(null, $i['clave']);
});
prueba('filas dudosas quedan pendientes y las correcciones manuales mandan', function () use ($trabajo, $f) {
    $fila = $f(1, 2);
    $h = hojaGuardada('h3', [$fila => [0, 3]], false, 3, 'B', 2, 2, [(string) $fila => Clasificador::BAJA]);
    igual(['1-2'], Escaneos::interpretar($h, $trabajo)['pendientes'], 'grupo 1, aspecto 2 pendiente');
    $h['correcciones'] = [(string) $fila => 3];
    $i = Escaneos::interpretar($h, $trabajo);
    igual([], $i['pendientes']);
    $h['correcciones'] = [(string) $fila => -1];
    igual([], Escaneos::interpretar($h, $trabajo)['pendientes'], 'en blanco por corrección');
    $h['id_manual'] = ['lista' => 9];
    igual('3B-09', Escaneos::interpretar($h, $trabajo)['clave'], 'identificación corregida');
});

// ---------------------------------------------------------------------------------------------
echo "Cálculo de notas\n";
// Profesor: G1 todo D (4) => 10; G2 A,B,C => (1·1+2·2+1·3)/(4·4) = 8/16 => 5.
// Alumno 3A-01 (G1): G1 todo C => auto G1 7,5; G2 todo B => co G2 5.
// Alumno 3A-02 (G2): G2 todo D => auto G2 10; G1 D, (en blanco), D => co G1 (4+4)/(4+4) = 10.
$hojas = [
    hojaGuardada('p1', [$f(1, 1) => [3], $f(1, 2) => [3], $f(1, 3) => [3], $f(2, 1) => [0], $f(2, 2) => [1], $f(2, 3) => [2]], true),
    hojaGuardada('a1', [$f(1, 1) => [2], $f(1, 2) => [2], $f(1, 3) => [2], $f(2, 1) => [1], $f(2, 2) => [1], $f(2, 3) => [1]], false, 3, 'A', 1, 1),
    hojaGuardada('a2', [$f(2, 1) => [3], $f(2, 2) => [3], $f(2, 3) => [3], $f(1, 1) => [3], $f(1, 3) => [3]], false, 3, 'A', 2, 2),
];
prueba('notas parciales y final con los pesos 6-1-3', function () use ($trabajo, $hojas) {
    $r = (new Calculadora($trabajo, ['modos' => ['hetero', 'auto', 'co'], 'pesos' => ['hetero' => 6, 'auto' => 1, 'co' => 3], 'nota_max' => 10, 'decimales' => 2]))->calcular($hojas);
    cerca(10.0, $r['grupos'][1]['partes']['hetero']['nota'], 0.001, 'hetero G1');
    cerca(5.0, $r['grupos'][2]['partes']['hetero']['nota'], 0.001, 'hetero G2');
    cerca(7.5, $r['grupos'][1]['partes']['auto']['nota'], 0.001, 'auto G1');
    cerca(10.0, $r['grupos'][1]['partes']['co']['nota'], 0.001, 'co G1 (aspecto en blanco no cuenta)');
    cerca(5.0, $r['grupos'][2]['partes']['co']['nota'], 0.001, 'co G2');
    cerca(9.75, $r['grupos'][1]['final'], 0.001, 'final G1');
    cerca(5.5, $r['grupos'][2]['final'], 0.001, 'final G2');
    cerca(9.75, $r['alumnos']['3A-01']['final'], 0.001, 'el alumno recibe la nota del grupo');
});
prueba('una parte con peso 0 se muestra pero no cuenta', function () use ($trabajo, $hojas) {
    $r = (new Calculadora($trabajo, ['modos' => ['hetero', 'auto', 'co'], 'pesos' => ['hetero' => 6, 'auto' => 1, 'co' => 0], 'nota_max' => 10, 'decimales' => 2]))->calcular($hojas);
    cerca(10.0, $r['grupos'][1]['partes']['co']['nota'], 0.001, 'co se sigue calculando');
    cerca((6 * 10 + 1 * 7.5) / 7, $r['grupos'][1]['final'], 0.001, 'final G1 sin coevaluación');
});
prueba('sin hojas de profesorado la nota usa solo las partes con datos', function () use ($trabajo, $hojas) {
    $r = (new Calculadora($trabajo, ['modos' => ['hetero', 'co'], 'pesos' => ['hetero' => 6, 'co' => 3], 'nota_max' => 100, 'decimales' => 0]))->calcular(array_slice($hojas, 1));
    cerca(100.0, $r['grupos'][1]['final'], 0.001, 'solo coevaluación, sobre 100');
    afirmar($r['avisos'] !== [], 'debe avisar de que falta la hoja del profesorado');
});
prueba('varias hojas de profesorado se promedian y los duplicados se avisan', function () use ($trabajo, $hojas, $f) {
    $p2 = hojaGuardada('p2', [$f(1, 1) => [1], $f(1, 2) => [1], $f(1, 3) => [1]], true);
    $dup = $hojas[1];
    $dup['id'] = 'a1bis';
    $r = (new Calculadora($trabajo, ['modos' => ['hetero'], 'pesos' => ['hetero' => 5], 'nota_max' => 10, 'decimales' => 1]))->calcular([...$hojas, $p2, $dup]);
    cerca(7.5, $r['grupos'][1]['partes']['hetero']['nota'], 0.001, 'media de 4 y 2 = 3 => 7,5');
    afirmar((bool) array_filter($r['avisos'], fn ($a) => str_contains($a, 'varias hojas')), 'aviso de duplicado');
});
prueba('alumnado sin hoja recibe la nota de su grupo', function () use ($trabajo, $hojas) {
    $t = $trabajo;
    $t['alumnos_sin_hoja'] = [['curso' => 3, 'linea' => 'C', 'lista' => 5, 'grupo' => 2]];
    $r = (new Calculadora($t, ['modos' => ['hetero'], 'pesos' => ['hetero' => 1], 'nota_max' => 10, 'decimales' => 1]))->calcular($hojas);
    afirmar(isset($r['alumnos']['3C-05']), 'debe aparecer');
    cerca(5.0, $r['alumnos']['3C-05']['final'], 0.001);
});

// ---------------------------------------------------------------------------------------------
echo "Almacenamiento y usuarios\n";
prueba('JSON: escritura atómica y lectura', function () use ($tmp) {
    AlmacenJson::escribir("$tmp/a/b.json", ['x' => 1.0, 'ñ' => 'sí']);
    igual(['x' => 1.0, 'ñ' => 'sí'], AlmacenJson::leer("$tmp/a/b.json"));
    igual('defecto', AlmacenJson::leer("$tmp/no.json", 'defecto'));
    afirmar(AlmacenJson::idValido('20261208-101010-abcdef') && !AlmacenJson::idValido('../x'), 'validación de identificadores');
});
prueba('usuarios: alta, acceso y contraseña errónea', function () use ($tmp) {
    $u = new Usuarios("$tmp/usuarios.json");
    $u->crear('profe', 'Profe', 'ClaveSegura1', Usuarios::ROL_PROFESOR);
    afirmar($u->autenticar('profe', 'ClaveSegura1') !== null, 'debe entrar');
    afirmar($u->autenticar('profe', 'otra') === null, 'no debe entrar');
    afirmar(Usuarios::claveValida('corta') !== null, 'clave débil');
});

// ---------------------------------------------------------------------------------------------
echo "Lectura de hojas (OMR)\n";
mt_srand(11);
$marcas = [];
for ($g = 1; $g <= 6; $g++) {
    for ($a = 1; $a <= 7; $a++) {
        $marcas[$f($g, $a)] = mt_rand(0, 9) === 0 ? [] : [mt_rand(0, 3)];
    }
}
$id = ['curso' => 2, 'linea' => 1, 'lista' => 21, 'grupo' => 4];
$comprobar = function (\GdImage $gd, string $que) use ($marcas) {
    $d = (new LectorHoja())->leer(Imagen::desdeGd($gd))->datos;
    foreach ($marcas as $fila => $esperadas) {
        igual($esperadas, $d['marcas'][(string) $fila] ?? $d['marcas'][$fila] ?? [], "$que, fila $fila");
    }
    igual([3, 'B', 22, 5], [(int) $d['curso'], $d['linea'], (int) $d['lista'], (int) $d['grupo']], "$que, identificación");
    return $d;
};
prueba('hoja recta: valoraciones e identificación', function () use ($marcas, $id, $comprobar) {
    $d = $comprobar(hojaSintetica($marcas, $id), 'recta');
    afirmar($d['profesor'] === false, 'no es de profesorado');
});
prueba('hoja girada 180° y torcida 2°', function () use ($marcas, $id, $comprobar) {
    $gd = hojaSintetica($marcas, $id);
    $comprobar(imagerotate($gd, 182, imagecolorallocate($gd, 250, 250, 248)), 'girada');
});
prueba('hoja a baja resolución (100 ppp)', function () use ($marcas, $id, $comprobar) {
    $comprobar(hojaSintetica($marcas, $id, false, 100 / 25.4), '100 ppp');
});
prueba('casilla de profesorado y borrones', function () use ($marcas, $id, $f) {
    $fila = $f(1, 1);
    $borradas = [$fila => [($marcas[$fila][0] ?? 0) === 4 ? 0 : 4]];
    $d = (new LectorHoja())->leer(Imagen::desdeGd(hojaSintetica($marcas, $id, true, 6.0, $borradas)))->datos;
    afirmar($d['profesor'] === true, 'debe detectar la casilla P');
    igual($marcas[$fila], $d['marcas'][(string) $fila] ?? [], 'el borrón no debe contar');
});
prueba('una imagen sin hoja da un error comprensible', function () {
    $gd = imagecreatetruecolor(800, 1100);
    imagefill($gd, 0, 0, imagecolorallocate($gd, 255, 255, 255));
    try {
        (new LectorHoja())->leer(Imagen::desdeGd($gd));
        throw new \RuntimeException('debería fallar');
    } catch (ErrorLectura $e) {
        afirmar($e->getMessage() !== '', 'mensaje vacío');
    }
});

// ---------------------------------------------------------------------------------------------
echo "Documentos PDF\n";
prueba('plantillas genérica y adaptada', function () use ($trabajo) {
    foreach ([null, $trabajo] as $t) {
        $pdf = (new GeneradorPlantilla($t, 2))->generar();
        afirmar(str_starts_with($pdf, '%PDF-') && strlen($pdf) > 5000, 'PDF no válido');
    }
});
prueba('rúbrica imprimible e informe completo', function () use ($trabajo, $hojas) {
    $pdf = (new GeneradorRubrica($trabajo))->generar();
    afirmar(str_starts_with($pdf, '%PDF-'), 'rúbrica');
    $r = (new Calculadora($trabajo, ['modos' => ['hetero', 'auto', 'co'], 'pesos' => ['hetero' => 6, 'auto' => 1, 'co' => 3], 'nota_max' => 10, 'decimales' => 1, 'umbral' => 5]))->calcular($hojas);
    $pdf = (new GeneradorInforme($trabajo, $r, 'Centro', 'Pruebas'))->generar();
    afirmar(str_starts_with($pdf, '%PDF-') && strlen($pdf) > 10000, 'informe');
});
prueba('los marcadores de la rúbrica que coinciden se separan', function () {
    $r = DibujoRubrica::separar([['hetero', 50.0], ['personal', 50.0], ['co', 80.0]], 2.9);
    $x = array_column($r, 1, 0);
    cerca(2.9, abs($x['personal'] - $x['hetero']), 0.001);
    cerca(80.0, $x['co'], 0.001);
});

AlmacenJson::borrarCarpeta($tmp);
echo "\n" . ($fallos === 0 ? "Todas las pruebas superadas ($total)." : "$fallos de $total pruebas fallidas.") . "\n";
exit($fallos === 0 ? 0 : 1);
