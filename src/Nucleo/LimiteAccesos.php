<?php
declare(strict_types=1);

/**
 * @file LimiteAccesos.php
 * @brief Bloqueo temporal tras varios intentos fallidos de inicio de sesión.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Nucleo;

/**
 * @brief Limita los intentos fallidos de acceso por dirección IP.
 *
 * Cinco fallos en quince minutos bloquean esa IP durante quince minutos.
 * Las IP se guardan cifradas con SHA-256 (no se conservan en claro).
 */
final class LimiteAccesos
{
    /** @brief Fallos permitidos dentro de la ventana. */
    private const MAX_FALLOS = 5;
    /** @brief Ventana de tiempo en segundos. */
    private const VENTANA = 900;

    /**
     * @brief Constructor.
     * @param string $fichero Ruta de accesos.json.
     */
    public function __construct(private readonly string $fichero)
    {
    }

    /**
     * @brief Indica si una IP está bloqueada.
     * @param string $ip Dirección IP.
     * @return bool Verdadero si ha superado el número de fallos.
     */
    public function bloqueado(string $ip): bool
    {
        return count($this->fallosRecientes($ip)) >= self::MAX_FALLOS;
    }

    /**
     * @brief Anota un intento fallido.
     * @param string $ip Dirección IP.
     */
    public function registrarFallo(string $ip): void
    {
        $datos = $this->limpiar((array) AlmacenJson::leer($this->fichero, []));
        $datos[hash('sha256', $ip)][] = time();
        AlmacenJson::escribir($this->fichero, $datos);
    }

    /**
     * @brief Borra los fallos de una IP (tras un acceso correcto).
     * @param string $ip Dirección IP.
     */
    public function reiniciar(string $ip): void
    {
        $datos = $this->limpiar((array) AlmacenJson::leer($this->fichero, []));
        unset($datos[hash('sha256', $ip)]);
        AlmacenJson::escribir($this->fichero, $datos);
    }

    /**
     * @brief Fallos de una IP dentro de la ventana.
     * @param string $ip Dirección IP.
     * @return int[] Marcas de tiempo.
     */
    private function fallosRecientes(string $ip): array
    {
        $datos = $this->limpiar((array) AlmacenJson::leer($this->fichero, []));
        return $datos[hash('sha256', $ip)] ?? [];
    }

    /**
     * @brief Elimina los fallos antiguos.
     * @param array<string, int[]> $datos Fallos por IP.
     * @return array<string, int[]> Fallos dentro de la ventana.
     */
    private function limpiar(array $datos): array
    {
        $limite = time() - self::VENTANA;
        foreach ($datos as $clave => $marcas) {
            $datos[$clave] = array_values(array_filter((array) $marcas, fn ($t) => $t > $limite));
            if ($datos[$clave] === []) {
                unset($datos[$clave]);
            }
        }
        return $datos;
    }
}
