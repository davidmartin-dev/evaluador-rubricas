<?php
/**
 * @file trabajos/panel.php
 * @brief Panel principal del profesor. Variables: $filas (trabajo, estado, resumen), $espacio, $cuota.
 */
use EvaluadorRubricas\Modelo\Trabajos;
?>
<div class="cabecera-pagina">
  <h1>Mis trabajos de evaluación</h1>
  <div class="acciones">
    <a class="boton" href="<?= e(url('documentos/plantilla')) ?>" target="_blank" rel="noopener">Plantilla genérica en blanco (PDF)</a>
    <a class="boton boton--primario" href="<?= e(url('trabajos/nuevo')) ?>">+ Nuevo trabajo</a>
  </div>
</div>
<p class="texto-pequeno">Espacio ocupado: <?= e(formato_bytes($espacio)) ?><?= $cuota > 0 ? ' de ' . $cuota . ' MB' : '' ?></p>

<?php if (!$filas): ?>
  <section class="tarjeta vacio">
    <h2>Todavía no hay trabajos</h2>
    <p>Un trabajo reúne la rúbrica, las hojas escaneadas de una actividad en grupo y su informe.</p>
    <ol class="pasos">
      <li>Cree el trabajo indicando el título y el número de grupos.</li>
      <li>Diseñe la rúbrica (o importe un modelo) y confírmela.</li>
      <li>Imprima la plantilla, que el alumnado y el profesorado la rellenen y escanéela.</li>
      <li>Suba los escaneos y genere el informe en PDF.</li>
    </ol>
    <a class="boton boton--primario" href="<?= e(url('trabajos/nuevo')) ?>">Crear el primer trabajo</a>
  </section>
<?php else: ?>
  <div class="tarjetas">
  <?php foreach ($filas as $f): $t = $f['trabajo']; $r = $f['resumen']; ?>
    <article class="tarjeta trabajo trabajo--<?= e($f['estado']) ?>">
      <header>
        <span class="estado estado--<?= e($f['estado']) ?>"><?= e(Trabajos::etiquetaEstado($f['estado'])) ?></span>
        <h2><a href="<?= e(url('trabajos/ver', ['t' => $t['id']])) ?>"><?= e($t['titulo']) ?></a></h2>
      </header>
      <dl class="cifras">
        <div><dt>Rúbrica</dt><dd><?= count($t['rubrica']['aspectos']) ?> × <?= count($t['rubrica']['niveles']) ?></dd></div>
        <div><dt>Grupos</dt><dd><?= (int) $t['grupos'] ?></dd></div>
        <div><dt>Alumnos</dt><dd><?= (int) $r['alumnos'] ?></dd></div>
        <div><dt>Plantillas</dt><dd><?= (int) $r['hojas'] ?></dd></div>
      </dl>
      <p class="texto-pequeno">
        <?= $r['profesorado'] ?> de profesorado<?= $r['pendientes'] ? ' · <strong class="texto-aviso">' . (int) $r['pendientes'] . ' por revisar</strong>' : '' ?>
        · modificado <?= e(formato_fecha($t['modificado'])) ?>
      </p>
      <a class="boton boton--pequeno" href="<?= e(url('trabajos/ver', ['t' => $t['id']])) ?>">Abrir</a>
    </article>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
