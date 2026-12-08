<?php
declare(strict_types=1);

/**
 * @file ResultadoLectura.php
 * @brief Resultado de leer una hoja: medidas brutas e interpretación.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Omr;

/**
 * @brief Datos de la lectura de una hoja, tal como se guardan en su JSON.
 *
 * Contiene los rellenos medidos de todas las burbujas, por lo que puede
 * reinterpretarse con otros umbrales (reclasificar) sin volver a procesar
 * la imagen, que es la operación lenta.
 *
 * Claves principales de @c $datos tras clasificar:
 *  - @c marcas    fila (1..120) => índices de nivel marcados (solo filas con marca).
 *  - @c confianza fila => media | baja (solo filas que no son de confianza alta).
 *  - @c avisos    fila => texto del aviso.
 *  - @c curso (int|null), @c linea (string|null), @c lista (int|null), @c grupo (int|null).
 *  - @c profesor  verdadero si está marcada la casilla P.
 *  - @c idDudoso  campos de identificación que conviene revisar.
 */
final class ResultadoLectura
{
    /**
     * @brief Constructor privado: use clasificar() o desdeArray().
     * @param array<string, mixed> $datos Datos de la lectura.
     */
    private function __construct(public array $datos)
    {
    }

    /**
     * @brief Reconstruye un resultado guardado.
     * @param array<string, mixed> $datos Datos leídos del JSON.
     * @return self Resultado.
     */
    public static function desdeArray(array $datos): self
    {
        return new self($datos);
    }

    /**
     * @brief Aplica el clasificador a los rellenos medidos.
     * @param array<string, mixed> $datos Datos con 'rellenos', 'rellenosId' y 'rellenoProfesor'.
     * @param Clasificador         $c     Clasificador con los umbrales configurados.
     * @return self Resultado interpretado.
     */
    public static function clasificar(array $datos, Clasificador $c): self
    {
        $rellenos = $datos['rellenos'];
        $todos = [];
        foreach ($rellenos as $fila) {
            foreach ($fila as $v) {
                $todos[] = (float) $v;
            }
        }
        $base = Clasificador::base($todos);
        $nivel = $c->nivelMarca($rellenos, $base);
        $c = $c->adaptado($nivel);

        $marcas = [];
        $confianza = [];
        $avisos = [];
        foreach ($rellenos as $i => $fila) {
            $r = $c->fila(array_map('floatval', $fila), $base);
            if ($r['marcadas'] !== []) {
                $marcas[(string) $i] = $r['marcadas'];
            }
            if ($r['confianza'] !== Clasificador::ALTA) {
                $confianza[(string) $i] = $r['confianza'];
                $avisos[(string) $i] = $r['aviso'];
            }
        }
        // Dos marcas claras en la misma fila también exigen revisión.
        foreach ($marcas as $i => $m) {
            if (count($m) > 1) {
                $confianza[$i] = Clasificador::BAJA;
                $avisos[$i] = 'varias marcas';
            }
        }

        $id = [];
        $idDudoso = [];
        foreach ($datos['rellenosId'] as $campo => $fila) {
            $sel = $c->seleccionUnica(array_map('floatval', $fila), $base);
            $id[$campo] = $sel['indice'];
            if ($sel['confianza'] === Clasificador::BAJA) {
                $idDudoso[] = $campo;
            }
        }

        $datos['base'] = round($base, 3);
        $datos['nivelMarca'] = round($nivel, 3);
        $datos['umbrales'] = [round($c->umbralMarca, 3), round($c->umbralDuda, 3)];
        $datos['marcas'] = $marcas;
        $datos['confianza'] = $confianza;
        $datos['avisos'] = $avisos;
        $datos['curso'] = $id['curso'] === null ? null : (int) DisenoHoja::CURSOS[$id['curso']];
        $datos['linea'] = $id['linea'] === null ? null : DisenoHoja::LINEAS[$id['linea']];
        $datos['lista'] = $id['lista'] === null ? null : $id['lista'] + 1;
        $datos['grupo'] = $id['grupo'] === null ? null : $id['grupo'] + 1;
        $datos['idDudoso'] = $idDudoso;
        $datos['profesor'] = $c->casilla((float) $datos['rellenoProfesor'], $base);
        return new self($datos);
    }

    /**
     * @brief Vuelve a interpretar los rellenos guardados con otros umbrales.
     * @param Clasificador $c Clasificador nuevo.
     * @return self Resultado reinterpretado.
     */
    public function reclasificar(Clasificador $c): self
    {
        return self::clasificar($this->datos, $c);
    }

    /**
     * @brief Homografía guardada.
     * @return Homografia Transformación hoja → imagen de trabajo.
     */
    public function homografia(): Homografia
    {
        return Homografia::desdeMatriz($this->datos['homografia']);
    }
}
