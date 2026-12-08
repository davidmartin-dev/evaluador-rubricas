<?php
declare(strict_types=1);

/**
 * @file Redireccion.php
 * @brief Excepción que provoca una redirección HTTP.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

/**
 * @brief Interrumpe el controlador y redirige (la convierte Aplicacion en un Location).
 */
final class Redireccion extends \RuntimeException
{
    /**
     * @brief Constructor.
     * @param string $destino URL de destino.
     */
    public function __construct(public readonly string $destino)
    {
        parent::__construct('Redirección a ' . $destino);
    }
}
