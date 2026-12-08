<?php
declare(strict_types=1);

/**
 * @file Acceso.php
 * @brief Inicio y cierre de sesión, y datos de la propia cuenta.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Nucleo\LimiteAccesos;
use EvaluadorRubricas\Nucleo\Sesion;

/**
 * @brief Entrada con usuario y contraseña, salida y cambio de contraseña.
 */
final class Acceso extends Base
{
    /**
     * @brief Formulario de entrada y comprobación de credenciales.
     */
    public function entrar(): void
    {
        if (Sesion::usuario() !== null) {
            $this->redirigir(url());
        }
        $error = '';
        $usuario = '';
        if ($this->esPost()) {
            $this->requerirPost();
            $limite = new LimiteAccesos($this->app->almacen . DIRECTORY_SEPARATOR . 'accesos.json');
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            $usuario = $this->texto('usuario');
            if ($limite->bloqueado($ip)) {
                $error = 'Demasiados intentos fallidos. Espere 15 minutos.';
            } else {
                $u = $this->app->usuarios->autenticar($usuario, (string) ($_POST['clave'] ?? ''));
                if ($u === null) {
                    $limite->registrarFallo($ip);
                    $error = 'Usuario o contraseña incorrectos.';
                } else {
                    $limite->reiniciar($ip);
                    Sesion::entrar($u);
                    $this->redirigir(url());
                }
            }
        }
        $this->pagina('acceso/entrar', ['titulo' => 'Entrar', 'error' => $error, 'usuarioEscrito' => $usuario]);
    }

    /**
     * @brief Cierra la sesión.
     */
    public function salir(): void
    {
        $this->requerirPost();
        Sesion::cerrar();
        Sesion::iniciar();
        Sesion::mensaje('info', 'Ha cerrado la sesión.');
        $this->redirigir(url('entrar'));
    }

    /**
     * @brief Datos de la cuenta y cambio de contraseña.
     */
    public function perfil(): void
    {
        $usuario = $this->requerirUsuario();
        if ($this->esPost()) {
            $this->requerirPost();
            $actual = (string) ($_POST['actual'] ?? '');
            $nueva = (string) ($_POST['nueva'] ?? '');
            if ($this->app->usuarios->autenticar($usuario, $actual) === null) {
                Sesion::mensaje('error', 'La contraseña actual no es correcta.');
            } elseif ($nueva !== (string) ($_POST['repetida'] ?? '')) {
                Sesion::mensaje('error', 'Las contraseñas nuevas no coinciden.');
            } else {
                try {
                    $this->app->usuarios->cambiarClave($usuario, $nueva);
                    Sesion::mensaje('exito', 'Contraseña cambiada.');
                } catch (\InvalidArgumentException $e) {
                    Sesion::mensaje('error', $e->getMessage());
                }
            }
            $this->redirigir(url('perfil'));
        }
        $this->pagina('acceso/perfil', ['titulo' => 'Mi cuenta', 'datos' => $this->app->usuarios->buscar($usuario)]);
    }
}
