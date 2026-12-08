<?php
declare(strict_types=1);

/**
 * @file CargadorImagen.php
 * @brief Carga de imágenes escaneadas y separación de PDF en páginas.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Carga imágenes escaneadas (JPG, PNG, GIF, WebP, BMP, TIFF...) y las deja
 * normalizadas en escala de grises con un tamaño de trabajo fijo.
 *
 * Usa, por este orden y si están disponibles: ImageMagick, GraphicsMagick y GD.
 * Los programas externos son más rápidos, consumen menos memoria de PHP y
 * leen más formatos; GD es el último recurso y siempre funciona.
 *
 * También convierte PDF de varias páginas en imágenes (pdftoppm, ImageMagick
 * con Ghostscript o GraphicsMagick).
 */
final class CargadorImagen
{
    /** @brief Motor elegido: auto | imagemagick | graphicsmagick | gd. */
    private string $motor;

    /** @brief Último motor realmente utilizado (para diagnóstico). */
    public string $motorUsado = '';

    /**
     * @brief Constructor.
     * @param HerramientasExternas $herramientas Programas externos detectados.
     * @param string               $motor        auto | imagemagick | graphicsmagick | gd
     * @param int                  $ladoLargo    Lado largo de la imagen de trabajo (1754 px ≈ 150 ppp en A4).
     * @param string               $dirTemporal  Carpeta para ficheros temporales.
     */
    public function __construct(
        private readonly HerramientasExternas $herramientas,
        string $motor = 'auto',
        private readonly int $ladoLargo = 1754, // 150 ppp sobre un A4
        private readonly string $dirTemporal = '',
    ) {
        $this->motor = in_array($motor, ['auto', 'imagemagick', 'graphicsmagick', 'gd'], true) ? $motor : 'auto';
    }

    /**
     * @brief Carga una imagen y la devuelve en gris y redimensionada.
     * @param string $ruta Fichero de imagen (JPG, PNG, GIF, BMP, WebP, TIFF...).
     * @return Imagen Imagen de trabajo.
     * @throws ErrorLectura Si el fichero no es una imagen válida o tiene poca resolución.
     */
    public function cargar(string $ruta): Imagen
    {
        if (!is_file($ruta)) {
            throw new ErrorLectura('No se encuentra el fichero de imagen.');
        }
        $info = @getimagesize($ruta);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new ErrorLectura('El fichero no es una imagen reconocible.');
        }
        [$ancho, $alto] = $this->tamanoDestino($info[0], $info[1]);
        if (min($info[0], $info[1]) < 600) {
            throw new ErrorLectura(sprintf('La imagen (%dx%d) tiene muy poca resolución. Escanee al menos a 100 ppp.', $info[0], $info[1]));
        }

