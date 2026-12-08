<?php
declare(strict_types=1);

/**
 * @file Escaneos.php
 * @brief Subida y procesado de escaneos, revisión manual de hojas y alumnado sin hoja.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Modelo\Escaneos as ModeloEscaneos;
use EvaluadorRubricas\Nucleo\Sesion;
use EvaluadorRubricas\Omr\DisenoHoja;
use EvaluadorRubricas\Omr\ErrorLectura;
use EvaluadorRubricas\Servicio\Anotador;

/**
 * @brief Sección «Escaneos» de un trabajo con la rúbrica definitiva.
 */
final class Escaneos extends Base
{
    /**
     * @brief Carga un trabajo con la rúbrica definitiva o responde con error.
     * @param string $usuario Usuario.
     * @return array<string, mixed> Trabajo.
     */
    private function trabajoDefinitivo(string $usuario): array
    {
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        if (($t['rubrica_estado'] ?? '') !== 'definitiva') {
            if ($this->esAjax()) {
                $this->json(['ok' => false, 'error' => 'Confirme primero la rúbrica como definitiva.'], 400);
            }
            Sesion::mensaje('error', 'Confirme primero la rúbrica como definitiva.');
            $this->redirigir(url('rubricas/editor', ['t' => $t['id']]));
        }
        return $t;
    }

    /**
     * @brief Recibe UN fichero (JPG/PNG o PDF) y lo guarda; responde con el número de páginas.
     */
    public function subir(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDefinitivo($usuario);
        $f = $_FILES['fichero'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $codigo = is_array($f) ? (int) $f['error'] : UPLOAD_ERR_NO_FILE;
            $this->json(['ok' => false, 'error' => match ($codigo) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El fichero supera el tamaño máximo permitido por el servidor.',
                UPLOAD_ERR_NO_FILE => 'No se ha recibido ningún fichero.',
                default => 'Error al recibir el fichero (código ' . $codigo . ').',
            }]);
        }
        if ($f['size'] > (int) $this->app->config->get('tam_max_mb') * 1024 * 1024) {
            $this->json(['ok' => false, 'error' => 'El fichero es demasiado grande.']);
        }
        $cuota = (int) $this->app->config->get('cuota_mb');
        if ($cuota > 0 && $this->app->trabajos->espacioUsuario($usuario) + $f['size'] > $cuota * 1024 * 1024) {
            $this->json(['ok' => false, 'error' => "Ha alcanzado su cuota de espacio ($cuota MB). Libere espacio en trabajos finalizados."]);
        }
        @set_time_limit(300);
        try {
            $doc = $this->app->procesador()->recibir($usuario, $t['id'], $f['tmp_name'], (string) $f['name']);
        } catch (ErrorLectura $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        $this->json(['ok' => true, 'documento' => $doc['id'], 'nombre' => $doc['nombre'], 'paginas' => $doc['paginas']]);
    }

    /**
     * @brief Lee una página de un documento ya subido (parámetros d y p).
     */
    public function procesar(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDefinitivo($usuario);
        @set_time_limit(120);
        $r = $this->app->procesador()->procesarPagina($usuario, $t['id'], $this->texto('d'), (int) $this->texto('p', '1'), $t);
        $this->json($r);
    }

    /**
     * @brief Elimina un documento con sus hojas y lecturas.
     */
    public function borrar(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $ids = array_filter(array_map('strval', (array) ($_POST['d'] ?? [])));
        foreach ($ids as $d) {
            $this->app->escaneos->borrarDocumento($usuario, $t['id'], $d);
        }
        Sesion::mensaje('exito', count($ids) === 1 ? 'Documento eliminado.' : count($ids) . ' documentos eliminados.');
        $this->redirigir(url('trabajos/ver', ['t' => $t['id']]) . '#escaneos');
    }

