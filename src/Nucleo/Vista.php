<?php
declare(strict_types=1);

/**
 * @file Vista.php
 * @brief Motor de plantillas mínimo en PHP puro.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Nucleo;

/**
 * @brief Pinta plantillas PHP de la carpeta plantillas/.
 *
 * Toda variable que se imprime en las plantillas debe pasar por e()
 * (htmlspecialchars) para evitar inyecciones de HTML/JavaScript.
 */
final class Vista
{
    /**
     * @brief Constructor.
     * @param string $dirPlantillas Carpeta de las plantillas.
     */
    public function __construct(private readonly string $dirPlantillas)
    {
    }

    /**
     * @brief Genera una página completa (plantilla + diseño común).
     * @param string               $plantilla Nombre relativo sin extensión (p. ej. "trabajos/panel").
     * @param array<string, mixed> $datos     Variables disponibles en la plantilla.
     * @return string HTML.
     */
    public function pagina(string $plantilla, array $datos = []): string
    {
        $contenido = $this->parcial($plantilla, $datos);
        return $this->parcial('diseno', $datos + ['contenido' => $contenido]);
    }

    /**
     * @brief Genera un fragmento de HTML a partir de una plantilla.
     * @param string               $plantilla Nombre relativo sin extensión.
     * @param array<string, mixed> $datos     Variables disponibles en la plantilla.
     * @return string HTML.
     * @throws \RuntimeException Si la plantilla no existe.
     */
    public function parcial(string $plantilla, array $datos = []): string
    {
        $__fichero = $this->dirPlantillas . DIRECTORY_SEPARATOR . $plantilla . '.php';
        if (!is_file($__fichero)) {
            throw new \RuntimeException("No existe la plantilla $plantilla");
        }
        $__datos = $datos;
        unset($plantilla, $datos);
        extract($__datos, EXTR_SKIP);
        unset($__datos);
        ob_start();
        try {
            require $__fichero;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
