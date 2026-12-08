<?php
declare(strict_types=1);

/**
 * @file Instalacion.php
 * @brief Asistente de instalación: verificación de requisitos y primer administrador.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Modelo\Usuarios;
use EvaluadorRubricas\Nucleo\Config;
use EvaluadorRubricas\Nucleo\Sesion;
use EvaluadorRubricas\Servicio\Diagnostico;

/**
 * @brief Solo funciona mientras la aplicación no está instalada.
 */
final class Instalacion extends Base
{
    /**
     * @brief Muestra el diagnóstico y crea el administrador inicial.
     */
    public function instalar(): void
    {
        if ($this->app->config->instalada()) {
            $this->redirigir(url('entrar'));
        }
        $diagnostico = (new Diagnostico($this->app))->comprobar();
        $errores = [];
        $datos = ['usuario' => 'admin', 'nombre' => 'Administración', 'centro' => ''];
        if ($this->esPost()) {
            $this->requerirPost();
            $datos = [
                'usuario' => Usuarios::normalizar($this->texto('usuario')),
                'nombre'  => $this->texto('nombre'),
                'centro'  => $this->texto('centro'),
            ];
            $clave = (string) ($_POST['clave'] ?? '');
            if ($clave !== (string) ($_POST['repetida'] ?? '')) {
                $errores[] = 'Las contraseñas no coinciden.';
            }
            if (!Diagnostico::sinErroresGraves($diagnostico)) {
                $errores[] = 'Corrija primero los requisitos marcados en rojo.';
            }
            if ($errores === []) {
                try {
                    $this->app->usuarios->crear($datos['usuario'], $datos['nombre'], $clave, Usuarios::ROL_ADMIN);
                    $this->app->config->guardar(['centro' => mb_substr($datos['centro'], 0, 120), 'instalado' => date('c')]);
                    Sesion::mensaje('exito', 'Instalación completada. Ya puede entrar con el usuario «' . $datos['usuario'] . '».');
                    $this->redirigir(url('entrar'));
                } catch (\InvalidArgumentException $e) {
                    $errores[] = $e->getMessage();
                }
            }
        }
        $this->pagina('instalacion', [
            'titulo' => 'Instalación', 'diagnostico' => $diagnostico, 'errores' => $errores,
            'datos' => $datos, 'version' => Config::VERSION,
        ]);
    }
}
