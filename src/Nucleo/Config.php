<?php
declare(strict_types=1);

/**
 * @file Config.php
 * @brief Configuración general de la aplicación (storage/config.json).
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Nucleo;

/**
 * @brief Valores de configuración editables por el administrador.
 *
 * Se guardan en JSON fuera de la carpeta pública y nunca contienen contraseñas
 * (los usuarios están en usuarios.json con hash).
 */
final class Config
{
    /** @brief Versión de la aplicación. */
    public const VERSION = '1.0.0';
    /** @brief Nombre de la aplicación. */
    public const NOMBRE = 'Evaluador de Rúbricas';

    /** @brief Valores por defecto. */
    private const DEFECTO = [
        'centro'              => '',
        'motor_imagen'        => 'auto',   ///< auto | imagemagick | graphicsmagick | gd
        'ruta_imagemagick'    => '',
        'ruta_graphicsmagick' => '',
        'ruta_pdftoppm'       => '',
        'umbral_marca'        => 0.45,
        'umbral_duda'         => 0.20,
        'tam_max_mb'          => 40,
        'cuota_mb'            => 0,        ///< espacio máximo por profesor (0 = sin límite)
        'instalado'           => '',
    ];

    /** @brief Valores actuales. */
    private array $valores;

    /**
     * @brief Carga la configuración.
     * @param string $almacen Carpeta de datos.
     */
    public function __construct(private readonly string $almacen)
    {
        $this->valores = array_merge(self::DEFECTO, (array) AlmacenJson::leer($this->ruta(), []));
    }

    /**
     * @brief Ruta del fichero de configuración.
     * @return string Ruta de config.json.
     */
    public function ruta(): string
    {
        return $this->almacen . DIRECTORY_SEPARATOR . 'config.json';
    }

    /**
     * @brief Devuelve un valor.
     * @param string $clave Nombre del valor.
     * @return mixed Valor actual o por defecto.
     */
    public function get(string $clave): mixed
    {
        return $this->valores[$clave] ?? (self::DEFECTO[$clave] ?? null);
    }

    /**
     * @brief Todos los valores actuales.
     * @return array<string, mixed>
     */
    public function todo(): array
    {
        return $this->valores;
    }

    /**
     * @brief Guarda cambios (solo se aceptan claves conocidas).
     * @param array<string, mixed> $cambios Valores nuevos.
     */
    public function guardar(array $cambios): void
    {
        foreach ($cambios as $k => $v) {
            if (array_key_exists($k, self::DEFECTO)) {
                $this->valores[$k] = $v;
            }
        }
        AlmacenJson::escribir($this->ruta(), $this->valores);
    }

    /**
     * @brief Indica si el asistente de instalación ya se completó.
     * @return bool Verdadero si existen config.json y usuarios.json.
     */
    public function instalada(): bool
    {
        return is_file($this->ruta()) && is_file($this->almacen . DIRECTORY_SEPARATOR . 'usuarios.json');
    }
}
