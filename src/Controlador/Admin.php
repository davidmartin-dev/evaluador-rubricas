<?php
declare(strict_types=1);

/**
 * @file Admin.php
 * @brief Administración: usuarios, rúbricas modelo, configuración y diagnóstico.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Modelo\Rubrica;
use EvaluadorRubricas\Modelo\Usuarios;
use EvaluadorRubricas\Nucleo\Sesion;
use EvaluadorRubricas\Servicio\Diagnostico;

/**
 * @brief Secciones visibles solo para el perfil administrador.
 */
final class Admin extends Base
{
    /**
     * @brief Listado de usuarios con estadísticas de uso.
     *
     * Para cada usuario: perfil, número de trabajos, hojas escaneadas
     * cargadas, espacio consumido, número de accesos y último acceso.
     */
    public function usuarios(): void
    {
        $this->requerirAdmin();
        $filas = [];
        $totales = ['trabajos' => 0, 'hojas' => 0, 'espacio' => 0, 'accesos' => 0];
        foreach ($this->app->usuarios->todos() as $u) {
            $dir = $this->app->trabajos->dirUsuario($u['usuario']);
            $trabajos = count(glob($dir . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'trabajo.json') ?: []);
            $hojas = count(glob($dir . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'hojas' . DIRECTORY_SEPARATOR . '*.json') ?: []);
            $espacio = $this->app->trabajos->espacioUsuario($u['usuario']);
            $filas[] = $u + ['trabajos' => $trabajos, 'hojas' => $hojas, 'espacio' => $espacio];
            $totales['trabajos'] += $trabajos;
            $totales['hojas'] += $hojas;
            $totales['espacio'] += $espacio;
            $totales['accesos'] += (int) ($u['accesos'] ?? 0);
        }
        $this->pagina('admin/usuarios', ['titulo' => 'Usuarios', 'filas' => $filas, 'totales' => $totales, 'actual' => Sesion::usuario()]);
    }

    /**
     * @brief Alta de un usuario.
     */
    public function crearUsuario(): void
    {
        $this->requerirAdmin();
        $this->requerirPost();
        try {
            if ((string) ($_POST['clave'] ?? '') !== (string) ($_POST['repetida'] ?? '')) {
                throw new \InvalidArgumentException('Las contraseñas no coinciden.');
            }
            $this->app->usuarios->crear($this->texto('usuario'), $this->texto('nombre'), (string) ($_POST['clave'] ?? ''), $this->texto('rol'));
            Sesion::mensaje('exito', 'Usuario creado.');
        } catch (\InvalidArgumentException $e) {
            Sesion::mensaje('error', $e->getMessage());
        }
        $this->redirigir(url('admin/usuarios'));
    }

    /**
     * @brief Cambio de nombre, perfil y (opcionalmente) contraseña de un usuario.
     */
    public function editarUsuario(): void
    {
        $this->requerirAdmin();
        $this->requerirPost();
        $usuario = Usuarios::normalizar($this->texto('usuario'));
        try {
            if ($usuario === Sesion::usuario() && $this->texto('rol') !== Usuarios::ROL_ADMIN) {
                throw new \InvalidArgumentException('No puede quitarse a sí mismo el perfil de administrador.');
            }
            $this->app->usuarios->cambiarDatos($usuario, $this->texto('nombre'), $this->texto('rol'));
            $clave = (string) ($_POST['clave'] ?? '');
            if ($clave !== '') {
                $this->app->usuarios->cambiarClave($usuario, $clave);
            }
            Sesion::mensaje('exito', 'Datos del usuario guardados.');
        } catch (\InvalidArgumentException $e) {
            Sesion::mensaje('error', $e->getMessage());
        }
        $this->redirigir(url('admin/usuarios'));
    }

    /**
     * @brief Baja de un usuario y borrado de todos sus trabajos.
     */
    public function borrarUsuario(): void
    {
        $this->requerirAdmin();
        $this->requerirPost();
        $usuario = Usuarios::normalizar($this->texto('usuario'));
        try {
            if ($usuario === Sesion::usuario()) {
                throw new \InvalidArgumentException('No puede eliminar su propia cuenta.');
            }
            if ($this->app->usuarios->buscar($usuario) === null) {
                throw new \InvalidArgumentException('El usuario no existe.');
            }
            $this->app->usuarios->eliminar($usuario);
            $this->app->trabajos->borrarUsuario($usuario);
            Sesion::mensaje('exito', 'Usuario y datos eliminados.');
        } catch (\InvalidArgumentException $e) {
            Sesion::mensaje('error', $e->getMessage());
        }
        $this->redirigir(url('admin/usuarios'));
    }

    /**
     * @brief Propuestas de modelos pendientes y modelos importables.
     */
    public function modelos(): void
    {
        $this->requerirAdmin();
        $this->pagina('admin/modelos', [
            'titulo'      => 'Rúbricas modelo',
            'propuestas'  => $this->app->modelos->propuestas(),
            'importables' => $this->app->modelos->importables(),
        ]);
    }

