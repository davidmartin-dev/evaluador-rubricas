<?php
declare(strict_types=1);

/**
 * @file DisenoHoja.php
 * @brief Geometría de la hoja de respuestas de evaluación por rúbricas.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Única fuente de verdad sobre dónde está cada elemento de la hoja.
 *
 * La usan a la vez el generador del PDF (lo que se imprime) y el lector OMR
 * (lo que se busca en la imagen). Las coordenadas reproducen exactamente la
 * plantilla diseñada por el autor (validada para el motor OMR de
 * Corrector de Test v3): A4 vertical, medidas en milímetros, origen en la
 * esquina superior izquierda.
 *
 * Distribución:
 *  - 4 cuadrados de referencia de 7 mm (centros en 15/195 × 15/282) y un
 *    cuadrado de orientación de 4 mm en (15, 26).
 *  - Identificación: Curso (1-6), Línea (A-I), Nº de lista (1-34, en dos
 *    filas), Grupo de trabajo (1-12) y casilla Profesor (P).
 *  - 12 bloques "Grupo N" (3 filas × 4 columnas), cada uno con 10 filas
 *    (aspectos) de 5 burbujas (niveles A-E).
 *  - Burbujas de 4,6 mm; 6,2 mm entre opciones y 6,0 mm entre filas.
 */
final class DisenoHoja
{
    public const ANCHO = 210.0;  ///< Ancho del A4 (mm).
    public const ALTO  = 297.0;  ///< Alto del A4 (mm).

    public const MAX_GRUPOS   = 12; ///< Bloques de grupo impresos en la hoja.
    public const MAX_ASPECTOS = 10; ///< Filas (aspectos) de cada bloque.
    public const MAX_NIVELES  = 5;  ///< Opciones (niveles) de cada fila.
    public const LETRAS = ['A', 'B', 'C', 'D', 'E']; ///< Etiquetas de los niveles.

    public const LADO_REFERENCIA  = 7.0;          ///< Lado de los cuadrados de referencia (mm).
    public const LADO_ORIENTACION = 4.0;          ///< Lado del cuadrado de orientación (mm).
    public const ORIENTACION      = [15.0, 26.0]; ///< Centro del cuadrado de orientación (mm).

    public const RADIO_BURBUJA = 2.3; ///< Radio de las burbujas (mm).

    /** @brief x del centro de la opción A de cada columna de bloques (mm). */
    public const X_BLOQUES = [34.5, 76.5, 117.5, 159.5];
    /** @brief y del centro de la primera fila de cada fila de bloques (mm). */
    public const Y_BLOQUES = [74.0, 140.0, 206.0];
    public const PASO_FILA   = 6.0; ///< Distancia entre filas de un bloque (mm).
    public const PASO_OPCION = 6.2; ///< Distancia entre opciones (mm).

    /** @brief Paso horizontal de las burbujas de identificación (mm). */
    public const PASO_ID = 7.0;
    public const X_ID = 70.8;            ///< x de la primera burbuja de Curso, Lista y Grupo.
    public const Y_CURSO = 32.7;         ///< y de la fila Curso / Línea.
    public const X_LINEA = 127.2;        ///< x de la primera burbuja de Línea.
    public const Y_LISTA_1 = 40.82;      ///< y de la fila de números de lista 1-17.
    public const Y_LISTA_2 = 47.83;      ///< y de la fila de números de lista 18-34.
    public const Y_GRUPO = 57.83;        ///< y de la fila Grupo de trabajo.
    public const PROFESOR = [182.8, 57.85]; ///< Centro de la casilla Profesor (P).

    public const CURSOS = ['1', '2', '3', '4', '5', '6'];                     ///< Etiquetas de curso.
    public const LINEAS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'];      ///< Etiquetas de línea.
    public const MAX_LISTA = 34;                                              ///< Mayor número de lista.
    public const POR_FILA_LISTA = 17;                                         ///< Números por fila.

    /** @brief Campos de identificación que se leen de la hoja. */
    public const CAMPOS_ID = ['curso', 'linea', 'lista', 'grupo'];

    /**
     * @brief Centros de las cuatro marcas de referencia.
     * @return array<int, array{0: float, 1: float}> Orden: sup. izq., sup. der., inf. der., inf. izq.
     */
    public static function referencias(): array
    {
        return [[15.0, 15.0], [195.0, 15.0], [195.0, 282.0], [15.0, 282.0]];
    }

