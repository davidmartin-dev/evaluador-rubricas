<?php
declare(strict_types=1);

/**
 * @file Diagnostico.php
 * @brief Verificación de requisitos y acceso a las herramientas necesarias.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Servicio;

use EvaluadorRubricas\Nucleo\Aplicacion;
use EvaluadorRubricas\Omr\HerramientasExternas;

/**
 * @brief Comprueba PHP, extensiones, límites, programas externos y permisos.
 *
 * Se usa en el asistente de instalación (impide instalar si hay errores
 * graves) y en la pantalla de diagnóstico del administrador.
 *
 * Estados: ok | aviso (mejorable) | error (impide funcionar) | opcional.
 */
final class Diagnostico
{
    /**
     * @brief Constructor.
     * @param Aplicacion $app Servicios de la aplicación.
     */
    public function __construct(private readonly Aplicacion $app)
    {
    }

    /**
     * @brief Ejecuta todas las comprobaciones.
     * @return array<string, array<int, array{nombre: string, requiere: string, detectado: string, estado: string, detalle: string}>>
     *         Grupo => comprobaciones.
     */
    public function comprobar(): array
    {
        $r = [];
        $gd = function_exists('gd_info') ? gd_info() : [];
        $mem = (string) ini_get('memory_limit');
        $r['PHP'] = [
            $this->item('Versión de PHP', '8.3', PHP_VERSION, PHP_VERSION_ID >= 80300 ? 'ok' : 'error', 'Intérprete. Se recomienda activar OPcache.'),
            $this->item('Extensión GD', 'con JPEG y PNG', $gd ? ($gd['GD Version'] ?? 'sí') : 'no',
                $gd && !empty($gd['JPEG Support']) && !empty($gd['PNG Support']) ? 'ok' : 'error', 'Tratamiento de imágenes (imprescindible).'),
            $this->item('Extensión mbstring', 'sí', extension_loaded('mbstring') ? 'sí' : 'no', extension_loaded('mbstring') ? 'ok' : 'error', 'Textos en UTF-8.'),
            $this->item('Extensión json', 'sí', extension_loaded('json') ? 'sí' : 'no', extension_loaded('json') ? 'ok' : 'error', 'Almacenamiento de datos.'),
            $this->item('Extensión zlib', 'recomendable', extension_loaded('zlib') ? 'sí' : 'no', extension_loaded('zlib') ? 'ok' : 'aviso', 'Compresión de los PDF generados.'),
            $this->item('Extensión exif', 'opcional', extension_loaded('exif') ? 'sí' : 'no', extension_loaded('exif') ? 'ok' : 'opcional', 'Orientación de fotos hechas con móvil (si no hay ImageMagick).'),
            $this->item('upload_max_filesize', '≥ 20M', (string) ini_get('upload_max_filesize'),
                ini_a_bytes((string) ini_get('upload_max_filesize')) >= 20 * 1024 ** 2 ? 'ok' : 'aviso', 'Tamaño máximo de cada imagen o PDF subido.'),
            $this->item('post_max_size', '≥ 20M', (string) ini_get('post_max_size'),
                ini_a_bytes((string) ini_get('post_max_size')) >= 20 * 1024 ** 2 ? 'ok' : 'aviso', 'Tamaño máximo de cada envío.'),
            $this->item('memory_limit', '≥ 256M', $mem, ((int) $mem === -1 || ini_a_bytes($mem) >= 256 * 1024 ** 2) ? 'ok' : 'aviso',
                'Memoria para procesar escaneos grandes con GD.'),
            $this->item('max_execution_time', '≥ 60 s', (string) ini_get('max_execution_time'),
                ((int) ini_get('max_execution_time') === 0 || (int) ini_get('max_execution_time') >= 60) ? 'ok' : 'aviso',
                'Tiempo para separar PDF largos y generar el informe.'),
        ];

        $h = new HerramientasExternas([
            'imagemagick'    => (string) $this->app->config->get('ruta_imagemagick'),
            'graphicsmagick' => (string) $this->app->config->get('ruta_graphicsmagick'),
            'pdftoppm'       => (string) $this->app->config->get('ruta_pdftoppm'),
        ]);
        $exec = HerramientasExternas::execDisponible();
        $lectorPdf = $h->pdftoppm || $h->imagemagick || $h->graphicsmagick;
        $r['Programas externos'] = [
            $this->item('Ejecución de programas (exec)', 'recomendable', $exec ? 'permitida' : 'deshabilitada', $exec ? 'ok' : 'aviso',
                'Sin exec() solo se usa GD y no se pueden leer PDF (sí imágenes JPG/PNG).'),
            $this->item('ImageMagick', 'recomendable', $h->imagemagick ? $h->version($h->imagemagick) : 'no encontrado',
                $h->imagemagick ? 'ok' : 'opcional', 'Lee más formatos y procesa más rápido que GD.'),
            $this->item('GraphicsMagick', 'opcional', $h->graphicsmagick ? $h->version($h->graphicsmagick) : 'no encontrado',
                $h->graphicsmagick ? 'ok' : 'opcional', 'Alternativa a ImageMagick.'),
            $this->item('pdftoppm (Poppler)', 'para PDF', $h->pdftoppm ? $h->version($h->pdftoppm, '-v') : 'no encontrado',
                $h->pdftoppm ? 'ok' : 'opcional', 'Separa los PDF escaneados en páginas (también vale ImageMagick o GraphicsMagick con Ghostscript).'),
            $this->item('Lectura de PDF', 'recomendable', $lectorPdf ? 'disponible' : 'no disponible', $lectorPdf ? 'ok' : 'aviso',
                'Sin ninguno de los programas anteriores solo se pueden subir imágenes.'),
        ];

        $almacen = $this->app->almacen;
        $escribible = is_dir($almacen) ? is_writable($almacen) : is_writable(dirname($almacen));
        $fpdf = is_file(ER_RAIZ . '/lib/fpdf/fpdf.php');
        $r['Archivos y librerías'] = [
            $this->item('Carpeta de datos', 'escritura', $almacen, $escribible ? 'ok' : 'error',
                'Debe poder escribir el usuario del servidor web y NO debe ser accesible desde el navegador.'),
            $this->item('Espacio libre en disco', '≥ 500 MB', ($l = @disk_free_space(is_dir($almacen) ? $almacen : dirname($almacen))) !== false ? formato_bytes((int) $l) : 'desconocido',
                ($l !== false && $l >= 500 * 1024 ** 2) ? 'ok' : 'aviso', 'Cada hoja escaneada ocupa entre 0,3 y 2 MB.'),
            $this->item('FPDF', '1.9', $fpdf ? 'lib/fpdf (v' . $this->versionFpdf() . ')' : 'no encontrada', $fpdf ? 'ok' : 'error', 'Generación de los PDF (plantilla, rúbrica e informe).'),
            $this->item('Modelos de rúbrica', 'opcional', count(glob(ER_RAIZ . '/modelos/*.json') ?: []) . ' predefinidos', 'ok', 'Carpeta modelos/ de la aplicación.'),
            $this->item('Sistema operativo', '', PHP_OS_FAMILY . ' (' . php_uname('r') . ')', 'ok', ''),
        ];
        return $r;
    }

