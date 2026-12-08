<?php
declare(strict_types=1);

/**
 * @file Rubrica.php
 * @brief Validación y normalización de rúbricas.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Modelo;

use EvaluadorRubricas\Omr\DisenoHoja;

/**
 * @brief Reglas de una rúbrica y conversión desde los datos que envía el editor.
 *
 * Estructura de una rúbrica (JSON):
 * @code
 * {
 *   "titulo": "Exposición oral en grupo",
 *   "nivel_educativo": "ESO",                     // Primaria | ESO | Bachillerato/FP
 *   "niveles":  [ {"titulo": "Iniciado", "valor": 1}, ... ],          // 2..5, A = primero
 *   "aspectos": [ {"titulo": "Claridad", "peso": 2,                    // 3..10, peso 1..10
 *                  "descriptores": ["...", "...", ...]} ]             // uno por nivel
 * }
 * @endcode
 *
 * Los límites vienen de la hoja de respuestas: 10 filas por grupo y 5 burbujas
 * (A-E) por fila.
 */
final class Rubrica
{
    public const MIN_NIVELES = 2;                          ///< Mínimo de niveles de desempeño.
    public const MAX_NIVELES = DisenoHoja::MAX_NIVELES;    ///< Máximo de niveles (burbujas A-E).
    public const MIN_ASPECTOS = 3;                         ///< Mínimo de aspectos a evaluar.
    public const MAX_ASPECTOS = DisenoHoja::MAX_ASPECTOS;  ///< Máximo de aspectos (filas por grupo).
    public const MIN_PESO = 1;                             ///< Peso mínimo de un aspecto.
    public const MAX_PESO = 10;                            ///< Peso máximo de un aspecto.
    /** @brief Niveles educativos admitidos. */
    public const NIVELES_EDUCATIVOS = ['Primaria', 'ESO', 'Bachillerato/FP'];

    /**
     * @brief Rúbrica vacía de partida (4 niveles «Basada en el aprendizaje», 3 aspectos).
     * @return array<string, mixed> Rúbrica en borrador.
     */
    public static function nueva(): array
    {
        $niveles = [];
        foreach (['Novel', 'Aprendiz', 'Avanzado', 'Experto'] as $i => $t) {
            $niveles[] = ['titulo' => $t, 'valor' => $i + 1];
        }
        $aspectos = [];
        for ($i = 1; $i <= self::MIN_ASPECTOS; $i++) {
            $aspectos[] = ['titulo' => '', 'peso' => 1, 'descriptores' => array_fill(0, 4, '')];
        }
        return ['titulo' => '', 'nivel_educativo' => 'ESO', 'niveles' => $niveles, 'aspectos' => $aspectos];
    }

    /**
     * @brief Limpia y recorta los datos recibidos del editor (no lanza errores).
     *
     * Ajusta longitudes, convierte números, limita el número de niveles y
     * aspectos y hace que cada aspecto tenga exactamente un descriptor por nivel.
     *
     * @param mixed $datos Datos decodificados del JSON enviado.
     * @return array<string, mixed> Rúbrica normalizada.
     */
    public static function normalizar(mixed $datos): array
    {
        $d = is_array($datos) ? $datos : [];
        $texto = fn (mixed $v, int $max): string => mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) (is_scalar($v) ? $v : '')) ?? ''), 0, $max);

        $niveles = [];
        foreach (array_slice(is_array($d['niveles'] ?? null) ? array_values($d['niveles']) : [], 0, self::MAX_NIVELES) as $n) {
            $niveles[] = [
                'titulo' => $texto($n['titulo'] ?? '', 40),
                'valor'  => round(max(0.0, min(1000.0, a_decimal($n['valor'] ?? 0))), 2),
            ];
        }
        $numNiveles = count($niveles);

        $aspectos = [];
        foreach (array_slice(is_array($d['aspectos'] ?? null) ? array_values($d['aspectos']) : [], 0, self::MAX_ASPECTOS) as $a) {
            $desc = is_array($a['descriptores'] ?? null) ? array_values($a['descriptores']) : [];
            $descriptores = [];
            for ($i = 0; $i < $numNiveles; $i++) {
                $descriptores[] = $texto($desc[$i] ?? '', 400);
            }
            $aspectos[] = [
                'titulo'       => $texto($a['titulo'] ?? '', 80),
                'peso'         => max(self::MIN_PESO, min(self::MAX_PESO, (int) ($a['peso'] ?? 1))),
                'descriptores' => $descriptores,
            ];
        }
        $nivelEd = (string) ($d['nivel_educativo'] ?? 'ESO');
        return [
            'titulo'          => $texto($d['titulo'] ?? '', 120),
            'nivel_educativo' => in_array($nivelEd, self::NIVELES_EDUCATIVOS, true) ? $nivelEd : 'ESO',
            'niveles'         => $niveles,
            'aspectos'        => $aspectos,
        ];
    }

    /**
     * @brief Comprueba que una rúbrica puede confirmarse como definitiva.
     * @param array<string, mixed> $r Rúbrica normalizada.
     * @return string[] Lista de errores (vacía si es válida).
     */
    public static function errores(array $r): array
    {
        $e = [];
        if (trim((string) $r['titulo']) === '') {
            $e[] = 'Falta el título de la rúbrica.';
        }
        $n = count($r['niveles']);
        if ($n < self::MIN_NIVELES || $n > self::MAX_NIVELES) {
            $e[] = 'La rúbrica debe tener entre ' . self::MIN_NIVELES . ' y ' . self::MAX_NIVELES . ' niveles de desempeño.';
        }
        $valores = [];
        foreach ($r['niveles'] as $i => $nivel) {
            if (trim($nivel['titulo']) === '') {
                $e[] = 'Falta el título del nivel ' . ($i + 1) . '.';
            }
            $valores[] = (float) $nivel['valor'];
        }
        if ($valores !== [] && max($valores) <= 0) {
            $e[] = 'Al menos un nivel debe tener un valor mayor que 0.';
        }
        if (count(array_unique(array_map('strval', $valores))) !== count($valores)) {
            $e[] = 'Cada nivel debe tener un valor distinto.';
        }
        $a = count($r['aspectos']);
        if ($a < self::MIN_ASPECTOS || $a > self::MAX_ASPECTOS) {
            $e[] = 'La rúbrica debe tener entre ' . self::MIN_ASPECTOS . ' y ' . self::MAX_ASPECTOS . ' aspectos.';
        }
        foreach ($r['aspectos'] as $i => $asp) {
            if (trim($asp['titulo']) === '') {
                $e[] = 'Falta el título del aspecto ' . ($i + 1) . '.';
            }
        }
        return $e;
    }

    /**
     * @brief Descriptores vacíos (no impiden confirmar, pero se avisa).
     * @param array<string, mixed> $r Rúbrica normalizada.
     * @return int Número de celdas sin descripción.
     */
    public static function descriptoresVacios(array $r): int
    {
        $n = 0;
        foreach ($r['aspectos'] as $a) {
            foreach ($a['descriptores'] as $d) {
                $n += trim($d) === '' ? 1 : 0;
            }
        }
        return $n;
    }

    /**
     * @brief Valor máximo de los niveles (100 % de un aspecto).
     * @param array<string, mixed> $r Rúbrica.
     * @return float Valor máximo (al menos un valor positivo).
     */
    public static function valorMaximo(array $r): float
    {
        $v = array_map(fn ($n) => (float) $n['valor'], $r['niveles']);
        return $v === [] ? 1.0 : max(0.000001, max($v));
    }
}
