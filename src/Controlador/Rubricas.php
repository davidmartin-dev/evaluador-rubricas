<?php
declare(strict_types=1);

/**
 * @file Rubricas.php
 * @brief Editor de rúbricas: borrador, confirmación, reapertura y propuesta como modelo.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Controlador;

use EvaluadorRubricas\Modelo\Rubrica;
use EvaluadorRubricas\Nucleo\AlmacenJson;
use EvaluadorRubricas\Nucleo\Sesion;

/**
 * @brief Acciones de la rúbrica de un trabajo.
 *
 * La edición se hace en el navegador (assets/js/editor-rubrica.js) y se envía
 * en JSON a guardar(). Mientras la rúbrica está en «borrador» no se pueden
 * subir escaneos; al confirmarla queda «definitiva» y bloqueada.
 */
final class Rubricas extends Base
{
    /**
     * @brief Editor (si está en borrador) o vista de la rúbrica definitiva.
     */
    public function editor(): void
    {
        $usuario = $this->requerirUsuario();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        $definitiva = ($t['rubrica_estado'] ?? 'borrador') === 'definitiva';
        $niveles = AlmacenJson::leer(ER_RAIZ . '/recursos/niveles.json', ['escalas' => [], 'valores' => [], 'consejos' => []]);
        $modelos = array_map(fn ($m) => ['id' => $m['id'], 'origen' => $m['origen'], 'rubrica' => $m['rubrica']], $this->app->modelos->importables());
        $this->pagina($definitiva ? 'rubricas/ver' : 'rubricas/editor', [
            'titulo'   => 'Rúbrica · ' . $t['titulo'],
            'trabajo'  => $t,
            'hayHojas' => $this->app->escaneos->hojas($usuario, $t['id']) !== [],
            'datosEditor' => [
                'rubrica'  => $t['rubrica'],
                'escalas'  => $niveles['escalas'] ?? [],
                'valores'  => $niveles['valores'] ?? [],
                'consejos' => $niveles['consejos'] ?? [],
                'modelos'  => $modelos,
                'limites'  => [
                    'minNiveles' => Rubrica::MIN_NIVELES, 'maxNiveles' => Rubrica::MAX_NIVELES,
                    'minAspectos' => Rubrica::MIN_ASPECTOS, 'maxAspectos' => Rubrica::MAX_ASPECTOS,
                    'minPeso' => Rubrica::MIN_PESO, 'maxPeso' => Rubrica::MAX_PESO,
                    'nivelesEducativos' => Rubrica::NIVELES_EDUCATIVOS,
                ],
                'urlGuardar' => url('rubricas/guardar', ['t' => $t['id']]),
                'urlFicha'   => url('trabajos/ver', ['t' => $t['id']]),
            ],
        ]);
    }

    /**
     * @brief Guarda la rúbrica enviada en JSON como borrador o la confirma.
     *
     * Cuerpo esperado: {"rubrica": {...}, "accion": "borrador" | "confirmar"}.
     * Responde {"ok": bool, "errores": [], "estado": "...", "aviso": "..."}.
     */
    public function guardar(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        if (($t['rubrica_estado'] ?? 'borrador') === 'definitiva') {
            $this->json(['ok' => false, 'errores' => ['La rúbrica ya es definitiva. Reábrala para modificarla.']]);
        }
        $cuerpo = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($cuerpo)) {
            $this->json(['ok' => false, 'errores' => ['Datos no válidos.']], 400);
        }
        $rubrica = Rubrica::normalizar($cuerpo['rubrica'] ?? []);
        $confirmar = ($cuerpo['accion'] ?? '') === 'confirmar';
        $errores = $confirmar ? Rubrica::errores($rubrica) : [];
        if ($errores !== []) {
            $t['rubrica'] = $rubrica;
            $this->app->trabajos->guardar($usuario, $t);
            $this->json(['ok' => false, 'errores' => $errores, 'estado' => 'borrador', 'aviso' => 'Borrador guardado, pero la rúbrica no puede confirmarse todavía.']);
        }
        $t['rubrica'] = $rubrica;
        if ($confirmar) {
            $t['rubrica_estado'] = 'definitiva';
            $t['rubrica_confirmada'] = date('c');
            Sesion::mensaje('exito', 'Rúbrica confirmada como definitiva. Ya puede descargar la plantilla adaptada y subir los escaneos.');
        }
        $this->app->trabajos->guardar($usuario, $t);
        $this->json(['ok' => true, 'errores' => [], 'estado' => $t['rubrica_estado'],
            'aviso' => $confirmar ? 'Rúbrica confirmada.' : 'Borrador guardado a las ' . date('H:i') . '.',
            'ir' => $confirmar ? url('trabajos/ver', ['t' => $t['id']]) : null]);
    }

    /**
     * @brief Vuelve a poner la rúbrica en borrador (solo si no hay escaneos).
     */
    public function reabrir(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        if ($this->app->escaneos->hojas($usuario, $t['id']) !== []) {
            Sesion::mensaje('error', 'No se puede modificar la rúbrica porque ya hay hojas escaneadas. Elimínelas antes.');
        } else {
            $t['rubrica_estado'] = 'borrador';
            $t['informe'] = null;
            $this->app->trabajos->guardar($usuario, $t);
            Sesion::mensaje('info', 'La rúbrica vuelve a estar en borrador.');
            $this->redirigir(url('rubricas/editor', ['t' => $t['id']]));
        }
        $this->redirigir(url('trabajos/ver', ['t' => $t['id']]));
    }

    /**
     * @brief Propone la rúbrica definitiva como modelo (pendiente de revisión por un administrador).
     */
    public function proponer(): void
    {
        $usuario = $this->requerirUsuario();
        $this->requerirPost();
        $t = $this->trabajoDe($usuario, $this->texto('t'));
        if (($t['rubrica_estado'] ?? '') !== 'definitiva') {
            Sesion::mensaje('error', 'Solo se pueden proponer rúbricas confirmadas.');
        } elseif (!empty($t['propuesta_modelo'])) {
            Sesion::mensaje('info', 'Esta rúbrica ya se propuso como modelo el ' . formato_fecha($t['propuesta_modelo']) . '.');
        } else {
            $this->app->modelos->proponer($t['rubrica'], $usuario, Sesion::nombre());
            $t['propuesta_modelo'] = date('c');
            $this->app->trabajos->guardar($usuario, $t);
            Sesion::mensaje('exito', 'Rúbrica propuesta como modelo. Aparecerá entre los modelos importables cuando la apruebe un administrador.');
        }
        $this->redirigir(url('rubricas/editor', ['t' => $t['id']]));
    }
}