    /**
     * @brief Versión de FPDF incluida.
     * @return string Versión o «?».
     */
    private function versionFpdf(): string
    {
        $cab = (string) @file_get_contents(ER_RAIZ . '/lib/fpdf/fpdf.php', false, null, 0, 4000);
        return preg_match("/const VERSION = '([0-9.]+)'/", $cab, $m) ? $m[1] : '?';
    }

    /**
     * @brief Construye una comprobación.
     * @param string $nombre    Componente.
     * @param string $requiere  Requisito.
     * @param string $detectado Valor detectado.
     * @param string $estado    ok | aviso | error | opcional
     * @param string $detalle   Explicación.
     * @return array{nombre: string, requiere: string, detectado: string, estado: string, detalle: string}
     */
    private function item(string $nombre, string $requiere, string $detectado, string $estado, string $detalle): array
    {
        return compact('nombre', 'requiere', 'detectado', 'estado', 'detalle');
    }

    /**
     * @brief Indica si no hay errores graves.
     * @param array<string, array<int, array{estado: string}>> $diagnostico Resultado de comprobar().
     * @return bool Verdadero si ninguna comprobación tiene estado «error».
     */
    public static function sinErroresGraves(array $diagnostico): bool
    {
        foreach ($diagnostico as $grupo) {
            foreach ($grupo as $i) {
                if ($i['estado'] === 'error') {
                    return false;
                }
            }
        }
        return true;
    }
}
