<?php
declare(strict_types=1);

/**
 * @file Escaneos.php
 * @brief Documentos escaneados de un trabajo y lecturas de cada página (hojas).
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Modelo;

use EvaluadorRubricas\Nucleo\AlmacenJson;
use EvaluadorRubricas\Omr\Clasificador;
use EvaluadorRubricas\Omr\DisenoHoja;

/**
 * @brief Acceso a los documentos subidos y a las hojas leídas.
 *
 * - Un **documento** es un fichero subido (un JPG o un PDF de una o varias
 *   páginas). Su ficha está en escaneos/<doc>.json y el original en
 *   escaneos/<doc>.<ext>.
 * - Una **hoja** es una página leída: hojas/<hoja>.json con las medidas OMR,
 *   las correcciones manuales y la identificación; y hojas/<hoja>.jpg con la
 *   imagen enderezada para la revisión.
 *
 * Al borrar un documento se borran sus hojas (JSON e imagen). Al «liberar
 * espacio» tras el informe se borran los originales y las imágenes, pero se
 * conservan los JSON de lectura (unos pocos KB), de modo que el informe puede
 * volver a generarse con otros pesos.
 */
final class Escaneos
{
    /**
     * @brief Constructor.
     * @param Trabajos $trabajos Modelo de trabajos (para obtener las rutas).
     */
    public function __construct(private readonly Trabajos $trabajos)
    {
    }

    // ------------------------------------------------------------------ Documentos

    /**
     * @brief Ruta de la ficha o del original de un documento.
     * @param string $u   Usuario.
     * @param string $t   Trabajo.
     * @param string $doc Documento.
     * @param string $ext Extensión (json, jpg, pdf...).
     * @return string Ruta.
     */
    public function rutaDocumento(string $u, string $t, string $doc, string $ext): string
    {
        return $this->trabajos->dir($u, $t, 'escaneos') . DIRECTORY_SEPARATOR . $doc . '.' . $ext;
    }

    /**
     * @brief Carpeta temporal con las páginas rasterizadas de un PDF pendiente de procesar.
     * @param string $u   Usuario.
     * @param string $t   Trabajo.
     * @param string $doc Documento.
     * @return string Ruta.
     */
    public function dirPaginas(string $u, string $t, string $doc): string
    {
        return $this->trabajos->dir($u, $t, 'escaneos') . DIRECTORY_SEPARATOR . $doc . '_paginas';
    }

    /**
     * @brief Lista los documentos en orden de subida.
     * @param string $u Usuario.
     * @param string $t Trabajo.
     * @return array<int, array<string, mixed>>
     */
    public function documentos(string $u, string $t): array
    {
        $r = [];
        foreach (glob($this->trabajos->dir($u, $t, 'escaneos') . DIRECTORY_SEPARATOR . '*.json') ?: [] as $f) {
            $d = AlmacenJson::leer($f, null);
            if (is_array($d) && isset($d['id'])) {
                $r[] = $d;
            }
        }
        usort($r, fn ($a, $b) => strcmp($a['id'], $b['id']));
        return $r;
    }

    /**
     * @brief Obtiene la ficha de un documento.
     * @param string $u   Usuario.
     * @param string $t   Trabajo.
     * @param string $doc Documento.
     * @return array<string, mixed>|null Ficha o null.
     */
    public function documento(string $u, string $t, string $doc): ?array
    {
        if (!AlmacenJson::idValido($doc)) {
            return null;
        }
        $d = AlmacenJson::leer($this->rutaDocumento($u, $t, $doc, 'json'), null);
        return is_array($d) ? $d : null;
    }

    /**
     * @brief Guarda la ficha de un documento.
     * @param string               $u Usuario.
     * @param string               $t Trabajo.
     * @param array<string, mixed> $d Ficha.
     */
    public function guardarDocumento(string $u, string $t, array $d): void
    {
        AlmacenJson::escribir($this->rutaDocumento($u, $t, $d['id'], 'json'), $d);
    }

