<?php
/**
 * @file public/index.php
 * @brief Punto de entrada único (front controller) de la aplicación web.
 *
 * Esta carpeta "public" es la ÚNICA que debe ser accesible desde el navegador.
 * Todas las peticiones pasan por aquí con el formato index.php?r=ruta.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

(new EvaluadorRubricas\Nucleo\Aplicacion(ER_ALMACEN, ER_RAIZ . '/plantillas'))->ejecutar();