    /**
     * @brief Pantalla de revisión de una hoja: imagen anotada, identificación y valoraciones.
     */
    public function hoja(): void
    {
        $usuario = $this->requerirUsuario();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $todas = $this->app->escaneos->hojas($usuario, $t['id']);
        $h = $this->app->escaneos->hoja($usuario, $t['id'], $this->texto('h'));
        if ($h === null) {
            Sesion::mensaje('error', 'La hoja no existe.');
            $this->redirigir(url('trabajos/ver', ['t' => $t['id']]));
        }
        $ids = array_column($todas, 'id');
        $pos = array_search($h['id'], $ids, true);
        // Siguiente hoja con algo pendiente (para revisar en cadena).
        $siguientePendiente = null;
        for ($i = 1; $i <= count($todas); $i++) {
            $o = $todas[($pos + $i) % count($todas)];
            $io = ModeloEscaneos::interpretar($o, $t);
            if ($o['id'] !== $h['id'] && !$io['ignorada'] && ($io['pendientes'] !== [] || $io['id_pendiente'])) {
                $siguientePendiente = $o['id'];
                break;
            }
        }
        $this->pagina('escaneos/hoja', [
            'titulo'      => 'Revisar hoja · ' . ($h['archivo'] ?? $h['id']),
            'trabajo'     => $t,
            'hoja'        => $h,
            'interpretacion' => ModeloEscaneos::interpretar($h, $t),
            'hayImagen'   => is_file($this->app->escaneos->rutaHoja($usuario, $t['id'], $h['id'], 'jpg')),
            'anterior'    => $pos > 0 ? $ids[$pos - 1] : null,
            'siguiente'   => $pos !== false && $pos < count($ids) - 1 ? $ids[$pos + 1] : null,
            'siguientePendiente' => $siguientePendiente,
            'posicion'    => $pos + 1,
            'total'       => count($ids),
        ]);
    }

    /**
     * @brief Guarda la revisión manual de una hoja.
     *
     * Se guarda como corrección cada fila cuyo valor elegido difiere de lo
     * leído automáticamente o que estaba pendiente de revisión. Las filas sin
     * cambios siguen dependiendo de la lectura (así una reinterpretación con
     * otros umbrales sigue teniendo efecto sobre ellas).
     */
    public function guardarHoja(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $h = $this->app->escaneos->hoja($usuario, $t['id'], $this->texto('h'));
        if ($h === null) {
            $this->redirigir(url('trabajos/ver', ['t' => $t['id']]));
        }
        // Identificación manual: solo se guarda lo que difiere de lo leído.
        $l = $h['lectura'];
        $man = [];
        $profesor = !empty($_POST['profesor']);
        if ($profesor !== (bool) $l['profesor']) {
            $man['profesor'] = $profesor;
        }
        $campos = [
            'curso' => fn ($v) => in_array($v, DisenoHoja::CURSOS, true) ? (int) $v : null,
            'linea' => fn ($v) => in_array($v, DisenoHoja::LINEAS, true) ? $v : null,
            'lista' => fn ($v) => ctype_digit($v) && (int) $v >= 1 && (int) $v <= DisenoHoja::MAX_LISTA ? (int) $v : null,
            'grupo' => fn ($v) => ctype_digit($v) && (int) $v >= 1 && (int) $v <= (int) $t['grupos'] ? (int) $v : null,
        ];
        foreach ($campos as $campo => $validar) {
            $v = $validar($this->texto($campo));
            if ($v !== ($l[$campo] ?? null) || in_array($campo, (array) ($l['idDudoso'] ?? []), true)) {
                $man[$campo] = $v;
            }
        }
        $h['id_manual'] = (object) $man;

        // Valoraciones: se comparan con la interpretación automática (sin correcciones).
        $automatica = ModeloEscaneos::interpretar(array_merge($h, ['correcciones' => []]), $t);
        $enviadas = (array) ($_POST['v'] ?? []);
        $numNiveles = count($t['rubrica']['niveles']);
        $cor = [];
        for ($g = 1; $g <= (int) $t['grupos']; $g++) {
            for ($a = 1; $a <= count($t['rubrica']['aspectos']); $a++) {
                $valor = (string) ($enviadas[$g][$a] ?? '');
                $nuevo = ($valor === '' || $valor === '-1') ? null : max(0, min($numNiveles - 1, (int) $valor));
                $leido = $automatica['valoraciones'][$g][$a] ?? null;
                $pendiente = in_array("$g-$a", $automatica['pendientes'], true);
                if ($nuevo !== $leido || $pendiente) {
                    $cor[(string) DisenoHoja::indiceFila($g, $a)] = $nuevo ?? -1;
                }
            }
        }
        $h['correcciones'] = (object) $cor;
        $h['ignorada'] = !empty($_POST['ignorada']);
        $h['revisado'] = date('c');
        $this->app->escaneos->guardarHoja($usuario, $t['id'], $h);
        Sesion::mensaje('exito', 'Revisión guardada.');
        $destino = $this->texto('ir');
        $this->redirigir($destino !== '' && preg_match('/^[a-z0-9-]{4,40}$/', $destino)
            ? url('escaneos/hoja', ['t' => $t['id'], 'h' => $destino])
            : url('escaneos/hoja', ['t' => $t['id'], 'h' => $h['id']]));
    }

