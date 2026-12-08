<?php
declare(strict_types=1);

/**
 * @file ErrorLectura.php
 * @brief Excepción para los errores al cargar o interpretar una hoja escaneada.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Error de lectura OMR. Su mensaje está pensado para mostrarse al profesor.
 */
final class ErrorLectura extends \RuntimeException
{
}
