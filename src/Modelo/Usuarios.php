<?php
declare(strict_types=1);

/**
 * @file Usuarios.php
 * @brief Cuentas de usuario (storage/usuarios.json).
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Modelo;

use EvaluadorRubricas\Nucleo\AlmacenJson;

/**
 * @brief Gestión de usuarios: alta, baja, cambio de datos y autenticación.
 *
 * Cada usuario tiene nombre de usuario, nombre visible, rol (admin | profesor),
 * contraseña cifrada con password_hash(), fecha de alta, último acceso y
 * número de accesos. Cada profesor tiene su propio espacio de trabajo en
 * storage/datos/<usuario>/.
 */
final class Usuarios
{
    public const ROL_ADMIN = 'admin';       ///< Perfil administrador.
    public const ROL_PROFESOR = 'profesor'; ///< Perfil profesor.
    public const MIN_CLAVE = 8;             ///< Longitud mínima de la contraseña.

    /**
     * @brief Constructor.
     * @param string $fichero Ruta de usuarios.json.
     */
    public function __construct(private readonly string $fichero)
    {
    }

    /**
     * @brief Todos los usuarios ordenados por nombre de usuario.
     * @return array<string, array<string, mixed>>
     */
    public function todos(): array
    {
        $u = (array) AlmacenJson::leer($this->fichero, []);
        ksort($u);
        return $u;
    }

    /**
     * @brief Busca un usuario.
     * @param string $usuario Nombre de usuario (no distingue mayúsculas).
     * @return array<string, mixed>|null Datos o null si no existe.
     */
    public function buscar(string $usuario): ?array
    {
        return $this->todos()[self::normalizar($usuario)] ?? null;
    }

    /**
     * @brief Normaliza un nombre de usuario (minúsculas y sin espacios alrededor).
     * @param string $usuario Nombre escrito.
     * @return string Nombre normalizado.
     */
    public static function normalizar(string $usuario): string
    {
        return strtolower(trim($usuario));
    }

