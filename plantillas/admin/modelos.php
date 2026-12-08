<?php
/**
 * @file admin/modelos.php
 * @brief Propuestas de rúbricas modelo y modelos importables. Variables: $propuestas, $importables.
 */
?>
<div class="cabecera-pagina"><h1>Rúbricas modelo</h1></div>
<section class="tarjeta">
  <h2>Propuestas pendientes de revisión (<?= count($propuestas) ?>)</h2>
  <?php if (!$propuestas): ?>
    <p class="texto-pequeno">No hay propuestas pendientes.</p>
  <?php else: ?>
  <div class="tabla-contenedor"><table class="tabla">
    <thead><tr><th>Título</th><th>Nivel</th><th>Tamaño</th><th>Propuesta por</th><th>Fecha</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($propuestas as $m): ?>
      <tr>
        <td><?= e($m['rubrica']['titulo']) ?></td>
        <td><?= e($m['rubrica']['nivel_educativo']) ?></td>
        <td><?= count($m['rubrica']['aspectos']) ?> × <?= count($m['rubrica']['niveles']) ?></td>
        <td><?= e(($m['nombre'] ?? '') . ' (' . ($m['autor'] ?? '') . ')') ?></td>
        <td class="texto-pequeno"><?= e(formato_fecha($m['propuesto'] ?? null)) ?></td>
        <td><a class="boton boton--pequeno boton--primario" href="<?= e(url('admin/modelo-ver', ['origen' => 'propuesta', 'id' => $m['id']])) ?>">Revisar</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<section class="tarjeta">
  <h2>Modelos importables (<?= count($importables) ?>)</h2>
  <p class="texto-pequeno">Los predefinidos se distribuyen con la aplicación (carpeta <code>modelos/</code>); los aprobados proceden de propuestas del profesorado.</p>
  <div class="tabla-contenedor"><table class="tabla">
    <thead><tr><th>Título</th><th>Nivel</th><th>Tamaño</th><th>Origen</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($importables as $m): ?>
      <tr>
        <td><?= e($m['rubrica']['titulo']) ?></td>
        <td><?= e($m['rubrica']['nivel_educativo']) ?></td>
        <td><?= count($m['rubrica']['aspectos']) ?> × <?= count($m['rubrica']['niveles']) ?></td>
        <td><?= $m['origen'] === 'predefinido' ? 'Predefinido' : 'Aprobado (' . e($m['nombre'] ?? '') . ')' ?></td>
        <td class="acciones-fila">
          <a class="boton boton--pequeno" href="<?= e(url('admin/modelo-ver', ['origen' => $m['origen'], 'id' => $m['id']])) ?>">Ver</a>
          <?php if ($m['origen'] === 'aprobado'): ?>
          <form method="post" action="<?= e(url('admin/modelo-eliminar')) ?>" data-confirmar="¿Retirar este modelo? Dejará de poder importarse.">
            <?= campo_csrf() ?><input type="hidden" name="origen" value="aprobado"><input type="hidden" name="id" value="<?= e($m['id']) ?>">
            <button class="boton boton--pequeno boton--peligro" type="submit">Retirar</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
