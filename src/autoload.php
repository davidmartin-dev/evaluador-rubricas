<?php
declare(strict_types=1);

/**
 * @file autoload.php
 * @brief Cargador automático de clases (PSR-4 simplificado), sin Composer.
 *
 * Traduce el espacio de nombres @c EvaluadorRubricas\ a la carpeta src/:
 * @c EvaluadorRubricas\Omr\LectorHoja  ->  src/Omr/LectorHoja.php
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */
spl_autoload_register(static function (string $clase): void {
    $prefijo = 'EvaluadorRubricas\\';
    if (strncmp($clase, $prefijo, strlen($prefijo)) !== 0) {
        return;
    }
    $relativa = str_replace('\\', DIRECTORY_SEPARATOR, substr($clase, strlen($prefijo)));
    $fichero = __DIR__ . DIRECTORY_SEPARATOR . $relativa . '.php';
    if (is_file($fichero)) {
        require $fichero;
    }
});