    /**
     * @brief Borra un documento, su original, sus páginas temporales y todas sus hojas.
     * @param string $u   Usuario.
     * @param string $t   Trabajo.
     * @param string $doc Documento.
     */
    public function borrarDocumento(string $u, string $t, string $doc): void
    {
        $d = $this->documento($u, $t, $doc);
        if ($d === null) {
            return;
        }
        foreach ((array) ($d['hojas'] ?? []) as $h) {
            $this->borrarHoja($u, $t, (string) $h);
        }
        AlmacenJson::borrarCarpeta($this->dirPaginas($u, $t, $doc));
        @unlink($this->rutaDocumento($u, $t, $doc, (string) ($d['extension'] ?? 'jpg')));
        @unlink($this->rutaDocumento($u, $t, $doc, 'json'));
    }

    /**
     * @brief Libera espacio: borra los originales y las imágenes enderezadas, conservando las lecturas.
     * @param string $u Usuario.
     * @param string $t Trabajo.
     * @return int Bytes liberados.
     */
    public function liberarEspacio(string $u, string $t): int
    {
        $antes = tamano_carpeta($this->trabajos->dir($u, $t));
        foreach ($this->documentos($u, $t) as $d) {
            @unlink($this->rutaDocumento($u, $t, $d['id'], (string) ($d['extension'] ?? 'jpg')));
            AlmacenJson::borrarCarpeta($this->dirPaginas($u, $t, $d['id']));
            $d['original_borrado'] = date('c');
            $this->guardarDocumento($u, $t, $d);
        }
        foreach (glob($this->trabajos->dir($u, $t, 'hojas') . DIRECTORY_SEPARATOR . '*.jpg') ?: [] as $f) {
            @unlink($f);
        }
        clearstatcache();
        return max(0, $antes - tamano_carpeta($this->trabajos->dir($u, $t)));
    }

    // ------------------------------------------------------------------ Hojas

    /**
     * @brief Ruta del JSON o de la imagen de una hoja.
     * @param string $u    Usuario.
     * @param string $t    Trabajo.
     * @param string $hoja Hoja.
     * @param string $ext  json | jpg
     * @return string Ruta.
     */
    public function rutaHoja(string $u, string $t, string $hoja, string $ext): string
    {
        return $this->trabajos->dir($u, $t, 'hojas') . DIRECTORY_SEPARATOR . $hoja . '.' . $ext;
    }

    /**
     * @brief Lista todas las hojas leídas de un trabajo (orden de lectura).
     * @param string $u Usuario.
     * @param string $t Trabajo.
     * @return array<int, array<string, mixed>>
     */
    public function hojas(string $u, string $t): array
    {
        $r = [];
        foreach (glob($this->trabajos->dir($u, $t, 'hojas') . DIRECTORY_SEPARATOR . '*.json') ?: [] as $f) {
            $h = AlmacenJson::leer($f, null);
            if (is_array($h) && isset($h['id'])) {
                $r[] = $h;
            }
        }
        usort($r, fn ($a, $b) => strcmp($a['id'], $b['id']));
        return $r;
    }

    /**
     * @brief Obtiene una hoja.
     * @param string $u    Usuario.
     * @param string $t    Trabajo.
     * @param string $hoja Hoja.
     * @return array<string, mixed>|null Hoja o null.
     */
    public function hoja(string $u, string $t, string $hoja): ?array
    {
        if (!AlmacenJson::idValido($hoja)) {
            return null;
        }
        $h = AlmacenJson::leer($this->rutaHoja($u, $t, $hoja, 'json'), null);
        return is_array($h) ? $h : null;
    }

    /**
     * @brief Guarda una hoja.
     * @param string               $u Usuario.
     * @param string               $t Trabajo.
     * @param array<string, mixed> $h Hoja.
     */
    public function guardarHoja(string $u, string $t, array $h): void
    {
        AlmacenJson::escribir($this->rutaHoja($u, $t, $h['id'], 'json'), $h);
    }

