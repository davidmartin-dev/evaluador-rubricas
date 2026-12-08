<?php
declare(strict_types=1);

/**
 * @file Sesion.php
 * @brief Sesión del usuario: cookies seguras, token CSRF y mensajes "flash".
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Nucleo;

/**
 * @brief Envoltorio estático sobre la sesión nativa de PHP.
 */
final class Sesion
{
    /** @brief Segundos de inactividad tras los que caduca la sesión (4 horas). */
    private const CADUCIDAD_INACTIVIDAD = 4 * 3600;

    /**
     * @brief Inicia la sesión con cookie HttpOnly, SameSite=Lax y Secure en HTTPS.
     */
    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
        session_name('EvaluadorRubricas');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();

        $ahora = time();
        if (isset($_SESSION['ultimo']) && $ahora - $_SESSION['ultimo'] > self::CADUCIDAD_INACTIVIDAD) {
            self::cerrar();
            session_start();
        }
        $_SESSION['ultimo'] = $ahora;
    }

    /**
     * @brief Registra el inicio de sesión regenerando el identificador (evita la fijación de sesión).
     * @param array<string, mixed> $usuario Datos del usuario autenticado.
     */
    public static function entrar(array $usuario): void
    {
        session_regenerate_id(true);
        $_SESSION['usuario'] = $usuario['usuario'];
        $_SESSION['rol'] = $usuario['rol'];
        $_SESSION['nombre'] = $usuario['nombre'];
        unset($_SESSION['csrf']);
    }

    /**
     * @brief Cierra la sesión y borra la cookie.
     */
    public static function cerrar(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    /** @brief Usuario actual. @return string|null Nombre de usuario o null si no hay sesión. */
    public static function usuario(): ?string
    {
        return $_SESSION['usuario'] ?? null;
    }

    /** @brief Rol del usuario actual. @return string|null admin | profesor | null. */
    public static function rol(): ?string
    {
        return $_SESSION['rol'] ?? null;
    }

    /** @brief Nombre visible del usuario actual. @return string Nombre. */
    public static function nombre(): string
    {
        return (string) ($_SESSION['nombre'] ?? '');
    }

    /**
     * @brief Token CSRF de la sesión (se crea la primera vez).
     * @return string Token hexadecimal de 64 caracteres.
     */
    public static function tokenCsrf(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    /**
     * @brief Comprueba un token CSRF en tiempo constante.
     * @param string|null $token Token recibido.
     * @return bool Verdadero si coincide con el de la sesión.
     */
    public static function csrfValido(?string $token): bool
    {
        return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }

    /**
     * @brief Guarda un mensaje para mostrarlo en la siguiente página.
     * @param string $tipo  exito | aviso | error | info
     * @param string $texto Texto del mensaje.
     */
    public static function mensaje(string $tipo, string $texto): void
    {
        $_SESSION['mensajes'][] = ['tipo' => $tipo, 'texto' => $texto];
    }

    /**
     * @brief Devuelve y elimina los mensajes pendientes.
     * @return array<int, array{tipo: string, texto: string}>
     */
    public static function recogerMensajes(): array
    {
        $m = $_SESSION['mensajes'] ?? [];
        unset($_SESSION['mensajes']);
        return $m;
    }
}
