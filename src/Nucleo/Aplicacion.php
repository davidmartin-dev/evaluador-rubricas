<?php
declare(strict_types=1);

/**
 * @file Aplicacion.php
 * @brief Contenedor de servicios y enrutador de la aplicación web.
 *
 * @author    David Martín Pascual
 * @copyright CC BY-SA 4.0
 */

namespace EvaluadorRubricas\Nucleo;

use EvaluadorRubricas\Controlador;
use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Modelo\Modelos;
use EvaluadorRubricas\Modelo\Trabajos;
use EvaluadorRubricas\Modelo\Usuarios;
use EvaluadorRubricas\Servicio\Procesador;

/**
 * @brief Punto central: crea los modelos y dirige cada petición a su controlador.
 *
 * Todas las peticiones entran por public/index.php con el parámetro @c r (ruta).
 * Solo se aceptan las rutas de la lista blanca RUTAS: nunca se incluye un
 * fichero a partir de lo que llega en la URL.
 */
final class Aplicacion
{
    /** @brief Lista blanca de rutas: ruta => [controlador, método]. */
    private const RUTAS = [
        ''                        => [Controlador\Trabajos::class, 'panel'],
        'instalar'                => [Controlador\Instalacion::class, 'instalar'],
        'entrar'                  => [Controlador\Acceso::class, 'entrar'],
        'salir'                   => [Controlador\Acceso::class, 'salir'],
        'perfil'                  => [Controlador\Acceso::class, 'perfil'],
        'admin/usuarios'          => [Controlador\Admin::class, 'usuarios'],
        'admin/usuario-crear'     => [Controlador\Admin::class, 'crearUsuario'],
        'admin/usuario-editar'    => [Controlador\Admin::class, 'editarUsuario'],
        'admin/usuario-borrar'    => [Controlador\Admin::class, 'borrarUsuario'],
        'admin/modelos'           => [Controlador\Admin::class, 'modelos'],
        'admin/modelo-ver'        => [Controlador\Admin::class, 'verModelo'],
        'admin/modelo-aprobar'    => [Controlador\Admin::class, 'aprobarModelo'],
        'admin/modelo-eliminar'   => [Controlador\Admin::class, 'eliminarModelo'],
        'admin/configuracion'     => [Controlador\Admin::class, 'configuracion'],
        'admin/diagnostico'       => [Controlador\Admin::class, 'diagnostico'],
        'trabajos/nuevo'          => [Controlador\Trabajos::class, 'nuevo'],
        'trabajos/ver'            => [Controlador\Trabajos::class, 'ver'],
        'trabajos/editar'         => [Controlador\Trabajos::class, 'editar'],
        'trabajos/borrar'         => [Controlador\Trabajos::class, 'borrar'],
        'rubricas/editor'         => [Controlador\Rubricas::class, 'editor'],
        'rubricas/guardar'        => [Controlador\Rubricas::class, 'guardar'],
        'rubricas/reabrir'        => [Controlador\Rubricas::class, 'reabrir'],
        'rubricas/proponer'       => [Controlador\Rubricas::class, 'proponer'],
        'escaneos/subir'          => [Controlador\Escaneos::class, 'subir'],
        'escaneos/procesar'       => [Controlador\Escaneos::class, 'procesar'],
        'escaneos/borrar'         => [Controlador\Escaneos::class, 'borrar'],
        'escaneos/hoja'           => [Controlador\Escaneos::class, 'hoja'],
        'escaneos/guardar-hoja'   => [Controlador\Escaneos::class, 'guardarHoja'],
        'escaneos/imagen'         => [Controlador\Escaneos::class, 'imagen'],
        'escaneos/sin-hoja'       => [Controlador\Escaneos::class, 'sinHoja'],
        'escaneos/reclasificar'   => [Controlador\Escaneos::class, 'reclasificar'],
        'informes/generar'        => [Controlador\Informes::class, 'generar'],
        'informes/descargar'      => [Controlador\Informes::class, 'descargar'],
        'informes/liberar'        => [Controlador\Informes::class, 'liberar'],
        'documentos/plantilla'    => [Controlador\Documentos::class, 'plantilla'],
        'documentos/rubrica'      => [Controlador\Documentos::class, 'rubrica'],
    ];

    public readonly Config $config;     ///< Configuración general.
    public readonly Vista $vista;       ///< Motor de plantillas.
    public readonly Usuarios $usuarios; ///< Cuentas de usuario.
    public readonly Trabajos $trabajos; ///< Trabajos de evaluación.
    public readonly Escaneos $escaneos; ///< Documentos y hojas leídas.
    public readonly Modelos $modelos;   ///< Rúbricas modelo.

    /**
     * @brief Crea los servicios.
     * @param string $almacen       Carpeta de datos.
     * @param string $dirPlantillas Carpeta de plantillas HTML.
     */
    public function __construct(public readonly string $almacen, string $dirPlantillas)
    {
        $this->config = new Config($almacen);
        $this->vista = new Vista($dirPlantillas);
        $this->usuarios = new Usuarios($almacen . DIRECTORY_SEPARATOR . 'usuarios.json');
        $this->trabajos = new Trabajos($almacen . DIRECTORY_SEPARATOR . 'datos');
        $this->escaneos = new Escaneos($this->trabajos);
        $this->modelos = new Modelos(ER_RAIZ . DIRECTORY_SEPARATOR . 'modelos', $almacen . DIRECTORY_SEPARATOR . 'modelos');
    }

    /**
     * @brief Procesador de escaneos.
     * @return Procesador
     */
    public function procesador(): Procesador
    {
        return new Procesador($this->config, $this->escaneos, $this->dirTemporal());
    }

    /**
     * @brief Carpeta de temporales (storage/tmp o la del sistema).
     * @return string Ruta escribible.
     */
    public function dirTemporal(): string
    {
        $dir = $this->almacen . DIRECTORY_SEPARATOR . 'tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return is_dir($dir) && is_writable($dir) ? $dir : sys_get_temp_dir();
    }

    /**
     * @brief Atiende la petición actual.
     */
    public function ejecutar(): void
    {
        $this->cabecerasSeguridad();
        Sesion::iniciar();
        $ruta = trim((string) ($_GET['r'] ?? ''), '/');

        if (!$this->config->instalada() && $ruta !== 'instalar') {
            header('Location: ' . url('instalar'));
            return;
        }
        if (!isset(self::RUTAS[$ruta])) {
            http_response_code(404);
            echo $this->vista->pagina('error', ['titulo' => 'Página no encontrada', 'mensaje' => 'La dirección solicitada no existe.']);
            return;
        }
        [$clase, $metodo] = self::RUTAS[$ruta];
        try {
            (new $clase($this))->$metodo();
        } catch (Controlador\Redireccion $r) {
            header('Location: ' . $r->destino);
        } catch (Controlador\Prohibido $e) {
            http_response_code(403);
            echo $this->vista->pagina('error', ['titulo' => 'Acceso denegado', 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('[Evaluador de Rúbricas] ' . $e);
            http_response_code(500);
            echo $this->vista->pagina('error', [
                'titulo'  => 'Se ha producido un error',
                'mensaje' => ER_DEPURAR ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
                                        : 'No se pudo completar la operación. Consulte el registro de errores del servidor.',
            ]);
        }
    }

    /**
     * @brief Cabeceras HTTP de seguridad (CSP sin scripts en línea, anti-iframe, nosniff...).
     */
    private function cabecerasSeguridad(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'self'");
    }
}
