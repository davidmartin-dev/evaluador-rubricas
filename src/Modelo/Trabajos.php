<?php
declare(strict_types=1);

/**
 * @file Trabajos.php
 * @brief Trabajos de evaluación de cada profesor (carpetas y trabajo.json).
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Modelo;

use EvaluadorRubricas\Nucleo\AlmacenJson;
use EvaluadorRubricas\Omr\DisenoHoja;

/**
 * @brief Alta, lectura, modificación y borrado de trabajos.
 *
 * Estructura en disco:
 * @verbatim
 * datos/<usuario>/<trabajo>/
 *   ├── trabajo.json      datos, rúbrica, alumnado sin hoja y configuración del informe
 *   ├── escaneos/         documentos subidos (JPG/PDF) y su ficha <doc>.json
 *   ├── hojas/            lectura de cada página <hoja>.json y su imagen enderezada <hoja>.jpg
 *   └── informe.pdf       último informe generado
 * @endverbatim
 *
 * Estados de un trabajo (calculados, no guardados):
 *  - @c diseno     la rúbrica está en borrador.
 *  - @c cargando   la rúbrica es definitiva y se están cargando escaneos.
 *  - @c finalizado el informe está generado, al día y descargado al menos una vez.
 */
final class Trabajos
{
    public const ESTADO_DISENO = 'diseno';         ///< Diseño de la rúbrica.
    public const ESTADO_CARGANDO = 'cargando';     ///< Cargando imágenes.
    public const ESTADO_FINALIZADO = 'finalizado'; ///< Informe finalizado.

    public const MIN_GRUPOS = 1;                      ///< Mínimo de grupos de trabajo.
    public const MAX_GRUPOS = DisenoHoja::MAX_GRUPOS; ///< Máximo de grupos de trabajo.
    public const GRUPOS_DEFECTO = 6;                  ///< Grupos por defecto.

    /**
     * @brief Constructor.
     * @param string $dirDatos Carpeta storage/datos.
     */
    public function __construct(private readonly string $dirDatos)
    {
    }

    /**
     * @brief Carpeta de un usuario.
     * @param string $usuario Nombre de usuario.
     * @return string Ruta.
     */
    public function dirUsuario(string $usuario): string
    {
        return $this->dirDatos . DIRECTORY_SEPARATOR . $usuario;
    }

    /**
     * @brief Carpeta de un trabajo (o de una subcarpeta suya).
     * @param string $usuario Nombre de usuario.
     * @param string $id      Identificador del trabajo.
     * @param string $sub     Subcarpeta opcional (escaneos, hojas).
     * @return string Ruta.
     */
    public function dir(string $usuario, string $id, string $sub = ''): string
    {
        return $this->dirUsuario($usuario) . DIRECTORY_SEPARATOR . $id . ($sub !== '' ? DIRECTORY_SEPARATOR . $sub : '');
    }

    /**
     * @brief Lista los trabajos de un usuario, del más reciente al más antiguo.
     * @param string $usuario Nombre de usuario.
     * @return array<int, array<string, mixed>>
     */
    public function listar(string $usuario): array
    {
        $r = [];
        foreach (glob($this->dirUsuario($usuario) . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'trabajo.json') ?: [] as $f) {
            $t = AlmacenJson::leer($f, null);
            if (is_array($t) && isset($t['id'])) {
                $r[] = $t;
            }
        }
        usort($r, fn ($a, $b) => strcmp((string) ($b['modificado'] ?? ''), (string) ($a['modificado'] ?? '')));
        return $r;
    }

    /**
     * @brief Obtiene un trabajo.
     * @param string $usuario Nombre de usuario.
     * @param string $id      Identificador del trabajo.
     * @return array<string, mixed>|null Trabajo o null si no existe o el identificador no es válido.
     */
    public function obtener(string $usuario, string $id): ?array
    {
        if (!AlmacenJson::idValido($id)) {
            return null;
        }
        $t = AlmacenJson::leer($this->dir($usuario, $id) . DIRECTORY_SEPARATOR . 'trabajo.json', null);
        return is_array($t) ? $t : null;
    }