    /**
     * @brief Centro de la primera opción (A) de un aspecto de un grupo.
     * @param int $grupo   Grupo evaluado (1..12).
     * @param int $aspecto Aspecto (1..10).
     * @return array{0: float, 1: float} Coordenadas (mm).
     */
    public static function inicioFila(int $grupo, int $aspecto): array
    {
        $columna = ($grupo - 1) % 4;
        $filaBloque = intdiv($grupo - 1, 4);
        return [self::X_BLOQUES[$columna], self::Y_BLOQUES[$filaBloque] + ($aspecto - 1) * self::PASO_FILA];
    }

    /**
     * @brief Centro de una burbuja de valoración.
     * @param int $grupo   Grupo evaluado (1..12).
     * @param int $aspecto Aspecto (1..10).
     * @param int $nivel   Índice del nivel (0 = A .. 4 = E).
     * @return array{0: float, 1: float} Coordenadas (mm).
     */
    public static function burbuja(int $grupo, int $aspecto, int $nivel): array
    {
        [$x, $y] = self::inicioFila($grupo, $aspecto);
        return [$x + $nivel * self::PASO_OPCION, $y];
    }

    /**
     * @brief Centros de las 5 burbujas de una fila.
     * @param int $grupo   Grupo evaluado (1..12).
     * @param int $aspecto Aspecto (1..10).
     * @return array<int, array{0: float, 1: float}>
     */
    public static function fila(int $grupo, int $aspecto): array
    {
        $r = [];
        for ($n = 0; $n < self::MAX_NIVELES; $n++) {
            $r[] = self::burbuja($grupo, $aspecto, $n);
        }
        return $r;
    }

    /**
     * @brief Índice lineal de una fila (1..120), usado como clave en los JSON.
     * @param int $grupo   Grupo (1..12).
     * @param int $aspecto Aspecto (1..10).
     * @return int (grupo - 1) × 10 + aspecto.
     */
    public static function indiceFila(int $grupo, int $aspecto): int
    {
        return ($grupo - 1) * self::MAX_ASPECTOS + $aspecto;
    }

    /**
     * @brief Centros de las burbujas de un campo de identificación.
     *
     * El número de lista se devuelve como un único campo de 34 burbujas
     * (17 en la primera fila y 17 en la segunda).
     *
     * @param string $campo curso | linea | lista | grupo
     * @return array<int, array{0: float, 1: float}>
     * @throws \InvalidArgumentException Si el campo no existe.
     */
    public static function burbujasId(string $campo): array
    {
        $puntos = [];
        switch ($campo) {
            case 'curso':
                foreach (self::CURSOS as $i => $_) {
                    $puntos[] = [self::X_ID + $i * self::PASO_ID, self::Y_CURSO];
                }
                break;
            case 'linea':
                foreach (self::LINEAS as $i => $_) {
                    $puntos[] = [self::X_LINEA + $i * self::PASO_ID, self::Y_CURSO];
                }
                break;
            case 'lista':
                for ($i = 0; $i < self::MAX_LISTA; $i++) {
                    $fila = intdiv($i, self::POR_FILA_LISTA);
                    $puntos[] = [self::X_ID + ($i % self::POR_FILA_LISTA) * self::PASO_ID, $fila ? self::Y_LISTA_2 : self::Y_LISTA_1];
                }
                break;
            case 'grupo':
                for ($i = 0; $i < self::MAX_GRUPOS; $i++) {
                    $puntos[] = [self::X_ID + $i * self::PASO_ID, self::Y_GRUPO];
                }
                break;
            default:
                throw new \InvalidArgumentException("Campo de identificación desconocido: $campo");
        }
        return $puntos;
    }

    /**
     * @brief Etiquetas visibles de un campo de identificación.
     * @param string $campo curso | linea | lista | grupo
     * @return string[] Etiquetas en el orden de las burbujas.
     */
    public static function etiquetasId(string $campo): array
    {
        return match ($campo) {
            'curso' => self::CURSOS,
            'linea' => self::LINEAS,
            'lista' => array_map('strval', range(1, self::MAX_LISTA)),
            'grupo' => array_map('strval', range(1, self::MAX_GRUPOS)),
            default => [],
        };
    }
}
