<?php
declare(strict_types=1);

/**
 * @file Modelos.php
 * @brief Rúbricas modelo importables y propuestas pendientes de revisión.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Modelo;

use EvaluadorRubricas\Nucleo\AlmacenJson;

/**
 * @brief Catálogo de rúbricas modelo.
 *
 * Tres orígenes:
 *  - **Predefinidos**: ficheros JSON de la carpeta modelos/ de la aplicación
 *    (se distribuyen con el código y no se modifican desde la web).
 *  - **Aprobados**: storage/modelos/aprobados/<id>.json, propuestos por el
 *    profesorado y confirmados por un administrador.
 *  - **Propuestas**: storage/modelos/propuestas/<id>.json, pendientes de revisión.
 *    No aparecen como importables hasta que se aprueban.
 */
final class Modelos
{
    /**
     * @brief Constructor.
     * @param string $dirPredefinidos Carpeta modelos/ de la aplicación.
     * @param string $dirAlmacen      Carpeta storage/modelos.
     */
    public function __construct(private readonly string $dirPredefinidos, private readonly string $dirAlmacen)
    {
    }

    /**
     * @brief Lee todos los JSON de una carpeta.
     * @param string $dir    Carpeta.
     * @param string $origen predefinido | aprobado | propuesta
     * @return array<int, array<string, mixed>> Modelos con 'id', 'origen' y 'rubrica'.
     */
    private function leerCarpeta(string $dir, string $origen): array
    {
        $r = [];
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $f) {
            $m = AlmacenJson::leer($f, null);
            if (!is_array($m) || !isset($m['rubrica'])) {
                continue;
            }
            $m['id'] = basename($f, '.json');
            $m['origen'] = $origen;
            $m['rubrica'] = Rubrica::normalizar($m['rubrica']);
            $r[] = $m;
        }
        return $r;
    }

    /**
     * @brief Modelos que el profesorado puede importar (predefinidos + aprobados).
     * @return array<int, array<string, mixed>> Ordenados por nivel educativo y título.
     */
    public function importables(): array
    {
        $r = array_merge(
            $this->leerCarpeta($this->dirPredefinidos, 'predefinido'),
            $this->leerCarpeta($this->dirAlmacen . DIRECTORY_SEPARATOR . 'aprobados', 'aprobado')
        );
        usort($r, fn ($a, $b) => [$a['rubrica']['nivel_educativo'], $a['rubrica']['titulo']] <=> [$b['rubrica']['nivel_educativo'], $b['rubrica']['titulo']]);
        return $r;
    }

    /**
     * @brief Propuestas pendientes de revisión.
     * @return array<int, array<string, mixed>> Ordenadas por fecha.
     */
    public function propuestas(): array
    {
        $r = $this->leerCarpeta($this->dirAlmacen . DIRECTORY_SEPARATOR . 'propuestas', 'propuesta');
        usort($r, fn ($a, $b) => strcmp((string) ($a['propuesto'] ?? ''), (string) ($b['propuesto'] ?? '')));
        return $r;
    }

    /**
     * @brief Modelos aprobados por la administración.
     * @return array<int, array<string, mixed>>
     */
    public function aprobados(): array
    {
        return $this->leerCarpeta($this->dirAlmacen . DIRECTORY_SEPARATOR . 'aprobados', 'aprobado');
    }

    /**
     * @brief Busca un modelo importable por su identificador.
     * @param string $origen predefinido | aprobado
     * @param string $id     Identificador (nombre del fichero sin extensión).
     * @return array<string, mixed>|null Modelo o null.
     */
    public function obtener(string $origen, string $id): ?array
    {
        if (!preg_match('/^[a-z0-9_-]{1,60}$/', $id)) {
            return null;
        }
        foreach (match ($origen) {
            'predefinido' => $this->leerCarpeta($this->dirPredefinidos, 'predefinido'),
            'aprobado'    => $this->aprobados(),
            'propuesta'   => $this->propuestas(),
            default       => [],
        } as $m) {
            if ($m['id'] === $id) {
                return $m;
            }
        }
        return null;
    }

    /**
     * @brief Registra la propuesta de un profesor.
     * @param array<string, mixed> $rubrica Rúbrica confirmada.
     * @param string               $autor   Usuario que la propone.
     * @param string               $nombre  Nombre visible del autor.
     * @return string Identificador de la propuesta.
     */
    public function proponer(array $rubrica, string $autor, string $nombre): string
    {
        $id = AlmacenJson::idTemporal();
        AlmacenJson::escribir($this->dirAlmacen . DIRECTORY_SEPARATOR . 'propuestas' . DIRECTORY_SEPARATOR . $id . '.json', [
            'rubrica'   => $rubrica,
            'autor'     => $autor,
            'nombre'    => $nombre,
            'propuesto' => date('c'),
        ]);
        return $id;
    }

    /**
     * @brief Aprueba una propuesta: pasa a ser un modelo importable.
     * @param string                    $id      Identificador de la propuesta.
     * @param string                    $revisor Administrador que la aprueba.
     * @param array<string, mixed>|null $rubrica Rúbrica corregida por el administrador (null = sin cambios).
     * @throws \InvalidArgumentException Si la propuesta no existe.
     */
    public function aprobar(string $id, string $revisor, ?array $rubrica = null): void
    {
        $m = $this->obtener('propuesta', $id) ?? throw new \InvalidArgumentException('La propuesta no existe.');
        $datos = [
            'rubrica'   => $rubrica ?? $m['rubrica'],
            'autor'     => $m['autor'] ?? '',
            'nombre'    => $m['nombre'] ?? '',
            'propuesto' => $m['propuesto'] ?? '',
            'aprobado'  => date('c'),
            'revisor'   => $revisor,
        ];
        AlmacenJson::escribir($this->dirAlmacen . DIRECTORY_SEPARATOR . 'aprobados' . DIRECTORY_SEPARATOR . $id . '.json', $datos);
        @unlink($this->dirAlmacen . DIRECTORY_SEPARATOR . 'propuestas' . DIRECTORY_SEPARATOR . $id . '.json');
    }

    /**
     * @brief Rechaza una propuesta o retira un modelo aprobado.
     * @param string $origen propuesta | aprobado
     * @param string $id     Identificador.
     */
    public function eliminar(string $origen, string $id): void
    {
        if (!preg_match('/^[a-z0-9_-]{1,60}$/', $id) || !in_array($origen, ['propuesta', 'aprobado'], true)) {
            return;
        }
        $sub = $origen === 'propuesta' ? 'propuestas' : 'aprobados';
        @unlink($this->dirAlmacen . DIRECTORY_SEPARATOR . $sub . DIRECTORY_SEPARATOR . $id . '.json');
    }
}