    /**
     * @brief Crea un trabajo nuevo con una rúbrica vacía en borrador.
     * @param string $usuario     Nombre de usuario.
     * @param string $titulo      Título.
     * @param string $descripcion Descripción.
     * @param int    $grupos      Número de grupos (1..12).
     * @return array<string, mixed> Trabajo creado.
     * @throws \InvalidArgumentException Si el título está vacío.
     */
    public function crear(string $usuario, string $titulo, string $descripcion, int $grupos): array
    {
        $titulo = mb_substr(trim($titulo), 0, 120);
        if ($titulo === '') {
            throw new \InvalidArgumentException('El título es obligatorio.');
        }
        $id = AlmacenJson::nuevoId();
        $ahora = date('c');
        $t = [
            'id'               => $id,
            'titulo'           => $titulo,
            'descripcion'      => mb_substr(trim($descripcion), 0, 2000),
            'grupos'           => max(self::MIN_GRUPOS, min(self::MAX_GRUPOS, $grupos)),
            'creado'           => $ahora,
            'modificado'       => $ahora,
            'rubrica'          => Rubrica::nueva() + [],
            'rubrica_estado'   => 'borrador',
            'propuesta_modelo' => null,
            'alumnos_sin_hoja' => [],
            'informe'          => null,
            'config_informe'   => null,
        ];
        $t['rubrica']['titulo'] = $titulo;
        $this->guardar($usuario, $t);
        return $t;
    }

    /**
     * @brief Guarda un trabajo (actualiza la fecha de modificación).
     * @param string               $usuario Nombre de usuario.
     * @param array<string, mixed> $t       Trabajo.
     */
    public function guardar(string $usuario, array $t): void
    {
        $t['modificado'] = date('c');
        AlmacenJson::escribir($this->dir($usuario, $t['id']) . DIRECTORY_SEPARATOR . 'trabajo.json', $t);
    }

    /**
     * @brief Borra un trabajo con todos sus escaneos, lecturas e informe.
     * @param string $usuario Nombre de usuario.
     * @param string $id      Identificador del trabajo.
     */
    public function borrar(string $usuario, string $id): void
    {
        if (AlmacenJson::idValido($id)) {
            AlmacenJson::borrarCarpeta($this->dir($usuario, $id));
        }
    }

    /**
     * @brief Ruta del informe PDF de un trabajo.
     * @param string $usuario Nombre de usuario.
     * @param string $id      Identificador del trabajo.
     * @return string Ruta de informe.pdf.
     */
    public function rutaInforme(string $usuario, string $id): string
    {
        return $this->dir($usuario, $id) . DIRECTORY_SEPARATOR . 'informe.pdf';
    }

    /**
     * @brief Estado calculado de un trabajo.
     * @param array<string, mixed> $t     Trabajo.
     * @param string               $firma Firma actual de las lecturas (ver Hojas::firma()).
     * @return string diseno | cargando | finalizado
     */
    public static function estado(array $t, string $firma): string
    {
        if (($t['rubrica_estado'] ?? 'borrador') !== 'definitiva') {
            return self::ESTADO_DISENO;
        }
        $inf = $t['informe'] ?? null;
        if (is_array($inf) && !empty($inf['descargado']) && ($inf['firma'] ?? '') === $firma) {
            return self::ESTADO_FINALIZADO;
        }
        return self::ESTADO_CARGANDO;
    }

    /**
     * @brief Texto visible de un estado.
     * @param string $estado diseno | cargando | finalizado
     * @return string Etiqueta.
     */
    public static function etiquetaEstado(string $estado): string
    {
        return match ($estado) {
            self::ESTADO_DISENO     => 'Diseño rúbrica',
            self::ESTADO_CARGANDO   => 'Cargando imágenes',
            self::ESTADO_FINALIZADO => 'Informe finalizado',
            default                 => $estado,
        };
    }

    /**
     * @brief Espacio ocupado por todos los datos de un usuario.
     * @param string $usuario Nombre de usuario.
     * @return int Bytes.
     */
    public function espacioUsuario(string $usuario): int
    {
        return tamano_carpeta($this->dirUsuario($usuario));
    }

    /**
     * @brief Borra todos los datos de un usuario (al eliminar su cuenta).
     * @param string $usuario Nombre de usuario.
     */
    public function borrarUsuario(string $usuario): void
    {
        AlmacenJson::borrarCarpeta($this->dirUsuario($usuario));
    }
}