    /**
     * @brief Borra una hoja (JSON e imagen).
     * @param string $u    Usuario.
     * @param string $t    Trabajo.
     * @param string $hoja Hoja.
     */
    public function borrarHoja(string $u, string $t, string $hoja): void
    {
        if (!AlmacenJson::idValido($hoja)) {
            return;
        }
        @unlink($this->rutaHoja($u, $t, $hoja, 'json'));
        @unlink($this->rutaHoja($u, $t, $hoja, 'jpg'));
    }

    /**
     * @brief Firma de las lecturas: cambia si se añaden, borran, revisan o ignoran hojas,
     *        o si cambia la lista de alumnado sin hoja o el número de grupos.
     * @param array<int, array<string, mixed>> $hojas   Hojas del trabajo.
     * @param array<string, mixed>             $trabajo Trabajo.
     * @return string Huella SHA-1.
     */
    public static function firma(array $hojas, array $trabajo): string
    {
        $partes = [];
        foreach ($hojas as $h) {
            $partes[] = [$h['id'], $h['revisado'] ?? '', !empty($h['ignorada'])];
        }
        return sha1(json_encode([$partes, $trabajo['alumnos_sin_hoja'] ?? [], (int) ($trabajo['grupos'] ?? 0)]) ?: '');
    }

    /**
     * @brief Resumen rápido de las hojas de un trabajo (para el panel y la ficha).
     * @param array<int, array<string, mixed>> $hojas   Hojas del trabajo.
     * @param array<string, mixed>             $trabajo Trabajo.
     * @return array{hojas: int, profesorado: int, alumnos: int, pendientes: int, ignoradas: int}
     */
    public static function resumen(array $hojas, array $trabajo): array
    {
        $r = ['hojas' => count($hojas), 'profesorado' => 0, 'alumnos' => 0, 'pendientes' => 0, 'ignoradas' => 0];
        $claves = [];
        foreach ($hojas as $h) {
            $i = self::interpretar($h, $trabajo);
            if ($i['ignorada']) {
                $r['ignoradas']++;
                continue;
            }
            if ($i['pendientes'] !== [] || $i['id_pendiente']) {
                $r['pendientes']++;
            }
            if ($i['tipo'] === 'profesor') {
                $r['profesorado']++;
            } elseif ($i['clave'] !== null) {
                $claves[$i['clave']] = true;
            }
        }
        foreach ((array) ($trabajo['alumnos_sin_hoja'] ?? []) as $s) {
            $claves[self::claveAlumno((int) $s['curso'], (string) $s['linea'], (int) $s['lista'])] = true;
        }
        $r['alumnos'] = count($claves);
        return $r;
    }

    // ------------------------------------------------------------------ Interpretación

