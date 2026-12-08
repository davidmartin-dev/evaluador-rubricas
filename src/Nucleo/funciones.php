<?php
declare(strict_types=1);

/**
 * @file funciones.php
 * @brief Funciones auxiliares globales usadas en controladores y plantillas.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

use EvaluadorRubricas\Nucleo\Sesion;

/**
 * @brief Escapa un texto para insertarlo en HTML de forma segura.
 * @param mixed $texto Valor a escapar (se convierte a cadena).
 * @return string Texto con las entidades HTML escapadas.
 */
function e(mixed $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * @brief Construye una URL interna de la aplicación.
 *
 * Ejemplo: url('trabajos/ver', ['t' => 'abc']) devuelve "index.php?r=trabajos/ver&t=abc".
 *
 * @param string                $ruta       Ruta de la aplicación (vacía = panel principal).
 * @param array<string, scalar> $parametros Parámetros adicionales de la consulta.
 * @return string URL relativa.
 */
function url(string $ruta = '', array $parametros = []): string
{
    $q = $ruta === '' ? [] : ['r' => $ruta];
    $q += $parametros;
    // La barra de la ruta se deja sin codificar para que las direcciones sean legibles.
    return 'index.php' . ($q ? '?' . str_replace('%2F', '/', http_build_query($q)) : '');
}

/**
 * @brief Campo oculto con el token CSRF para los formularios POST.
 * @return string Elemento HTML input hidden.
 */
function campo_csrf(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Sesion::tokenCsrf()) . '">';
}

/**
 * @brief Formatea una nota con un número fijo de decimales y coma decimal.
 * @param float|null $nota      Nota a formatear (null = cadena vacía).
 * @param int        $decimales Número de decimales (0, 1 o 2).
 * @return string Nota formateada, por ejemplo "7,25".
 */
function formato_nota(?float $nota, int $decimales = 2): string
{
    return $nota === null ? '' : number_format($nota, $decimales, ',', '.');
}

/**
 * @brief Formatea un número con coma decimal y sin ceros sobrantes.
 * @param float $n Número.
 * @return string Por ejemplo 2.50 -> "2,5".
 */
function formato_numero(float $n): string
{
    return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
}

/**
 * @brief Convierte un texto con coma o punto decimal en número.
 * @param mixed $valor   Valor recibido de un formulario ("2,5", "2.5", 3...).
 * @param float $defecto Valor devuelto si no es numérico.
 * @return float Número convertido.
 */
function a_decimal(mixed $valor, float $defecto = 0.0): float
{
    if ($valor === null || $valor === '') {
        return $defecto;
    }
    $v = str_replace(',', '.', trim((string) $valor));
    return is_numeric($v) ? (float) $v : $defecto;
}

/**
 * @brief Tamaño de fichero en formato legible.
 * @param int $bytes Tamaño en bytes.
 * @return string Por ejemplo "1,4 MB".
 */
function formato_bytes(int $bytes): string
{
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    $n = (float) $bytes;
    while ($n >= 1024 && $i < 4) {
        $n /= 1024;
        $i++;
    }
    return number_format($n, $i ? 1 : 0, ',', '.') . ' ' . $u[$i];
}

/**
 * @brief Formatea una fecha ISO 8601 como "dd/mm/aaaa hh:mm".
 * @param string|null $iso Fecha en formato ISO (o null).
 * @return string Fecha legible o cadena vacía.
 */
function formato_fecha(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return '';
    }
    $t = strtotime($iso);
    return $t === false ? '' : date('d/m/Y H:i', $t);
}

/**
 * @brief Convierte valores de php.ini como "8M" a bytes.
 * @param string $valor Valor de configuración de PHP.
 * @return int Número de bytes.
 */
function ini_a_bytes(string $valor): int
{
    $valor = trim($valor);
    if ($valor === '') {
        return 0;
    }
    $n = (int) $valor;
    return match (strtoupper(substr($valor, -1))) {
        'G' => $n * 1024 ** 3,
        'M' => $n * 1024 ** 2,
        'K' => $n * 1024,
        default => $n,
    };
}

/**
 * @brief Tamaño total de una carpeta (recursivo).
 * @param string $ruta Carpeta.
 * @return int Bytes ocupados (0 si no existe).
 */
function tamano_carpeta(string $ruta): int
{
    if (!is_dir($ruta)) {
        return 0;
    }
    $total = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ruta, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $total += $f->getSize();
        }
    }
    return $total;
}
