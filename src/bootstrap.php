<?php
declare(strict_types=1);

/**
 * @file bootstrap.php
 * @brief Arranque común de la aplicación web, las herramientas y las pruebas.
 *
 * Comprueba la versión de PHP, registra la autocarga de clases, carga la
 * configuración local opcional (config.local.php) y define las constantes
 * globales:
 *  - @c ER_RAIZ    carpeta raíz de la aplicación.
 *  - @c ER_ALMACEN carpeta de datos (por defecto, storage/).
 *  - @c ER_DEPURAR muestra los errores en pantalla (solo desarrollo).
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0 (Reconocimiento - Compartir igual)
 */

if (PHP_VERSION_ID < 80300) {
    http_response_code(500);
    exit('El Evaluador de Rúbricas necesita PHP 8.3 o superior (versión actual: ' . PHP_VERSION . ').');
}

/** @brief Carpeta raíz de la aplicación (la que contiene src/, public/...). */
define('ER_RAIZ', dirname(__DIR__));

require __DIR__ . '/autoload.php';
require __DIR__ . '/Nucleo/funciones.php';

/*
 * Configuración local opcional, por ejemplo para guardar los datos fuera de la aplicación:
 *   config.local.php  ->  <?php return ['almacen' => 'D:/datos/evaluador'];
 */
$local = is_file(ER_RAIZ . '/config.local.php') ? (array) require ER_RAIZ . '/config.local.php' : [];

/** @brief Carpeta donde se guardan todos los datos (JSON, escaneos, informes). */
define('ER_ALMACEN', rtrim((string) ($local['almacen'] ?? ER_RAIZ . DIRECTORY_SEPARATOR . 'storage'), '/\\'));
/** @brief Si es verdadero se muestran los errores de PHP en pantalla. */
define('ER_DEPURAR', (bool) ($local['depurar'] ?? false));

date_default_timezone_set((string) ($local['zona_horaria'] ?? 'Europe/Madrid'));
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', ER_DEPURAR ? '1' : '0');
ini_set('log_errors', '1');
unset($local);
