<?php
/**
 * @file trabajos/ver.php
 * @brief Ficha de un trabajo: datos, rúbrica, escaneos, alumnado sin hoja e informe.
 *
 * Variables: $trabajo, $estado, $documentos, $hojas, $interpretadas, $repetidas, $resumen,
 *            $informe, $hayInforme, $informeAlDia, $maxSubida, $espacio.
 */
use EvaluadorRubricas\Modelo\Escaneos;
use EvaluadorRubricas\Modelo\Trabajos;
use EvaluadorRubricas\Omr\DisenoHoja;

$t = $trabajo;
$definitiva = ($t['rubrica_estado'] ?? '') === 'definitiva';
$hojasPorId = [];
foreach ($hojas as $h) {
    $hojasPorId[$h['id']] = $h;
}
$originalesBorrados = $documentos && !array_filter($documentos, fn ($d) => empty($d['original_borrado']));
?>
<div class="cabecera-pagina">
  <div>
    <p class="miga"><a href="<?= e(url()) ?>">← Mis trabajos</a></p>
    <h1><?= e($t['titulo']) ?> <span class="estado estado--<?= e($estado) ?>"><?= e(Trabajos::etiquetaEstado($estado)) ?></span></h1>
  </div>
  <div class="acciones">
    <a class="boton" href="<?= e(url('trabajos/editar', ['t' => $t['id']])) ?>">Editar datos</a>
    <form method="post" action="<?= e(url('trabajos/borrar', ['t' => $t['id']])) ?>" data-confirmar="¿Eliminar el trabajo con su rúbrica, escaneos e informe? No se puede deshacer.">
      <?= campo_csrf() ?><button class="boton boton--peligro" type="submit">Eliminar</button>
    </form>
  </div>
</div>

<ol class="progreso" aria-label="Fases del trabajo">
  <li class="<?= $definitiva ? 'hecho' : 'actual' ?>">1. Diseño de la rúbrica</li>
  <li class="<?= !$definitiva ? '' : ($hojas ? 'hecho' : 'actual') ?>">2. Carga de escaneos</li>
  <li class="<?= $estado === Trabajos::ESTADO_FINALIZADO ? 'hecho' : ($hojas ? 'actual' : '') ?>">3. Informe</li>
</ol>

<section class="tarjeta">
  <?php if (trim((string) $t['descripcion']) !== ''): ?><p><?= nl2br(e($t['descripcion'])) ?></p><?php endif; ?>
  <dl class="cifras cifras--anchas">
    <div><dt>Grupos</dt><dd><?= (int) $t['grupos'] ?></dd></div>
    <div><dt>Rúbrica</dt><dd><?= count($t['rubrica']['aspectos']) ?> × <?= count($t['rubrica']['niveles']) ?></dd></div>
    <div><dt>Plantillas escaneadas</dt><dd><?= (int) $resumen['hojas'] ?></dd></div>
    <div><dt>Profesorado</dt><dd><?= (int) $resumen['profesorado'] ?></dd></div>
    <div><dt>Alumnos</dt><dd><?= (int) $resumen['alumnos'] ?></dd></div>
    <div><dt>Por revisar</dt><dd class="<?= $resumen['pendientes'] ? 'texto-aviso' : '' ?>"><?= (int) $resumen['pendientes'] ?></dd></div>
    <div><dt>Espacio</dt><dd><?= e(formato_bytes($espacio)) ?></dd></div>
  </dl>
</section>

