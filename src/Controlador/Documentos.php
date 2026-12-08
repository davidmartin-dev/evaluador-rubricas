<?php
declare(strict_types=1);

/**
 * @file Documentos.php
 * @brief Descarga de la plantilla de respuestas (genérica o adaptada) y de la rúbrica imprimible.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Nucleo\Sesion;
use EvaluadorRubricas\Pdf\GeneradorPlantilla;
use EvaluadorRubricas\Pdf\GeneradorRubrica;

/**
 * @brief PDF imprimibles.
 */
final class Documentos extends Base
{
    /**
     * @brief Plantilla de respuestas: genérica (sin t) o adaptada al trabajo t.
     *
     * Parámetro opcional @c copias (1..60) para imprimir varias páginas iguales.
     */
    public function plantilla(): void
    {
        $usuario = $this->requerirUsuario();
        $copias = max(1, min(60, (int) $this->texto('copias', '1')));
        $id = $this->texto('t');
        if ($id === '') {
            $this->enviar((new GeneradorPlantilla(null, $copias))->generar(), 'application/pdf', 'plantilla_respuestas_generica.pdf', false);
        }
        $t = $this->trabajoDe($usuario, $id);
        if (($t['rubrica_estado'] ?? '') !== 'definitiva') {
            Sesion::mensaje('error', 'La plantilla adaptada está disponible cuando la rúbrica es definitiva.');
            $this->redirigir(url('trabajos/ver', ['t' => $t['id']]));
        }
        $this->enviar((new GeneradorPlantilla($t, $copias))->generar(), 'application/pdf', 'plantilla_' . $t['id'] . '.pdf', false);
    }

    /**
     * @brief Rúbrica del trabajo en PDF apaisado.
     */
    public function rubrica(): void
    {
        $usuario = $this->requerirUsuario();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $this->enviar((new GeneradorRubrica($t, (string) $this->app->config->get('centro')))->generar(), 'application/pdf', 'rubrica_' . $t['id'] . '.pdf', false);
    }
}