    /**
     * @brief Imagen enderezada de una hoja, con anotaciones si se pide (a=1).
     */
    public function imagen(): void
    {
        $usuario = $this->requerirUsuario();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $h = $this->app->escaneos->hoja($usuario, $t['id'], $this->texto('h'));
        $ruta = $h ? $this->app->escaneos->rutaHoja($usuario, $t['id'], $h['id'], 'jpg') : '';
        if ($h === null || !is_file($ruta)) {
            http_response_code(404);
            exit;
        }
        if ($this->texto('a') === '1') {
            $this->enviar(Anotador::anotar($ruta, $h, $t), 'image/jpeg', $h['id'] . '.jpg', false);
        }
        $this->enviar($ruta, 'image/jpeg', $h['id'] . '.jpg', false, true);
    }

    /**
     * @brief Añade o quita alumnado que no entregó hoja (para que reciba la nota de su grupo).
     */
    public function sinHoja(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $lista = (array) ($t['alumnos_sin_hoja'] ?? []);
        if ($this->texto('accion') === 'quitar') {
            $i = (int) $this->texto('i', '-1');
            if (isset($lista[$i])) {
                array_splice($lista, $i, 1);
                Sesion::mensaje('exito', 'Alumno quitado de la lista.');
            }
        } else {
            $curso = $this->texto('curso');
            $linea = $this->texto('linea');
            $num = (int) $this->texto('lista');
            $grupo = (int) $this->texto('grupo');
            if (!in_array($curso, DisenoHoja::CURSOS, true) || !in_array($linea, DisenoHoja::LINEAS, true)
                || $num < 1 || $num > DisenoHoja::MAX_LISTA || $grupo < 1 || $grupo > (int) $t['grupos']) {
                Sesion::mensaje('error', 'Datos del alumno no válidos.');
            } else {
                $clave = ModeloEscaneos::claveAlumno((int) $curso, $linea, $num);
                $lista = array_values(array_filter($lista, fn ($s) => ModeloEscaneos::claveAlumno((int) $s['curso'], $s['linea'], (int) $s['lista']) !== $clave));
                $lista[] = ['curso' => (int) $curso, 'linea' => $linea, 'lista' => $num, 'grupo' => $grupo];
                Sesion::mensaje('exito', 'Alumno ' . ModeloEscaneos::nombreAlumno($clave) . ' añadido al grupo ' . $grupo . '.');
            }
        }
        $t['alumnos_sin_hoja'] = array_values($lista);
        $this->app->trabajos->guardar($usuario, $t);
        $this->redirigir(url('trabajos/ver', ['t' => $t['id']]) . '#sin-hoja');
    }

    /**
     * @brief Reinterpreta todas las lecturas con los umbrales actuales.
     */
    public function reclasificar(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $n = $this->app->procesador()->reclasificar($usuario, $t['id']);
        Sesion::mensaje('exito', "$n hoja(s) reinterpretada(s) con los umbrales actuales. Las correcciones manuales se conservan.");
        $this->redirigir(url('trabajos/ver', ['t' => $t['id']]) . '#escaneos');
    }
}
