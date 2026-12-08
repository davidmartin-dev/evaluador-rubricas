<?php
declare(strict_types=1);

/**
 * @file AlmacenJson.php
 * @brief Lectura y escritura de ficheros JSON con bloqueo y escritura atómica.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Nucleo;

/**
 * @brief Persistencia en ficheros JSON (la aplicación no usa base de datos).
 *
 * - La lectura usa un bloqueo compartido; la escritura se hace en un fichero
 *   temporal que después se renombra, de modo que un corte a mitad nunca deja
 *   un JSON a medias.
 * - En Windows rename() falla si el antivirus o el indexador tienen el fichero
 *   abierto: se reintenta varias veces.
 */
final class AlmacenJson
{
    /**
     * @brief Lee un fichero JSON.
     * @param string $ruta    Ruta del fichero.
     * @param mixed  $defecto Valor devuelto si no existe o está dañado.
     * @return mixed Datos decodificados (arrays asociativos).
     */
    public static function leer(string $ruta, mixed $defecto = []): mixed
    {
        if (!is_file($ruta)) {
            return $defecto;
        }
        $f = fopen($ruta, 'rb');
        if ($f === false) {
            return $defecto;
        }
        try {
            flock($f, LOCK_SH);
            $contenido = stream_get_contents($f);
            flock($f, LOCK_UN);
        } finally {
            fclose($f);
        }
        if ($contenido === false || $contenido === '') {
            return $defecto;
        }
        try {
            return json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $defecto;
        }
    }

    /**
     * @brief Escribe un fichero JSON de forma atómica.
     * @param string $ruta  Ruta del fichero (se crean las carpetas que falten).
     * @param mixed  $datos Datos serializables en JSON.
     * @throws \RuntimeException Si no se puede crear la carpeta o escribir el fichero.
     */
    public static function escribir(string $ruta, mixed $datos): void
    {
        $dir = dirname($ruta);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("No se puede crear la carpeta $dir");
        }
        $json = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        $temporal = $ruta . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporal, $json, LOCK_EX) === false) {
            throw new \RuntimeException("No se puede escribir en $dir (revise los permisos).");
        }
        for ($i = 0; $i < 5; $i++) {
            if (@rename($temporal, $ruta)) {
                return;
            }
            usleep(50000);
        }
        @unlink($temporal);
        throw new \RuntimeException("No se puede guardar $ruta");
    }

    /**
     * @brief Borra una carpeta con todo su contenido.
     * @param string $ruta       Carpeta a borrar.
     * @param bool   $borrarRaiz Si es falso, vacía la carpeta pero la conserva.
     */
    public static function borrarCarpeta(string $ruta, bool $borrarRaiz = true): void
    {
        if (!is_dir($ruta)) {
            return;
        }
        $iterador = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($ruta, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterador as $elemento) {
            $elemento->isDir() && !$elemento->isLink() ? @rmdir($elemento->getPathname()) : @unlink($elemento->getPathname());
        }
        if ($borrarRaiz) {
            @rmdir($ruta);
        }
    }

    /**
     * @brief Genera un identificador aleatorio seguro para nombres de fichero.
     *
     * Ningún nombre de fichero procede de lo que escribe el usuario.
     *
     * @param int $bytes Bytes aleatorios (el identificador tiene el doble de caracteres).
     * @return string Identificador hexadecimal.
     */
    public static function nuevoId(int $bytes = 5): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /**
     * @brief Identificador ordenable por tiempo (fecha + aleatorio).
     * @return string Por ejemplo "20261208-101530-3fa9c1".
     */
    public static function idTemporal(): string
    {
        return date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    }

    /**
     * @brief Comprueba que un identificador recibido tiene un formato seguro.
     * @param string $id Identificador.
     * @return bool Verdadero si solo contiene letras minúsculas, dígitos y guiones.
     */
    public static function idValido(string $id): bool
    {
        return (bool) preg_match('/^[a-z0-9-]{4,40}$/', $id);
    }
}
