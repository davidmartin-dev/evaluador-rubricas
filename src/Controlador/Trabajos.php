<?php
declare(strict_types=1);

/**
 * @file Trabajos.php
 * @brief Panel principal y gestión de los trabajos de evaluación.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Modelo\Trabajos as ModeloTrabajos;
use EvaluadorRubricas\Nucleo\Sesion;

/**
 * @brief Panel con los trabajos del profesor, alta, ficha, edición y borrado.
 */
final class Trabajos extends Base
{
    /**
     * @brief Panel principal: trabajos con su estado y datos de interés.
     */
    public function panel(): void
    {
        $usuario = $this->requerirUsuario();
        $filas = [];
        foreach ($this->app->trabajos->listar($usuario) as $t) {
            $hojas = $this->app->escaneos->hojas($usuario, $t['id']);
            $filas[] = [
                'trabajo' => $t,
                'estado'  => ModeloTrabajos::estado($t, Escaneos::firma($hojas, $t)),
                'resumen' => Escaneos::resumen($hojas, $t),
            ];
        }
        $cuota = (int) $this->app->config->get('cuota_mb');
        $this->pagina('trabajos/panel', [
            'titulo'  => 'Mis trabajos',
            'filas'   => $filas,
            'espacio' => $this->app->trabajos->espacioUsuario($usuario),
            'cuota'   => $cuota,
        ]);
    }

    /**
     * @brief Alta de un trabajo: título, descripción y número de grupos.
     */
    public function nuevo(): void
    {
        $usuario = $this->requerirUsuario();
        $datos = ['titulo' => '', 'descripcion' => '', 'grupos' => ModeloTrabajos::GRUPOS_DEFECTO];
        $error = '';
        if ($this->esPost()) {
            $this->requerirPost();
            $datos = ['titulo' => $this->texto('titulo'), 'descripcion' => $this->texto('descripcion'), 'grupos' => (int) $this->texto('grupos', '6')];
            try {
                if ($datos['grupos'] < ModeloTrabajos::MIN_GRUPOS || $datos['grupos'] > ModeloTrabajos::MAX_GRUPOS) {
                    throw new \InvalidArgumentException('El número de grupos debe estar entre 1 y 12.');
                }
                $t = $this->app->trabajos->crear($usuario, $datos['titulo'], $datos['descripcion'], $datos['grupos']);
                Sesion::mensaje('exito', 'Trabajo creado. Ahora diseñe la rúbrica.');
                $this->redirigir(url('rubricas/editor', ['t' => $t['id']]));
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        $this->pagina('trabajos/formulario', ['titulo' => 'Nuevo trabajo', 'datos' => $datos, 'error' => $error, 'trabajo' => null]);
    }

    /**
     * @brief Edición del título, la descripción y el número de grupos.
     */
    public function editar(): void
    {
        $usuario = $this->requerirUsuario();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $datos = ['titulo' => $t['titulo'], 'descripcion' => $t['descripcion'], 'grupos' => $t['grupos']];
        $error = '';
        if ($this->esPost()) {
            $this->requerirPost();
            $datos = ['titulo' => mb_substr($this->texto('titulo'), 0, 120), 'descripcion' => mb_substr($this->texto('descripcion'), 0, 2000),
                      'grupos' => (int) $this->texto('grupos', '6')];
            if ($datos['titulo'] === '') {
                $error = 'El título es obligatorio.';
            } elseif ($datos['grupos'] < ModeloTrabajos::MIN_GRUPOS || $datos['grupos'] > ModeloTrabajos::MAX_GRUPOS) {
                $error = 'El número de grupos debe estar entre 1 y 12.';
            } else {
                $this->app->trabajos->guardar($usuario, array_merge($t, $datos));
                Sesion::mensaje('exito', 'Datos del trabajo guardados.');
                $this->redirigir(url('trabajos/ver', ['t' => $t['id']]));
            }
        }
        $this->pagina('trabajos/formulario', ['titulo' => 'Editar trabajo', 'datos' => $datos, 'error' => $error, 'trabajo' => $t]);
    }

    /**
     * @brief Ficha del trabajo: datos, rúbrica, escaneos e informe.
     */
    public function ver(): void
    {
        $usuario = $this->requerirUsuario();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $hojas = $this->app->escaneos->hojas($usuario, $t['id']);
        $firma = Escaneos::firma($hojas, $t);
        $interpretadas = [];
        foreach ($hojas as $h) {
            $interpretadas[$h['id']] = Escaneos::interpretar($h, $t);
        }
        // Hojas repetidas del mismo alumno (se usa la última).
        $vistas = [];
        $repetidas = [];
        foreach ($hojas as $h) {
            $c = $interpretadas[$h['id']]['clave'];
            if ($c !== null && !$interpretadas[$h['id']]['ignorada']) {
                if (isset($vistas[$c])) {
                    $repetidas[$vistas[$c]] = true;
                }
                $vistas[$c] = $h['id'];
            }
        }
        $informe = $t['informe'] ?? null;
        $rutaInforme = $this->app->trabajos->rutaInforme($usuario, $t['id']);
        $this->pagina('trabajos/ver', [
            'titulo'        => $t['titulo'],
            'trabajo'       => $t,
            'estado'        => ModeloTrabajos::estado($t, $firma),
            'documentos'    => $this->app->escaneos->documentos($usuario, $t['id']),
            'hojas'         => $hojas,
            'interpretadas' => $interpretadas,
            'repetidas'     => $repetidas,
            'resumen'       => Escaneos::resumen($hojas, $t),
            'informe'       => $informe,
            'hayInforme'    => is_array($informe) && is_file($rutaInforme),
            'informeAlDia'  => is_array($informe) && ($informe['firma'] ?? '') === $firma,
            'maxSubida'     => $this->maxSubida(),
            'espacio'       => tamano_carpeta($this->app->trabajos->dir($usuario, $t['id'])),
        ]);
    }

    /**
     * @brief Borra un trabajo con todos sus datos.
     */
    public function borrar(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $this->app->trabajos->borrar($usuario, $t['id']);
        Sesion::mensaje('exito', 'Trabajo «' . $t['titulo'] . '» eliminado.');
        $this->redirigir(url());
    }

    /**
     * @brief Tamaño máximo de cada fichero subido (el menor de PHP y la configuración).
     * @return int Bytes.
     */
    private function maxSubida(): int
    {
        return (int) min(
            ini_a_bytes((string) ini_get('upload_max_filesize')) ?: PHP_INT_MAX,
            ini_a_bytes((string) ini_get('post_max_size')) ?: PHP_INT_MAX,
            (int) $this->app->config->get('tam_max_mb') * 1024 * 1024
        );
    }
}