<section class="tarjeta" id="rubrica">
  <div class="cabecera-seccion">
    <h2>Rúbrica: <?= e($t['rubrica']['titulo'] ?: 'sin título') ?> <span class="estado estado--<?= $definitiva ? 'cargando' : 'diseno' ?>"><?= $definitiva ? 'Definitiva' : 'Borrador' ?></span></h2>
    <div class="acciones">
      <a class="boton <?= $definitiva ? '' : 'boton--primario' ?>" href="<?= e(url('rubricas/editor', ['t' => $t['id']])) ?>"><?= $definitiva ? 'Ver rúbrica' : 'Editar rúbrica' ?></a>
      <?php if ($definitiva): ?>
        <a class="boton" href="<?= e(url('documentos/rubrica', ['t' => $t['id']])) ?>" target="_blank" rel="noopener">Rúbrica en PDF</a>
        <a class="boton boton--primario" href="<?= e(url('documentos/plantilla', ['t' => $t['id']])) ?>" target="_blank" rel="noopener">Plantilla adaptada (PDF)</a>
        <a class="boton" href="<?= e(url('documentos/plantilla')) ?>" target="_blank" rel="noopener">Plantilla genérica</a>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!$definitiva): ?>
    <p>La rúbrica está en borrador. Confírmela como definitiva para poder imprimir la plantilla adaptada y subir los escaneos.</p>
  <?php else: ?>
    <p class="texto-pequeno">La plantilla adaptada solo muestra los <?= (int) $t['grupos'] ?> grupos, <?= count($t['rubrica']['aspectos']) ?> aspectos y <?= count($t['rubrica']['niveles']) ?> niveles de este trabajo; la genérica tiene las burbujas en las mismas posiciones y también se puede usar.
      Cada alumno marca su curso, línea, número de lista y grupo; el profesorado marca la casilla <strong>P</strong>.</p>
  <?php endif; ?>
</section>