    /**
     * @brief Interpreta una hoja según la rúbrica y el número de grupos del trabajo.
     *
     * Reglas:
     *  - La casilla P (o la corrección manual) indica hoja de profesorado; en ese
     *    caso se ignoran curso, línea, número y grupo.
     *  - En cada fila (grupo, aspecto) activa: una sola marca dentro de los
     *    niveles de la rúbrica es una valoración; en blanco no cuenta; varias
     *    marcas, una marca fuera de los niveles o una marca dudosa quedan
     *    pendientes de revisión hasta que el profesor las corrige.
     *  - Las correcciones manuales (fila => índice de nivel, -1 = en blanco)
     *    siempre prevalecen sobre lo leído.
     *
     * @param array<string, mixed> $hoja    Hoja guardada.
     * @param array<string, mixed> $trabajo Trabajo con su rúbrica.
     * @return array{tipo: string, curso: ?int, linea: ?string, lista: ?int, grupo: ?int,
     *               clave: ?string, valoraciones: array<int, array<int, ?int>>,
     *               pendientes: string[], id_pendiente: bool, motivo_id: string, ignorada: bool}
     */
    public static function interpretar(array $hoja, array $trabajo): array
    {
        $l = $hoja['lectura'] ?? [];
        $man = (array) ($hoja['id_manual'] ?? []);
        $cor = (array) ($hoja['correcciones'] ?? []);
        $numGrupos = (int) $trabajo['grupos'];
        $numAspectos = count($trabajo['rubrica']['aspectos']);
        $numNiveles = count($trabajo['rubrica']['niveles']);

        $profesor = array_key_exists('profesor', $man) ? (bool) $man['profesor'] : !empty($l['profesor']);
        $curso = array_key_exists('curso', $man) ? $man['curso'] : ($l['curso'] ?? null);
        $linea = array_key_exists('linea', $man) ? $man['linea'] : ($l['linea'] ?? null);
        $lista = array_key_exists('lista', $man) ? $man['lista'] : ($l['lista'] ?? null);
        $grupo = array_key_exists('grupo', $man) ? $man['grupo'] : ($l['grupo'] ?? null);

        $valoraciones = [];
        $pendientes = [];
        for ($g = 1; $g <= $numGrupos; $g++) {
            for ($a = 1; $a <= $numAspectos; $a++) {
                $i = (string) DisenoHoja::indiceFila($g, $a);
                if (array_key_exists($i, $cor)) {
                    $v = (int) $cor[$i];
                    $valoraciones[$g][$a] = ($v >= 0 && $v < $numNiveles) ? $v : null;
                    continue;
                }
                $marcas = array_map('intval', (array) ($l['marcas'][$i] ?? []));
                $conf = (string) ($l['confianza'][$i] ?? Clasificador::ALTA);
                $valoraciones[$g][$a] = null;
                if (count($marcas) === 1 && $marcas[0] < $numNiveles && $conf !== Clasificador::BAJA) {
                    $valoraciones[$g][$a] = $marcas[0];
                } elseif ($marcas !== [] || $conf === Clasificador::BAJA) {
                    $pendientes[] = $g . '-' . $a;
                }
            }
        }

        $idPendiente = false;
        $motivo = '';
        if (!$profesor) {
            $dudosos = array_diff((array) ($l['idDudoso'] ?? []), array_keys($man));
            if ($curso === null || $linea === null || $lista === null || $grupo === null) {
                $idPendiente = true;
                $motivo = 'Identificación incompleta';
            } elseif ($dudosos !== []) {
                $idPendiente = true;
                $motivo = 'Identificación dudosa (' . implode(', ', $dudosos) . ')';
            } elseif ((int) $grupo > $numGrupos) {
                $idPendiente = true;
                $motivo = "Grupo $grupo inexistente en el trabajo";
            }
        }
        $clave = (!$profesor && $curso !== null && $linea !== null && $lista !== null)
            ? self::claveAlumno((int) $curso, (string) $linea, (int) $lista) : null;

        return [
            'tipo'         => $profesor ? 'profesor' : 'alumno',
            'curso'        => $curso === null ? null : (int) $curso,
            'linea'        => $linea === null ? null : (string) $linea,
            'lista'        => $lista === null ? null : (int) $lista,
            'grupo'        => $grupo === null ? null : (int) $grupo,
            'clave'        => $clave,
            'valoraciones' => $valoraciones,
            'pendientes'   => $pendientes,
            'id_pendiente' => $idPendiente,
            'motivo_id'    => $motivo,
            'ignorada'     => !empty($hoja['ignorada']),
        ];
    }

    /**
     * @brief Identificador anónimo de un alumno: curso + línea + número de lista.
     * @param int    $curso Curso (1..6).
     * @param string $linea Línea (A..I).
     * @param int    $lista Número de lista (1..34).
     * @return string Por ejemplo "3B-07".
     */
    public static function claveAlumno(int $curso, string $linea, int $lista): string
    {
        return sprintf('%d%s-%02d', $curso, $linea, $lista);
    }

    /**
     * @brief Texto legible de un alumno.
     * @param string $clave Clave "3B-07".
     * @return string Por ejemplo "3º B · nº 7".
     */
    public static function nombreAlumno(string $clave): string
    {
        if (!preg_match('/^(\d)([A-I])-(\d{2})$/', $clave, $m)) {
            return $clave;
        }
        return $m[1] . 'º ' . $m[2] . ' · nº ' . (int) $m[3];
    }
}