        $orden = match ($this->motor) {
            'imagemagick'    => ['imagemagick', 'gd'],
            'graphicsmagick' => ['graphicsmagick', 'gd'],
            'gd'             => ['gd'],
            default          => ['imagemagick', 'graphicsmagick', 'gd'],
        };
        $errores = [];
        foreach ($orden as $motor) {
            try {
                $imagen = match ($motor) {
                    'imagemagick'    => $this->conPrograma($this->herramientas->imagemagick, $ruta, $ancho, $alto, false),
                    'graphicsmagick' => $this->conPrograma($this->herramientas->graphicsmagick, $ruta, $ancho, $alto, true),
                    'gd'             => $this->conGd($ruta, $ancho, $alto),
                };
                if ($imagen !== null) {
                    $this->motorUsado = $motor;
                    return $imagen;
                }
            } catch (ErrorLectura $e) {
                $errores[] = "[$motor] " . $e->getMessage();
            }
        }
        throw new ErrorLectura('No se pudo procesar la imagen. ' . implode(' ', $errores));
    }

    /**
     * @brief Calcula el tamaño de trabajo manteniendo la proporción.
     * @param int $ancho Ancho original.
     * @param int $alto  Alto original.
     * @return array{0: int, 1: int} Ancho y alto de trabajo.
     */
    private function tamanoDestino(int $ancho, int $alto): array
    {
        $factor = $this->ladoLargo / max($ancho, $alto);
        return [max(1, (int) round($ancho * $factor)), max(1, (int) round($alto * $factor))];
    }

    /**
     * @brief Usa ImageMagick o GraphicsMagick para obtener los bytes en gris ("gray:") sin pasar por GD.
     * @param string|null $programa Ruta del programa (null = no disponible).
     * @param string      $ruta     Fichero de imagen.
     * @param int         $ancho    Ancho de trabajo.
     * @param int         $alto     Alto de trabajo.
     * @param bool        $esGm     Verdadero para GraphicsMagick.
     * @return Imagen|null Imagen o null si el programa no está disponible.
     * @throws ErrorLectura Si el programa falla.
     */
    private function conPrograma(?string $programa, string $ruta, int $ancho, int $alto, bool $esGm): ?Imagen
    {
        if ($programa === null) {
            return null;
        }
        $salida = $this->ficheroTemporal('raw');
        try {
            $args = [];
            if ($esGm) {
                $args[] = 'convert'; // GraphicsMagick: "gm convert entrada ... salida"
            }
            // ImageMagick 6 ("convert") y 7 ("magick") aceptan la misma sintaxis.
            array_push($args, $ruta . '[0]', '-auto-orient', '-colorspace', 'Gray',
                '-resize', $ancho . 'x' . $alto . '!', '-depth', '8', 'gray:' . $salida);
            [$codigo, $mensaje] = $this->herramientas->ejecutar($programa, $args);
            $datos = is_file($salida) ? (string) file_get_contents($salida) : '';
            if ($codigo !== 0 || strlen($datos) !== $ancho * $alto) {
                throw new ErrorLectura(trim($mensaje) !== '' ? trim($mensaje) : 'Salida inesperada del programa externo.');
            }
            return new Imagen($ancho, $alto, $datos);
        } finally {
            @unlink($salida);
        }
    }

    /**
     * @brief Carga con la extensión GD de PHP (último recurso, siempre disponible).
     * @param string $ruta  Fichero de imagen.
     * @param int    $ancho Ancho de trabajo.
     * @param int    $alto  Alto de trabajo.
     * @return Imagen Imagen de trabajo.
     * @throws ErrorLectura Si GD no puede leer el formato.
     */
    private function conGd(string $ruta, int $ancho, int $alto): Imagen
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new ErrorLectura('La extensión GD de PHP no está disponible.');
        }
        $contenido = file_get_contents($ruta);
        $gd = $contenido === false ? false : @imagecreatefromstring($contenido);
        if ($gd === false) {
            throw new ErrorLectura('GD no puede leer este formato de imagen (pruebe con JPG o PNG).');
        }
        $gd = $this->orientarSegunExif($gd, $ruta);
        // Tras girar puede haber cambiado la orientación.
        [$ancho, $alto] = $this->tamanoDestino(imagesx($gd), imagesy($gd));
        $reducida = imagecreatetruecolor($ancho, $alto);
        imagecopyresampled($reducida, $gd, 0, 0, 0, 0, $ancho, $alto, imagesx($gd), imagesy($gd));
        unset($gd);
        return Imagen::desdeGd($reducida);
    }

    /**
     * @brief Aplica la orientación EXIF de las fotos hechas con móvil.
     * @param \GdImage $gd   Imagen cargada.
     * @param string   $ruta Fichero original (para leer el EXIF).
     * @return \GdImage Imagen girada si procede.
     */
    private function orientarSegunExif(\GdImage $gd, string $ruta): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $gd;
        }
        $exif = @exif_read_data($ruta);
        $orientacion = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $angulo = match ($orientacion) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angulo === 0) {
            return $gd;
        }
        $girada = imagerotate($gd, $angulo, 0);
        return $girada === false ? $gd : $girada;
    }

    /**
     * @brief Convierte cada página de un PDF en un JPG.
     * @param string $pdf        Fichero PDF.
     * @param string $dirDestino Carpeta donde se dejan las páginas.
     * @param int    $ppp        Resolución de rasterizado.
     * @return string[] Rutas de las imágenes generadas, en orden de página.
     * @throws ErrorLectura Si no hay programa capaz de convertir PDF o la conversión falla.
     */
    public function paginasPdf(string $pdf, string $dirDestino, int $ppp = 150): array
    {
        if (!is_dir($dirDestino) && !mkdir($dirDestino, 0775, true) && !is_dir($dirDestino)) {
            throw new ErrorLectura('No se pudo crear la carpeta temporal para el PDF.');
        }
        $prefijo = $dirDestino . DIRECTORY_SEPARATOR . 'pagina';
        $h = $this->herramientas;
        $intentos = [];
        if ($h->pdftoppm !== null) {
            $intentos[] = [$h->pdftoppm, ['-r', (string) $ppp, '-gray', '-jpeg', $pdf, $prefijo]];
        }
        if ($h->imagemagick !== null) {
            $intentos[] = [$h->imagemagick, ['-density', (string) $ppp, $pdf, '-colorspace', 'Gray', '-quality', '90', $prefijo . '-%03d.jpg']];
        }
        if ($h->graphicsmagick !== null) {
            $intentos[] = [$h->graphicsmagick, ['convert', '-density', (string) $ppp, $pdf, '-colorspace', 'Gray', '+adjoin', $prefijo . '-%03d.jpg']];
        }
        if ($intentos === []) {
            throw new ErrorLectura('Para leer PDF hace falta pdftoppm (Poppler) o ImageMagick/GraphicsMagick con Ghostscript.');
        }
        $ultimoError = '';
        foreach ($intentos as [$programa, $args]) {
            [$codigo, $mensaje] = $h->ejecutar($programa, $args);
            $paginas = glob($prefijo . '*.jpg') ?: [];
            if ($codigo === 0 && $paginas !== []) {
                natsort($paginas);
                return array_values($paginas);
            }
            $ultimoError = $mensaje;
            array_map('unlink', $paginas);
        }
        throw new ErrorLectura('No se pudo convertir el PDF en imágenes: ' . trim($ultimoError));
    }

    /**
     * @brief Nombre aleatorio para un fichero temporal.
     * @param string $extension Extensión del fichero.
     * @return string Ruta completa.
     */
    private function ficheroTemporal(string $extension): string
    {
        $dir = $this->dirTemporal !== '' ? $this->dirTemporal : sys_get_temp_dir();
        return $dir . DIRECTORY_SEPARATOR . 'omr_' . bin2hex(random_bytes(6)) . '.' . $extension;
    }
}
