<?php
declare(strict_types=1);

/**
 * @file Informes.php
 * @brief Generación, descarga del informe PDF y liberación de espacio.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Evaluacion\Calculadora;
use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Nucleo\Sesion;
use EvaluadorRubricas\Pdf\GeneradorInforme;

/**
 * @brief Informe final de un trabajo.
 */
final class Informes extends Base
{
    /**
     * @brief Formulario de configuración (quién evalúa, pesos, nota máxima...) y generación.
     */
    public function generar(): void
    {
        $usuario = $this->requerirUsuario();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $hojas = $this->app->escaneos->hojas($usuario, $t['id']);
        if (($t['rubrica_estado'] ?? '') !== 'definitiva' || ($hojas === [] && empty($t['alumnos_sin_hoja']))) {
            Sesion::mensaje('error', 'Para generar el informe hace falta la rúbrica definitiva y al menos una hoja escaneada.');
            $this->redirigir(url('trabajos/ver', ['t' => $t['id']]));
        }
        $config = Calculadora::normalizarConfig((array) ($t['config_informe'] ?? []));
        if ($this->esPost()) {
            $this->requerirPost();
            $umbral = $this->texto('umbral');
            $config = Calculadora::normalizarConfig([
                'modos'     => array_map('strval', (array) ($_POST['modos'] ?? [])),
                'pesos'     => ['hetero' => (int) $this->texto('peso_hetero'), 'auto' => (int) $this->texto('peso_auto'), 'co' => (int) $this->texto('peso_co')],
                'nota_max'  => (int) $this->texto('nota_max', '10'),
                'decimales' => (int) $this->texto('decimales', '2'),
                'umbral'    => $umbral === '' ? null : a_decimal($umbral),
            ]);
            if (empty($_POST['modos'])) {
                Sesion::mensaje('error', 'Indique al menos quién evalúa.');
                $this->redirigir(url('informes/generar', ['t' => $t['id']]));
            }
            @set_time_limit(300);
            $resultados = (new Calculadora($t, $config))->calcular($hojas);
            $u = $this->app->usuarios->buscar($usuario);
            $pdf = (new GeneradorInforme($t, $resultados, (string) $this->app->config->get('centro'), (string) ($u['nombre'] ?? $usuario)))->generar();
            $ruta = $this->app->trabajos->rutaInforme($usuario, $t['id']);
            if (file_put_contents($ruta, $pdf, LOCK_EX) === false) {
                throw new \RuntimeException('No se pudo guardar el informe.');
            }
            $t['config_informe'] = $config;
            $t['informe'] = [
                'generado'   => date('c'),
                'firma'      => Escaneos::firma($hojas, $t),
                'config'     => $config,
                'descargado' => null,
                'tamano'     => strlen($pdf),
                'alumnos'    => $resultados['global']['alumnos'],
                'media'      => $resultados['global']['media'],
                'avisos'     => count($resultados['avisos']),
            ];
            $this->app->trabajos->guardar($usuario, $t);
            Sesion::mensaje('exito', 'Informe generado. Descárguelo para revisarlo.');
            $this->redirigir(url('trabajos/ver', ['t' => $t['id']]) . '#informe');
        }
        $vista = (new Calculadora($t, $config))->calcular($hojas);
        $this->pagina('informes/generar', [
            'titulo'  => 'Generar informe · ' . $t['titulo'],
            'trabajo' => $t,
            'config'  => $config,
            'avisos'  => $vista['avisos'],
            'global'  => $vista['global'],
        ]);
    }

    /**
     * @brief Descarga el informe y anota la primera descarga.
     */
    public function descargar(): void
    {
        $usuario = $this->requerirUsuario();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $ruta = $this->app->trabajos->rutaInforme($usuario, $t['id']);
        if (!is_file($ruta) || !is_array($t['informe'] ?? null)) {
            Sesion::mensaje('error', 'Todavía no se ha generado el informe.');
            $this->redirigir(url('trabajos/ver', ['t' => $t['id']]));
        }
        if (empty($t['informe']['descargado'])) {
            $t['informe']['descargado'] = date('c');
            $this->app->trabajos->guardar($usuario, $t);
        }
        $base = trim(substr(preg_replace('/[^a-z0-9]+/', '_', strtolower(@iconv('UTF-8', 'ASCII//TRANSLIT', $t['titulo']) ?: 'trabajo')) ?? '', 0, 50), '_');
        $nombre = 'informe_' . ($base !== '' ? $base : 'trabajo') . '.pdf';
        $this->enviar($ruta, 'application/pdf', $nombre, $this->texto('ver') !== '1', true);
    }

    /**
     * @brief Borra los escaneos originales y las imágenes para ahorrar espacio (tras descargar el informe).
     */
    public function liberar(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        if (empty($t['informe']['descargado'])) {
            Sesion::mensaje('error', 'Descargue el informe al menos una vez antes de eliminar los escaneos.');
        } else {
            $bytes = $this->app->escaneos->liberarEspacio($usuario, $t['id']);
            $t['informe']['escaneos_borrados'] = date('c');
            $this->app->trabajos->guardar($usuario, $t);
            Sesion::mensaje('exito', 'Escaneos eliminados: se han liberado ' . formato_bytes($bytes) . '. Las lecturas se conservan para poder regenerar el informe.');
        }
        $this->redirigir(url('trabajos/ver', ['t' => $t['id']]) . '#informe');
    }
}
