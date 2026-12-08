<?php
declare(strict_types=1);

/**
 * @file HerramientasExternas.php
 * @brief Detección y uso de ImageMagick, GraphicsMagick y pdftoppm.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Localiza y ejecuta los programas externos de tratamiento de imagen.
 *
 * Funciona en Linux y en Windows. En Windows NO se usa "convert" porque
 * coincide con una utilidad del sistema; se usa "magick" (ImageMagick 7).
 * Las rutas pueden fijarse a mano en la configuración cuando el servidor web
 * no tiene los programas en su PATH (habitual con XAMPP o IIS).
 */
final class HerramientasExternas
{
    public readonly ?string $imagemagick;    ///< Ruta de magick/convert o null.
    public readonly bool $imagemagick7;      ///< Verdadero si es ImageMagick 7 (magick).
    public readonly ?string $graphicsmagick; ///< Ruta de gm o null.
    public readonly ?string $pdftoppm;       ///< Ruta de pdftoppm o null.

    /**
     * @brief Detecta los programas disponibles.
     * @param array{imagemagick?: string, graphicsmagick?: string, pdftoppm?: string} $rutas
     *        Rutas configuradas a mano (vacías = detección automática).
     */
    public function __construct(array $rutas = [])
    {
        $im = null;
        $im7 = false;
        $gm = null;
        $pdf = null;
        if (self::execDisponible()) {
            $manual = trim($rutas['imagemagick'] ?? '');
            if ($manual !== '' && is_file($manual)) {
                $im = $manual;
                $im7 = stripos(basename($manual), 'magick') === 0;
            } elseif (($r = self::buscar('magick')) !== null) {
                $im = $r;
                $im7 = true;
            } elseif (!self::esWindows() && ($r = self::buscar('convert')) !== null) {
                $im = $r;
            }
            $manual = trim($rutas['graphicsmagick'] ?? '');
            $gm = ($manual !== '' && is_file($manual)) ? $manual : self::buscar('gm');
            $manual = trim($rutas['pdftoppm'] ?? '');
            $pdf = ($manual !== '' && is_file($manual)) ? $manual : self::buscar('pdftoppm');
        }
        $this->imagemagick = $im;
        $this->imagemagick7 = $im7;
        $this->graphicsmagick = $gm;
        $this->pdftoppm = $pdf;
    }

    /** @brief Indica si el servidor es Windows. @return bool */
    public static function esWindows(): bool
    {
        return PHP_OS_FAMILY === 'Windows';
    }

    /**
     * @brief Indica si PHP permite ejecutar programas externos (exec).
     * @return bool Falso si exec() no existe o está en disable_functions.
     */
    public static function execDisponible(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        $deshabilitadas = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return !in_array('exec', $deshabilitadas, true);
    }

    /**
     * @brief Busca un ejecutable en el PATH del sistema (y en las carpetas típicas de Windows).
     * @param string $programa Nombre del programa.
     * @return string|null Ruta completa o null.
     */
    public static function buscar(string $programa): ?string
    {
        $orden = self::esWindows()
            ? 'where ' . escapeshellarg($programa) . ' 2>NUL'
            : 'command -v ' . escapeshellarg($programa) . ' 2>/dev/null';
        $salida = [];
        @exec($orden, $salida, $codigo);
        $ruta = ($codigo === 0 && !empty($salida)) ? trim($salida[0]) : '';
        if ($ruta !== '' && is_file($ruta)) {
            return $ruta;
        }
        return self::esWindows() ? self::buscarEnWindows($programa) : null;
    }

    /**
     * @brief Busca en las carpetas de instalación habituales de Windows.
     * @param string $programa magick | gm | pdftoppm
     * @return string|null Ruta de la versión más reciente encontrada.
     */
    private static function buscarEnWindows(string $programa): ?string
    {
        $bases = array_unique(array_filter([getenv('ProgramFiles') ?: 'C:\\Program Files', getenv('ProgramFiles(x86)') ?: '', 'C:']));
        $patrones = match ($programa) {
            'magick'   => ['ImageMagick*\\magick.exe'],
            'gm'       => ['GraphicsMagick*\\gm.exe'],
            'pdftoppm' => ['poppler*\\Library\\bin\\pdftoppm.exe', 'poppler*\\bin\\pdftoppm.exe'],
            default    => [],
        };
        foreach ($bases as $base) {
            foreach ($patrones as $patron) {
                $encontrados = glob(rtrim($base, '\\/') . '\\' . $patron) ?: [];
                rsort($encontrados, SORT_NATURAL);
                if ($encontrados !== []) {
                    return $encontrados[0];
                }
            }
        }
        return null;
    }

    /**
     * @brief Ejecuta un programa escapando cada argumento.
     * @param string   $programa   Ruta del ejecutable.
     * @param string[] $argumentos Argumentos.
     * @return array{0: int, 1: string} Código de salida y salida combinada.
     */
    public function ejecutar(string $programa, array $argumentos): array
    {
        $orden = escapeshellarg($programa);
        foreach ($argumentos as $a) {
            $orden .= ' ' . escapeshellarg($a);
        }
        $salida = [];
        exec($orden . ' 2>&1', $salida, $codigo);
        return [$codigo, implode("\n", $salida)];
    }

    /**
     * @brief Primera línea de la versión de un programa (para el diagnóstico).
     * @param string $programa  Ruta del ejecutable.
     * @param string $argumento Argumento que muestra la versión.
     * @return string Versión o cadena vacía.
     */
    public function version(string $programa, string $argumento = '-version'): string
    {
        if ($programa === '') {
            return '';
        }
        $args = $argumento === '' ? [] : [$argumento];
        if ($programa === $this->graphicsmagick) {
            $args = ['version'];
        }
        [, $salida] = $this->ejecutar($programa, $args);
        $linea = strtok($salida, "\n");
        return $linea === false ? '' : trim($linea);
    }
}