<?php if ($definitiva): ?>
<section class="tarjeta" id="escaneos">
  <div class="cabecera-seccion">
    <h2>Escaneos</h2>
    <?php if ($hojas): ?>
    <form method="post" action="<?= e(url('escaneos/reclasificar', ['t' => $t['id']])) ?>" data-confirmar="¿Reinterpretar todas las lecturas con los umbrales actuales de la configuración? Las correcciones manuales se conservan.">
      <?= campo_csrf() ?><button class="boton boton--pequeno" type="submit">Reinterpretar lecturas</button>
    </form>
    <?php endif; ?>
  </div>

  <?php if ($originalesBorrados): ?>
    <div class="aviso aviso--info"><span>Los escaneos originales se eliminaron para ahorrar espacio. Las lecturas se conservan: puede regenerar el informe con otros pesos, pero no revisar las imágenes.</span></div>
  <?php endif; ?>

  <div class="subida" data-subir="<?= e(url('escaneos/subir', ['t' => $t['id']])) ?>" data-procesar="<?= e(url('escaneos/procesar', ['t' => $t['id']])) ?>"
       data-csrf="<?= e(\EvaluadorRubricas\Nucleo\Sesion::tokenCsrf()) ?>" data-max="<?= (int) $maxSubida ?>">
    <div class="subida__zona" data-zona tabindex="0">
      <p><strong>Arrastre aquí las imágenes JPG o los PDF escaneados</strong> (una o varias páginas por fichero)</p>
      <p>
        <label class="boton boton--primario">Elegir ficheros<input type="file" data-ficheros multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" hidden></label>
        <label class="boton">Elegir una carpeta<input type="file" data-ficheros webkitdirectory multiple hidden></label>
      </p>
      <p class="texto-pequeno">Máximo <?= e(formato_bytes($maxSubida)) ?> por fichero. Las marcas de cada página se leen en el momento de subirla.</p>
    </div>
    <div class="subida__progreso" data-progreso hidden>
      <progress value="0" max="1"></progress>
      <span data-progreso-texto></span>
    </div>
    <ul class="registro" data-registro aria-live="polite"></ul>
    <p data-recargar hidden><a class="boton" href="<?= e(url('trabajos/ver', ['t' => $t['id']])) ?>#escaneos">Actualizar la lista</a></p>
  </div>

  <?php if ($documentos): ?>
  <form method="post" action="<?= e(url('escaneos/borrar', ['t' => $t['id']])) ?>" data-confirmar="¿Eliminar los documentos seleccionados con sus lecturas?">
    <?= campo_csrf() ?>
    <div class="tabla-contenedor">
    <table class="tabla tabla--escaneos">
      <thead><tr><th><input type="checkbox" data-seleccionar-todo aria-label="Seleccionar todos"></th><th>Documento</th><th>Hojas leídas</th><th class="num">Tamaño</th><th>Subido</th></tr></thead>
      <tbody>
      <?php foreach ($documentos as $d): ?>
        <tr>
          <td><input type="checkbox" name="d[]" value="<?= e($d['id']) ?>" data-seleccionable aria-label="Seleccionar <?= e($d['nombre']) ?>"></td>
          <td><strong><?= e($d['nombre']) ?></strong><br><span class="texto-pequeno"><?= strtoupper(e($d['extension'])) ?> · <?= (int) $d['paginas'] ?> pág.<?= !empty($d['original_borrado']) ? ' · original eliminado' : '' ?>
            <?= (int) $d['procesadas'] < (int) $d['paginas'] ? ' · <strong class="texto-aviso">procesadas ' . (int) $d['procesadas'] . ' de ' . (int) $d['paginas'] . '</strong>' : '' ?></span></td>
          <td>
            <ul class="hojas">
            <?php foreach ((array) $d['hojas'] as $hid):
                if (!isset($interpretadas[$hid])) { continue; }
                $i = $interpretadas[$hid];
                $pend = count($i['pendientes']) + ($i['id_pendiente'] ? 1 : 0);
                $txt = $i['tipo'] === 'profesor' ? 'Profesorado' : ($i['clave'] ? Escaneos::nombreAlumno($i['clave']) . ' · G' . ($i['grupo'] ?? '?') : 'Sin identificar');
                $pag = $hojasPorId[$hid]['pagina'] ?? null; ?>
              <li class="<?= $i['ignorada'] ? 'ignorada' : ($pend ? 'pendiente' : 'correcta') ?><?= isset($repetidas[$hid]) ? ' repetida' : '' ?>">
                <a href="<?= e(url('escaneos/hoja', ['t' => $t['id'], 'h' => $hid])) ?>"><?= $pag ? 'p' . (int) $pag . ': ' : '' ?><?= e($txt) ?></a>
                <?php if ($i['ignorada']): ?><span class="etiqueta">ignorada</span>
                <?php elseif ($pend): ?><span class="etiqueta etiqueta--aviso"><?= $pend ?> por revisar</span><?php endif; ?>
                <?php if (isset($repetidas[$hid])): ?><span class="etiqueta etiqueta--opcional" title="Hay otra hoja posterior del mismo alumno: se usa la última">repetida</span><?php endif; ?>
                <?php if (!empty($hojasPorId[$hid]['revisado'])): ?><span class="etiqueta etiqueta--ok">revisada</span><?php endif; ?>
              </li>
            <?php endforeach; ?>
            <?php foreach ((array) $d['errores'] as $err): ?>
              <li class="error">p<?= (int) $err['pagina'] ?>: <?= e($err['mensaje']) ?></li>
            <?php endforeach; ?>
            </ul>
          </td>
          <td class="num"><?= e(formato_bytes((int) $d['tamano'])) ?></td>
          <td class="texto-pequeno"><?= e(formato_fecha($d['subido'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <div class="acciones"><button class="boton boton--peligro" type="submit" data-requiere-seleccion>Eliminar seleccionados</button></div>
  </form>
  <?php endif; ?>
</section>

<section class="tarjeta" id="sin-hoja">
  <h2>Alumnado sin hoja</h2>
  <p class="texto-pequeno">Si un alumno no entregó su hoja pero formó parte de un grupo evaluado, añádalo aquí para que reciba la nota de su grupo.</p>
  <?php if (!empty($t['alumnos_sin_hoja'])): ?>
    <ul class="lista-simple">
    <?php foreach ($t['alumnos_sin_hoja'] as $i => $s): ?>
      <li><?= e(Escaneos::nombreAlumno(Escaneos::claveAlumno((int) $s['curso'], $s['linea'], (int) $s['lista']))) ?> · grupo <?= (int) $s['grupo'] ?>
        <form method="post" action="<?= e(url('escaneos/sin-hoja', ['t' => $t['id']])) ?>" class="en-linea">
          <?= campo_csrf() ?><input type="hidden" name="accion" value="quitar"><input type="hidden" name="i" value="<?= (int) $i ?>">
          <button class="boton boton--enlace" type="submit">Quitar</button>
        </form>
      </li>
    <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <form method="post" action="<?= e(url('escaneos/sin-hoja', ['t' => $t['id']])) ?>" class="formulario rejilla-5">
    <?= campo_csrf() ?><input type="hidden" name="accion" value="anadir">
    <label>Curso<select name="curso"><?php foreach (DisenoHoja::CURSOS as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></label>
    <label>Línea<select name="linea"><?php foreach (DisenoHoja::LINEAS as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></label>
    <label>Nº lista<input type="number" name="lista" min="1" max="<?= DisenoHoja::MAX_LISTA ?>" required></label>
    <label>Grupo<input type="number" name="grupo" min="1" max="<?= (int) $t['grupos'] ?>" required></label>
    <div class="acciones alinear-abajo"><button class="boton" type="submit">Añadir</button></div>
  </form>
</section>

<?php if ($hojas || !empty($t['alumnos_sin_hoja'])): ?>
<section class="tarjeta" id="informe">
  <h2>Informe</h2>
  <?php if (!$hayInforme): ?>
    <p>Todavía no se ha generado el informe.</p>
  <?php else: ?>
    <?php if (!$informeAlDia): ?>
      <div class="aviso aviso--aviso" role="alert"><span><strong>El informe está desactualizado:</strong> la lista de plantillas escaneadas (o sus revisiones) ha cambiado desde que se generó. Vuelva a generarlo.</span></div>
    <?php endif; ?>
    <p>Generado el <?= e(formato_fecha($informe['generado'])) ?> · <?= e(formato_bytes((int) ($informe['tamano'] ?? 0))) ?>
      · <?= (int) ($informe['alumnos'] ?? 0) ?> alumnos · media <?= e(formato_nota($informe['media'] ?? null, (int) ($informe['config']['decimales'] ?? 2))) ?>
      <?= !empty($informe['descargado']) ? '· descargado por primera vez el ' . e(formato_fecha($informe['descargado'])) : '· <strong>aún no descargado</strong>' ?></p>
  <?php endif; ?>
  <?php if ($resumen['pendientes'] > 0): ?>
    <p class="texto-aviso">Hay <?= (int) $resumen['pendientes'] ?> hoja(s) con valoraciones o identificación por revisar. Puede generar el informe igualmente: las valoraciones dudosas no cuentan.</p>
  <?php endif; ?>
  <div class="acciones">
    <a class="boton boton--primario" href="<?= e(url('informes/generar', ['t' => $t['id']])) ?>"><?= $hayInforme ? 'Regenerar informe' : 'Generar informe' ?></a>
    <?php if ($hayInforme): ?>
      <a class="boton" href="<?= e(url('informes/descargar', ['t' => $t['id']])) ?>">Descargar PDF</a>
      <a class="boton" href="<?= e(url('informes/descargar', ['t' => $t['id'], 'ver' => 1])) ?>" target="_blank" rel="noopener">Ver en el navegador</a>
    <?php endif; ?>
  </div>
  <?php if ($hayInforme && !empty($informe['descargado']) && !$originalesBorrados): ?>
    <form method="post" action="<?= e(url('informes/liberar', ['t' => $t['id']])) ?>" class="liberar"
          data-confirmar="Se eliminarán los ficheros escaneados y las imágenes de revisión. Las lecturas se conservan y podrá regenerar el informe, pero no revisar las hojas. ¿Continuar?">
      <?= campo_csrf() ?>
      <p class="texto-pequeno">El informe ya se ha descargado: si no necesita revisar más hojas, puede eliminar los escaneos para ahorrar espacio.</p>
      <button class="boton boton--peligro" type="submit">Eliminar escaneos y liberar espacio</button>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php endif; ?>
