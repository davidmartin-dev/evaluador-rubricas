<?php
declare(strict_types=1);

/**
 * @file Prohibido.php
 * @brief Excepción de acceso denegado (HTTP 403).
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

/**
 * @brief Acceso no permitido. Su mensaje se muestra al usuario.
 */
final class Prohibido extends \RuntimeException
{
}
