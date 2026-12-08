<?php
declare(strict_types=1);

/**
 * @file Procesador.php
 * @brief Recepción de documentos escaneados y lectura OMR de cada página.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Servicio;

use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Nucleo\AlmacenJson;
use EvaluadorRubricas\Nucleo\Config;
use EvaluadorRubricas\Omr\CargadorImagen;
use EvaluadorRubricas\Omr\Clasificador;
use EvaluadorRubricas\Omr\ErrorLectura;
use EvaluadorRubricas\Omr\HerramientasExternas;
use EvaluadorRubricas\Omr\Imagen;
use EvaluadorRubricas\Omr\LectorHoja;
use EvaluadorRubricas\Omr\Rectificador;
use EvaluadorRubricas\Omr\ResultadoLectura;

/**
 * @brief Convierte ficheros subidos en hojas leídas.
 *
 * El trabajo se reparte en dos pasos para no superar los límites de tiempo
 * del servidor con PDF de muchas páginas:
 *  1. recibir(): guarda el original y, si es un PDF, lo separa en páginas.
 *  2. procesarPagina(): lee UNA página (el navegador la pide de una en una
 *     y muestra el progreso). Las marcas se procesan en el momento de la
 *     subida y se guardan en JSON, de modo que el informe se calcula después
 *     en segundos sin volver a tocar las imágenes.
 */
final class Procesador
{
    /** @brief Cargador de imágenes (se crea al usarlo por primera vez). */
    private ?CargadorImagen $cargador = null;

