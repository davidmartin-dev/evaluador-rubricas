<?php
/**
 * @file informes/generar.php
 * @brief Configuración y generación del informe. Variables: $trabajo, $config, $avisos, $global.
 */
$c = $config;
$t = $trabajo;
?>
<div class="cabecera-pagina">
  <div>
    <p class="miga"><a href="<?= e(url('trabajos/ver', ['t' => $t['id']])) ?>#informe">← <?= e($t['titulo']) ?></a></p>
    <h1>Generar informe</h1>
  </div>
</div>

<form method="post" action="<?= e(url('informes/generar', ['t' => $t['id']])) ?>" class="formulario" data-informe>
  <?= campo_csrf() ?>
  <section class="tarjeta">
    <h2>1. ¿Quién evaluará?</h2>
    <p class="texto-pequeno">Puede elegir una, dos o las tres opciones.</p>
    <div class="opciones-evaluacion">
      <?php foreach ([
          'hetero' => ['Heteroevaluación', 'El profesorado evalúa a cada grupo (hojas con la casilla P). Con varias hojas de profesorado se hace la media.', 1],
          'co'     => ['Coevaluación', 'Cada alumno evalúa a los otros grupos. Se hace la media de todas las hojas recibidas.', 0],
          'auto'   => ['Autoevaluación', 'Cada grupo se evalúa a sí mismo (media de las hojas de sus miembros).', 0],
      ] as $clave => [$nombre, $texto, $min]): ?>
        <div class="opcion">
          <label class="casilla"><input type="checkbox" name="modos[]" value="<?= $clave ?>"<?= in_array($clave, $c['modos'], true) ? ' checked' : '' ?> data-modo="<?= $clave ?>"> <strong><?= e($nombre) ?></strong></label>
          <p class="texto-pequeno"><?= e($texto) ?></p>
          <label data-peso="<?= $clave ?>">2. Peso (<?= $min ?>-10)
            <input type="number" name="peso_<?= $clave ?>" min="<?= $min ?>" max="10" value="<?= (int) $c['pesos'][$clave] ?>" required>
          </label>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="texto-pequeno">Un peso 0 en autoevaluación o coevaluación hace que se muestre en el informe pero no cuente para la nota.</p>
  </section>

  <section class="tarjeta">
    <h2>3. Calificación</h2>
    <div class="rejilla-3">
      <label>Nota máxima (1-100)<input type="number" name="nota_max" min="1" max="100" value="<?= (int) $c['nota_max'] ?>" required></label>
      <label>Decimales
        <select name="decimales"><?php foreach ([0, 1, 2] as $d): ?><option<?= $c['decimales'] === $d ? ' selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select>
      </label>
      <label>Umbral de riesgo (opcional)<input name="umbral" inputmode="decimal" value="<?= $c['umbral'] === null ? '' : e(formato_numero((float) $c['umbral'])) ?>" placeholder="p. ej. 5"></label>
    </div>
    <p class="texto-pequeno">El alumnado con nota final inferior al umbral se marca «en riesgo» en el informe.</p>
  </section>

  <section class="tarjeta">
    <h2>Datos que se van a usar</h2>
    <dl class="cifras cifras--anchas">
      <div><dt>Alumnos</dt><dd><?= (int) $global['alumnos'] ?></dd></div>
      <div><dt>Con hoja</dt><dd><?= (int) $global['con_hoja'] ?></dd></div>
      <div><dt>Hojas de profesorado</dt><dd><?= (int) $global['docentes'] ?></dd></div>
      <div><dt>Hojas descartadas</dt><dd><?= (int) $global['descartadas'] ?></dd></div>
      <div><dt>Valoraciones por revisar</dt><dd><?= (int) $global['pendientes'] ?></dd></div>
    </dl>
    <?php if ($avisos): ?>
      <ul class="avisos-lista">
        <?php foreach (array_slice($avisos, 0, 15) as $a): ?><li><?= e($a) ?></li><?php endforeach; ?>
        <?php if (count($avisos) > 15): ?><li>… y <?= count($avisos) - 15 ?> aviso(s) más (aparecen en la portada del informe).</li><?php endif; ?>
      </ul>
    <?php endif; ?>
    <div class="acciones">
      <a class="boton" href="<?= e(url('trabajos/ver', ['t' => $t['id']])) ?>">Cancelar</a>
      <button class="boton boton--primario" type="submit" data-ocupado="Generando el informe…">Generar informe</button>
    </div>
  </section>
</form>