    /**
     * @brief Comprueba el formato: 3-32 caracteres, minúsculas, números, punto, guion y guion bajo.
     * @param string $usuario Nombre normalizado.
     * @return bool Verdadero si es válido.
     */
    public static function nombreValido(string $usuario): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/', $usuario);
    }

    /**
     * @brief Comprueba la robustez de una contraseña.
     * @param string $clave Contraseña.
     * @return string|null Mensaje de error o null si es válida.
     */
    public static function claveValida(string $clave): ?string
    {
        if (mb_strlen($clave) < self::MIN_CLAVE) {
            return 'La contraseña debe tener al menos ' . self::MIN_CLAVE . ' caracteres.';
        }
        if (!preg_match('/[a-zA-Z]/', $clave) || !preg_match('/[0-9]/', $clave)) {
            return 'La contraseña debe combinar letras y números.';
        }
        return null;
    }

    /**
     * @brief Da de alta un usuario.
     * @param string $usuario Nombre de usuario.
     * @param string $nombre  Nombre visible.
     * @param string $clave   Contraseña.
     * @param string $rol     admin | profesor
     * @throws \InvalidArgumentException Si algún dato no es válido o el usuario ya existe.
     */
    public function crear(string $usuario, string $nombre, string $clave, string $rol): void
    {
        $usuario = self::normalizar($usuario);
        if (!self::nombreValido($usuario)) {
            throw new \InvalidArgumentException('Nombre de usuario no válido (3-32 caracteres: letras minúsculas, números, punto o guion).');
        }
        if (($error = self::claveValida($clave)) !== null) {
            throw new \InvalidArgumentException($error);
        }
        $todos = $this->todos();
        if (isset($todos[$usuario])) {
            throw new \InvalidArgumentException('Ya existe un usuario con ese nombre.');
        }
        $todos[$usuario] = [
            'usuario' => $usuario,
            'nombre'  => trim($nombre) !== '' ? trim($nombre) : $usuario,
            'rol'     => $rol === self::ROL_ADMIN ? self::ROL_ADMIN : self::ROL_PROFESOR,
            'hash'    => password_hash($clave, PASSWORD_DEFAULT),
            'creado'  => date('c'),
            'ultimo_acceso' => null,
            'accesos' => 0,
        ];
        AlmacenJson::escribir($this->fichero, $todos);
    }

    /**
     * @brief Cambia la contraseña.
     * @param string $usuario Nombre de usuario.
     * @param string $clave   Contraseña nueva.
     * @throws \InvalidArgumentException Si la contraseña no es válida o el usuario no existe.
     */
    public function cambiarClave(string $usuario, string $clave): void
    {
        if (($error = self::claveValida($clave)) !== null) {
            throw new \InvalidArgumentException($error);
        }
        $todos = $this->todos();
        if (!isset($todos[$usuario])) {
            throw new \InvalidArgumentException('El usuario no existe.');
        }
        $todos[$usuario]['hash'] = password_hash($clave, PASSWORD_DEFAULT);
        AlmacenJson::escribir($this->fichero, $todos);
    }

    /**
     * @brief Cambia el nombre visible y el rol.
     * @param string $usuario Nombre de usuario.
     * @param string $nombre  Nombre visible.
     * @param string $rol     admin | profesor
     * @throws \InvalidArgumentException Si el usuario no existe o se quitaría el último administrador.
     */
    public function cambiarDatos(string $usuario, string $nombre, string $rol): void
    {
        $todos = $this->todos();
        if (!isset($todos[$usuario])) {
            throw new \InvalidArgumentException('El usuario no existe.');
        }
        $nuevoRol = $rol === self::ROL_ADMIN ? self::ROL_ADMIN : self::ROL_PROFESOR;
        if ($todos[$usuario]['rol'] === self::ROL_ADMIN && $nuevoRol !== self::ROL_ADMIN && $this->numAdmins() === 1) {
            throw new \InvalidArgumentException('Debe quedar al menos un administrador.');
        }
        $todos[$usuario]['nombre'] = trim($nombre) !== '' ? trim($nombre) : $usuario;
        $todos[$usuario]['rol'] = $nuevoRol;
        AlmacenJson::escribir($this->fichero, $todos);
    }

    /**
     * @brief Elimina un usuario (sus datos se borran aparte, en el controlador).
     * @param string $usuario Nombre de usuario.
     * @throws \InvalidArgumentException Si es el único administrador.
     */
    public function eliminar(string $usuario): void
    {
        $todos = $this->todos();
        if (($todos[$usuario]['rol'] ?? '') === self::ROL_ADMIN && $this->numAdmins() === 1) {
            throw new \InvalidArgumentException('No se puede eliminar el único administrador.');
        }
        unset($todos[$usuario]);
        AlmacenJson::escribir($this->fichero, $todos);
    }

    /**
     * @brief Comprueba usuario y contraseña, y anota el acceso.
     *
     * Si el usuario no existe se ejecuta igualmente password_verify() para que
     * el tiempo de respuesta no revele qué usuarios existen.
     *
     * @param string $usuario Nombre de usuario.
     * @param string $clave   Contraseña.
     * @return array<string, mixed>|null Datos del usuario o null si no son correctos.
     */
    public function autenticar(string $usuario, string $clave): ?array
    {
        $u = $this->buscar($usuario);
        if ($u === null) {
            password_verify($clave, '$2y$10$hLeKxPLZ.dVOmr81AVlZqeJ65MTrLesMsdTFcO4Y4qS14K9nFYLwm'); // tiempo constante
            return null;
        }
        if (!password_verify($clave, $u['hash'])) {
            return null;
        }
        $todos = $this->todos();
        if (password_needs_rehash($u['hash'], PASSWORD_DEFAULT)) {
            $todos[$u['usuario']]['hash'] = password_hash($clave, PASSWORD_DEFAULT);
        }
        $todos[$u['usuario']]['ultimo_acceso'] = date('c');
        $todos[$u['usuario']]['accesos'] = (int) ($todos[$u['usuario']]['accesos'] ?? 0) + 1;
        AlmacenJson::escribir($this->fichero, $todos);
        return $u;
    }

    /**
     * @brief Número de administradores.
     * @return int Administradores dados de alta.
     */
    private function numAdmins(): int
    {
        return count(array_filter($this->todos(), fn ($u) => $u['rol'] === self::ROL_ADMIN));
    }
}