    /** @brief Extensiones de imagen admitidas además de PDF. */
    public const EXTENSIONES = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'tif', 'tiff'];

    /**
     * @brief Constructor.
     * @param Config   $config      Configuración (motor de imagen y umbrales).
     * @param Escaneos $escaneos    Modelo de documentos y hojas.
     * @param string   $dirTemporal Carpeta para temporales.
     */
    public function __construct(
        private readonly Config $config,
        private readonly Escaneos $escaneos,
        private readonly string $dirTemporal,
    ) {
    }

    /**
     * @brief Clasificador con los umbrales de la configuración.
     * @return Clasificador
     */
    public function clasificador(): Clasificador
    {
        return new Clasificador((float) $this->config->get('umbral_marca'), (float) $this->config->get('umbral_duda'));
    }

    /**
     * @brief Programas externos según la configuración.
     * @return HerramientasExternas
     */
    public function herramientas(): HerramientasExternas
    {
        return new HerramientasExternas([
            'imagemagick'    => (string) $this->config->get('ruta_imagemagick'),
            'graphicsmagick' => (string) $this->config->get('ruta_graphicsmagick'),
            'pdftoppm'       => (string) $this->config->get('ruta_pdftoppm'),
        ]);
    }

    /**
     * @brief Cargador de imágenes compartido.
     * @return CargadorImagen
     */
    private function cargador(): CargadorImagen
    {
        return $this->cargador ??= new CargadorImagen($this->herramientas(), (string) $this->config->get('motor_imagen'), 1754, $this->dirTemporal);
    }

    /**
     * @brief Guarda un fichero subido como documento del trabajo.
     * @param string $u      Usuario.
     * @param string $t      Trabajo.
     * @param string $ruta   Fichero temporal subido.
     * @param string $nombre Nombre original.
     * @return array<string, mixed> Ficha del documento (con 'paginas').
     * @throws ErrorLectura Si el formato no se admite o el PDF no puede separarse.
     */
    public function recibir(string $u, string $t, string $ruta, string $nombre): array
    {
        $nombre = self::nombreSeguro($nombre);
        $cabecera = (string) file_get_contents($ruta, false, null, 0, 5);
        if ($cabecera === '%PDF-') {
            $extension = 'pdf';
        } else {
            $info = @getimagesize($ruta);
            if ($info === false) {
                throw new ErrorLectura('El fichero no es una imagen ni un PDF.');
            }
            $extension = match ($info[2]) {
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_GIF => 'gif',
                IMAGETYPE_BMP => 'bmp',
                IMAGETYPE_WEBP => 'webp',
                IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM => 'tif',
                default => throw new ErrorLectura('Formato de imagen no admitido (use JPG, PNG o PDF).'),
            };
        }
        $id = AlmacenJson::idTemporal();
        $destino = $this->escaneos->rutaDocumento($u, $t, $id, $extension);
        $dir = dirname($destino);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new ErrorLectura('No se puede crear la carpeta de escaneos (revise los permisos).');
        }
        if (!(is_uploaded_file($ruta) ? move_uploaded_file($ruta, $destino) : copy($ruta, $destino))) {
            throw new ErrorLectura('No se pudo guardar el fichero.');
        }
        $paginas = 1;
        if ($extension === 'pdf') {
            try {
                $paginas = count($this->cargador()->paginasPdf($destino, $this->escaneos->dirPaginas($u, $t, $id)));
            } catch (ErrorLectura $e) {
                @unlink($destino);
                AlmacenJson::borrarCarpeta($this->escaneos->dirPaginas($u, $t, $id));
                throw $e;
            }
        }
        $doc = [
            'id'         => $id,
            'nombre'     => $nombre,
            'extension'  => $extension,
            'tamano'     => (int) filesize($destino),
            'subido'     => date('c'),
            'paginas'    => $paginas,
            'procesadas' => 0,
            'hojas'      => [],
            'errores'    => [],
        ];
        $this->escaneos->guardarDocumento($u, $t, $doc);
        return $doc;
    }

    /**
     * @brief Lee una página de un documento y guarda la hoja resultante.
     * @param string $u      Usuario.
     * @param string $t      Trabajo.
     * @param string $docId  Documento.
     * @param int    $pagina Página (1..n).
     * @param ?array<string, mixed> $trabajo Trabajo con su rúbrica: si se indica, el mensaje solo
     *                                       cuenta las filas dudosas que usa la rúbrica.
     * @return array{ok: bool, mensaje: string, hoja?: string, profesor?: bool, clave?: ?string}
     */
    public function procesarPagina(string $u, string $t, string $docId, int $pagina, ?array $trabajo = null): array
    {
        $doc = $this->escaneos->documento($u, $t, $docId);
        if ($doc === null || $pagina < 1 || $pagina > (int) $doc['paginas']) {
            return ['ok' => false, 'mensaje' => 'Página inexistente.'];
        }
        $esPdf = $doc['extension'] === 'pdf';
        if ($esPdf) {
            $imagenes = glob($this->escaneos->dirPaginas($u, $t, $docId) . DIRECTORY_SEPARATOR . '*.jpg') ?: [];
            natsort($imagenes);
            $imagenes = array_values($imagenes);
            $ruta = $imagenes[$pagina - 1] ?? '';
        } else {
            $ruta = $this->escaneos->rutaDocumento($u, $t, $docId, $doc['extension']);
        }
        $resultado = ['ok' => false, 'mensaje' => 'No se encuentra la imagen de la página.'];
        if ($ruta !== '' && is_file($ruta)) {
            $resultado = $this->leer($u, $t, $doc, $ruta, $esPdf ? $pagina : null, $trabajo);
        }
        // Actualiza la ficha del documento.
        $doc = $this->escaneos->documento($u, $t, $docId) ?? $doc;
        $doc['procesadas'] = max((int) $doc['procesadas'], $pagina);
        if ($resultado['ok']) {
            $doc['hojas'][] = $resultado['hoja'];
        } else {
            $doc['errores'][] = ['pagina' => $pagina, 'mensaje' => $resultado['mensaje']];
        }
        $this->escaneos->guardarDocumento($u, $t, $doc);
        if ($esPdf && $doc['procesadas'] >= $doc['paginas']) {
            AlmacenJson::borrarCarpeta($this->escaneos->dirPaginas($u, $t, $docId));
        }
        return $resultado;
    }

    /**
     * @brief Lee una imagen y guarda la hoja (JSON + imagen enderezada).
     * @param string               $u      Usuario.
     * @param string               $t      Trabajo.
     * @param array<string, mixed> $doc    Documento de origen.
     * @param string               $ruta   Imagen.
     * @param int|null             $pagina Página del PDF (null si es una imagen suelta).
     * @param ?array<string, mixed> $trabajo Trabajo con su rúbrica (opcional, para el mensaje).
     * @return array{ok: bool, mensaje: string, hoja?: string, profesor?: bool, clave?: ?string}
     */
    private function leer(string $u, string $t, array $doc, string $ruta, ?int $pagina, ?array $trabajo = null): array
    {
        try {
            $imagen = $this->cargador()->cargar($ruta);
            $lectura = (new LectorHoja($this->clasificador()))->leer($imagen);
        } catch (ErrorLectura $e) {
            return ['ok' => false, 'mensaje' => $e->getMessage()];
        }
        $id = AlmacenJson::idTemporal();
        $this->guardarImagen($imagen, $lectura, $this->escaneos->rutaHoja($u, $t, $id, 'jpg'));
        $d = $lectura->datos;
        $this->escaneos->guardarHoja($u, $t, [
            'id'           => $id,
            'documento'    => $doc['id'],
            'archivo'      => $doc['nombre'] . ($pagina !== null ? " · pág. $pagina" : ''),
            'pagina'       => $pagina,
            'subido'       => date('c'),
            'lectura'      => $d,
            'correcciones' => (object) [],
            'id_manual'    => (object) [],
            'revisado'     => null,
            'ignorada'     => false,
            'motor'        => $this->cargador()->motorUsado,
        ]);
        $clave = (!$d['profesor'] && $d['curso'] !== null && $d['linea'] !== null && $d['lista'] !== null)
            ? Escaneos::claveAlumno((int) $d['curso'], (string) $d['linea'], (int) $d['lista']) : null;
        if ($d['profesor']) {
            $mensaje = 'Hoja de profesorado';
        } elseif ($clave !== null) {
            $mensaje = 'Alumno ' . Escaneos::nombreAlumno($clave) . ($d['grupo'] !== null ? ' · grupo ' . $d['grupo'] : ' · sin grupo');
        } else {
            $mensaje = 'Identificación incompleta: revísela';
        }
        $dudas = count(array_filter($d['confianza'], fn ($c) => $c === Clasificador::BAJA));
        if ($trabajo !== null) {
            $hoja = $this->escaneos->hoja($u, $t, $id);
            if ($hoja !== null) {
                $dudas = count(Escaneos::interpretar($hoja, $trabajo)['pendientes']);
            }
        }
        if ($dudas > 0) {
            $mensaje .= " · $dudas fila(s) dudosa(s)";
        }
        return ['ok' => true, 'mensaje' => $mensaje, 'hoja' => $id, 'profesor' => $d['profesor'], 'clave' => $clave];
    }

    /**
     * @brief Reinterpreta todas las hojas de un trabajo con los umbrales actuales (sin leer imágenes).
     * @param string $u Usuario.
     * @param string $t Trabajo.
     * @return int Hojas reinterpretadas.
     */
    public function reclasificar(string $u, string $t): int
    {
        $n = 0;
        foreach ($this->escaneos->hojas($u, $t) as $h) {
            if (!isset($h['lectura']['rellenos'])) {
                continue;
            }
            $h['lectura'] = ResultadoLectura::desdeArray($h['lectura'])->reclasificar($this->clasificador())->datos;
            $this->escaneos->guardarHoja($u, $t, $h);
            $n++;
        }
        return $n;
    }

    /**
     * @brief Guarda la hoja enderezada con el contraste mejorado.
     * @param Imagen           $imagen  Imagen de trabajo.
     * @param ResultadoLectura $lectura Lectura (para la homografía y la tinta).
     * @param string           $destino Ruta del JPG.
     */
    private function guardarImagen(Imagen $imagen, ResultadoLectura $lectura, string $destino): void
    {
        $recta = Rectificador::rectificar($imagen, $lectura->homografia());
        $papel = $recta->percentil(70);
        $tinta = (int) min($papel - 40, (float) $lectura->datos['tinta'] + 10);
        $gd = $recta->niveles(max(0, $tinta), $papel)->aGd();
        $dir = dirname($destino);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        imagejpeg($gd, $destino, 80);
    }

    /**
     * @brief Limpia un nombre de fichero para mostrarlo (sin rutas ni caracteres de control).
     * @param string $nombre Nombre original.
     * @return string Nombre seguro (máximo 120 caracteres).
     */
    public static function nombreSeguro(string $nombre): string
    {
        $nombre = basename(str_replace('\\', '/', $nombre));
        $nombre = preg_replace('/[\x00-\x1F\x7F]/u', '', $nombre) ?? '';
        return mb_substr($nombre !== '' ? $nombre : 'imagen', 0, 120);
    }
}