    /**
     * @brief Vista previa de un modelo o propuesta.
     */
    public function verModelo(): void
    {
        $this->requerirAdmin();
        $m = $this->app->modelos->obtener($this->texto('origen'), $this->texto('id'));
        if ($m === null) {
            Sesion::mensaje('error', 'El modelo no existe.');
            $this->redirigir(url('admin/modelos'));
        }
        $this->pagina('admin/modelo', ['titulo' => 'Modelo: ' . $m['rubrica']['titulo'], 'modelo' => $m,
            'errores' => Rubrica::errores($m['rubrica'])]);
    }

    /**
     * @brief Aprueba una propuesta (opcionalmente cambiando su título y nivel educativo).
     */
    public function aprobarModelo(): void
    {
        $admin = $this->requerirAdmin();
        $this->requerirPost();
        $m = $this->app->modelos->obtener('propuesta', $this->texto('id'));
        if ($m === null) {
            Sesion::mensaje('error', 'La propuesta no existe.');
            $this->redirigir(url('admin/modelos'));
        }
        $r = $m['rubrica'];
        if ($this->texto('titulo') !== '') {
            $r['titulo'] = mb_substr($this->texto('titulo'), 0, 120);
        }
        if (in_array($this->texto('nivel_educativo'), Rubrica::NIVELES_EDUCATIVOS, true)) {
            $r['nivel_educativo'] = $this->texto('nivel_educativo');
        }
        $errores = Rubrica::errores($r);
        if ($errores !== []) {
            Sesion::mensaje('error', 'No se puede aprobar: ' . implode(' ', $errores));
            $this->redirigir(url('admin/modelo-ver', ['origen' => 'propuesta', 'id' => $m['id']]));
        }
        $this->app->modelos->aprobar($m['id'], $admin, $r);
        Sesion::mensaje('exito', 'Modelo aprobado: ya puede importarse al crear rúbricas.');
        $this->redirigir(url('admin/modelos'));
    }

    /**
     * @brief Rechaza una propuesta o retira un modelo aprobado.
     */
    public function eliminarModelo(): void
    {
        $this->requerirAdmin();
        $this->requerirPost();
        $this->app->modelos->eliminar($this->texto('origen'), $this->texto('id'));
        Sesion::mensaje('exito', $this->texto('origen') === 'propuesta' ? 'Propuesta rechazada.' : 'Modelo retirado.');
        $this->redirigir(url('admin/modelos'));
    }

    /**
     * @brief Configuración general (centro, motor de imagen, rutas, umbrales, límites).
     */
    public function configuracion(): void
    {
        $this->requerirAdmin();
        $c = $this->app->config;
        if ($this->esPost()) {
            $this->requerirPost();
            $motor = $this->texto('motor_imagen');
            $marca = max(0.15, min(0.9, a_decimal($this->texto('umbral_marca'), 0.45)));
            $duda = max(0.05, min($marca - 0.05, a_decimal($this->texto('umbral_duda'), 0.20)));
            $rutas = [];
            foreach (['ruta_imagemagick', 'ruta_graphicsmagick', 'ruta_pdftoppm'] as $campo) {
                $ruta = $this->texto($campo);
                if ($ruta !== '' && !is_file($ruta)) {
                    Sesion::mensaje('aviso', "La ruta «$ruta» no existe: se ignora.");
                    $ruta = '';
                }
                $rutas[$campo] = $ruta;
            }
            $c->guardar($rutas + [
                'centro'       => mb_substr($this->texto('centro'), 0, 120),
                'motor_imagen' => in_array($motor, ['auto', 'imagemagick', 'graphicsmagick', 'gd'], true) ? $motor : 'auto',
                'umbral_marca' => round($marca, 2),
                'umbral_duda'  => round($duda, 2),
                'tam_max_mb'   => max(1, min(500, (int) $this->texto('tam_max_mb', '40'))),
                'cuota_mb'     => max(0, (int) $this->texto('cuota_mb', '0')),
            ]);
            Sesion::mensaje('exito', 'Configuración guardada. Los umbrales nuevos se aplican a las hojas que se lean a partir de ahora (o pulse «Reinterpretar lecturas» en cada trabajo).');
            $this->redirigir(url('admin/configuracion'));
        }
        $this->pagina('admin/configuracion', ['titulo' => 'Configuración', 'config' => $c->todo()]);
    }

    /**
     * @brief Verificación de requisitos y herramientas.
     */
    public function diagnostico(): void
    {
        $this->requerirAdmin();
        $this->pagina('admin/diagnostico', ['titulo' => 'Diagnóstico', 'diagnostico' => (new Diagnostico($this->app))->comprobar()]);
    }
}
