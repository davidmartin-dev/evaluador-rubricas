<?php
declare(strict_types=1);

/**
 * @file Base.php
 * @brief Utilidades comunes de todos los controladores.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Modelo\Trabajos;
use EvaluadorRubricas\Modelo\Usuarios;
use EvaluadorRubricas\Nucleo\Aplicacion;
use EvaluadorRubricas\Nucleo\Sesion;

/**
 * @brief Clase base: control de acceso, CSRF, respuestas HTML/JSON/ficheros.
 */
abstract class Base
{
    /**
     * @brief Constructor.
     * @param Aplicacion $app Servicios de la aplicación.
     */
    public function __construct(protected readonly Aplicacion $app)
    {
    }

    /**
     * @brief Exige sesión iniciada.
     * @return string Usuario actual.
     * @throws Redireccion A la página de entrada si no hay sesión.
     */
    protected function requerirUsuario(): string
    {
        $u = Sesion::usuario();
        if ($u === null || $this->app->usuarios->buscar($u) === null) {
            if ($this->esAjax()) {
                $this->json(['ok' => false, 'error' => 'La sesión ha caducado. Vuelva a entrar.'], 401);
            }
            throw new Redireccion(url('entrar'));
        }
        return $u;
    }

    /**
     * @brief Exige perfil de administrador.
     * @return string Usuario actual.
     * @throws Prohibido Si no es administrador.
     */
    protected function requerirAdmin(): string
    {
        $u = $this->requerirUsuario();
        if (Sesion::rol() !== Usuarios::ROL_ADMIN) {
            throw new Prohibido('Esta sección es solo para administradores.');
        }
        return $u;
    }

    /** @brief Indica si la petición es POST. @return bool */
    protected function esPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    /** @brief Indica si la petición viene de fetch() (cabecera X-Requested-With: fetch). @return bool */
    protected function esAjax(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    }

    /**
     * @brief Exige POST con token CSRF válido (toda acción que cambia datos).
     * @throws Prohibido   Si no es POST.
     * @throws Redireccion Si el token no es válido (formularios normales).
     */
    protected function requerirPost(): void
    {
        if (!$this->esPost()) {
            throw new Prohibido('Esta acción solo admite envíos de formulario.');
        }
        $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Sesion::csrfValido(is_string($token) ? $token : null)) {
            if ($this->esAjax()) {
                $this->json(['ok' => false, 'error' => 'El formulario ha caducado. Recargue la página.'], 400);
            }
            Sesion::mensaje('error', 'El formulario ha caducado. Inténtelo de nuevo.');
            throw new Redireccion(url());
        }
    }

    /**
     * @brief Lee un texto de POST o GET.
     * @param string $clave   Nombre del campo.
     * @param string $defecto Valor si no existe.
     * @return string Texto sin espacios alrededor.
     */
    protected function texto(string $clave, string $defecto = ''): string
    {
        $v = $_POST[$clave] ?? $_GET[$clave] ?? $defecto;
        return is_string($v) ? trim($v) : $defecto;
    }

    /**
     * @brief Redirige a otra página.
     * @param string $destino URL.
     * @throws Redireccion Siempre.
     */
    protected function redirigir(string $destino): never
    {
        throw new Redireccion($destino);
    }

    /**
     * @brief Pinta una página con el diseño común.
     * @param string               $plantilla Plantilla.
     * @param array<string, mixed> $datos     Variables.
     */
    protected function pagina(string $plantilla, array $datos = []): void
    {
        echo $this->app->vista->pagina($plantilla, $datos + [
            'usuario'  => Sesion::usuario(),
            'nombre'   => Sesion::nombre(),
            'esAdmin'  => Sesion::rol() === Usuarios::ROL_ADMIN,
            'mensajes' => Sesion::recogerMensajes(),
            'centro'   => (string) $this->app->config->get('centro'),
            'pendientesModelos' => Sesion::rol() === Usuarios::ROL_ADMIN ? count($this->app->modelos->propuestas()) : 0,
        ]);
    }

    /**
     * @brief Responde con JSON y termina.
     * @param array<string, mixed> $datos  Datos.
     * @param int                  $codigo Código HTTP.
     */
    protected function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * @brief Envía un fichero o contenido binario y termina.
     * @param string $contenido Contenido (o ruta si $esRuta).
     * @param string $tipo      Tipo MIME.
     * @param string $nombre    Nombre de descarga.
     * @param bool   $adjunto   Descargar (true) o mostrar en el navegador (false).
     * @param bool   $esRuta    $contenido es una ruta de fichero.
     */
    protected function enviar(string $contenido, string $tipo, string $nombre, bool $adjunto = true, bool $esRuta = false): never
    {
        $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '_', $nombre) ?: 'fichero';
        header('Content-Type: ' . $tipo);
        header('Content-Disposition: ' . ($adjunto ? 'attachment' : 'inline') . '; filename="' . $nombre . '"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . ($esRuta ? (string) filesize($contenido) : (string) strlen($contenido)));
        $esRuta ? readfile($contenido) : print($contenido);
        exit;
    }

    /**
     * @brief Carga un trabajo del usuario actual o redirige al panel.
     * @param string $usuario Usuario.
     * @param string $id      Identificador del trabajo.
     * @return array<string, mixed> Trabajo.
     */
    protected function trabajoDe(string $usuario, string $id): array
    {
        $t = $this->app->trabajos->obtener($usuario, $id);
        if ($t === null) {
            if ($this->esAjax()) {
                $this->json(['ok' => false, 'error' => 'El trabajo no existe.'], 404);
            }
            Sesion::mensaje('error', 'El trabajo no existe.');
            $this->redirigir(url());
        }
        return $t;
    }

    /**
     * @brief Firma actual de las lecturas de un trabajo.
     * @param string               $usuario Usuario.
     * @param array<string, mixed> $t       Trabajo.
     * @return string Firma.
     */
    protected function firma(string $usuario, array $t): string
    {
        return Escaneos::firma($this->app->escaneos->hojas($usuario, $t['id']), $t);
    }

    /**
     * @brief Estado del trabajo (diseno | cargando | finalizado).
     * @param string               $usuario Usuario.
     * @param array<string, mixed> $t       Trabajo.
     * @return string Estado.
     */
    protected function estado(string $usuario, array $t): string
    {
        return Trabajos::estado($t, $this->firma($usuario, $t));
    }
}
