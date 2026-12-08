<?php
/**
 * @file escaneos/hoja.php
 * @brief Revisión manual de una hoja escaneada.
 *
 * Variables: $trabajo, $hoja, $interpretacion, $hayImagen, $anterior, $siguiente,
 *            $siguientePendiente, $posicion, $total.
 */
use EvaluadorRubricas\Omr\DisenoHoja;

$t = $trabajo;
$i = $interpretacion;
$l = $hoja['lectura'];
$niveles = $t['rubrica']['niveles'];
$dudosos = (array) ($l['idDudoso'] ?? []);
$urlImg = url('escaneos/imagen', ['t' => $t['id'], 'h' => $hoja['id'], 'a' => 1, 'v' => substr(sha1((string) ($hoja['revisado'] ?? '')), 0, 6)]);
?>
<div class="cabecera-pagina">
  <div>
    <p class="miga"><a href="<?= e(url('trabajos/ver', ['t' => $t['id']])) ?>#escaneos">← <?= e($t['titulo']) ?></a></p>
    <h1>Hoja <?= (int) $posicion ?> de <?= (int) $total ?> <span class="texto-pequeno"><?= e($hoja['archivo'] ?? '') ?></span></h1>
  </div>
  <div class="acciones">
    <?php if ($anterior): ?><a class="boton" href="<?= e(url('escaneos/hoja', ['t' => $t['id'], 'h' => $anterior])) ?>">← Anterior</a><?php endif; ?>
    <?php if ($siguiente): ?><a class="boton" href="<?= e(url('escaneos/hoja', ['t' => $t['id'], 'h' => $siguiente])) ?>">Siguiente →</a><?php endif; ?>
  </div>
</div>

<div class="revision">
  <section class="tarjeta revision__imagen">
    <?php if ($hayImagen): ?>
      <a href="<?= e($urlImg) ?>" target="_blank" rel="noopener"><img src="<?= e($urlImg) ?>" alt="Hoja escaneada con las marcas detectadas" width="840" height="1188"></a>
      <p class="texto-pequeno leyenda-revision"><span class="muestra muestra--verde"></span> valoración aceptada
        <span class="muestra muestra--magenta"></span> fila por revisar <span class="muestra muestra--azul"></span> identificación</p>
    <?php else: ?>
      <p>La imagen de esta hoja ya no está disponible (se liberó el espacio tras el informe).</p>
    <?php endif; ?>
    <p class="texto-pequeno">Lectura: <?= (int) ($l['tiempoMs'] ?? 0) ?> ms · motor <?= e($hoja['motor'] ?? '') ?> · giro <?= (int) ($l['rotacion'] ?? 0) ?>°
      · nivel de marca <?= e(formato_numero((float) ($l['nivelMarca'] ?? 0))) ?></p>
  </section>

  <form method="post" action="<?= e(url('escaneos/guardar-hoja', ['t' => $t['id'], 'h' => $hoja['id']])) ?>" class="tarjeta revision__datos formulario">
    <?= campo_csrf() ?>
    <h2>Identificación</h2>
    <?php if ($i['id_pendiente']): ?><div class="aviso aviso--aviso"><span><?= e($i['motivo_id']) ?>. Corríjala o marque la hoja como ignorada.</span></div><?php endif; ?>
    <label class="casilla"><input type="checkbox" name="profesor" value="1"<?= $i['tipo'] === 'profesor' ? ' checked' : '' ?> data-alterna-profesor> Hoja de profesorado (casilla P)</label>
    <div class="rejilla-4" data-campos-alumno<?= $i['tipo'] === 'profesor' ? ' hidden' : '' ?>>
      <label class="<?= in_array('curso', $dudosos, true) ? 'dudoso' : '' ?>">Curso
        <select name="curso"><option value="">—</option><?php foreach (DisenoHoja::CURSOS as $c): ?><option<?= (string) $i['curso'] === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select>
      </label>
      <label class="<?= in_array('linea', $dudosos, true) ? 'dudoso' : '' ?>">Línea
        <select name="linea"><option value="">—</option><?php foreach (DisenoHoja::LINEAS as $c): ?><option<?= $i['linea'] === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select>
      </label>
      <label class="<?= in_array('lista', $dudosos, true) ? 'dudoso' : '' ?>">Nº lista
        <input type="number" name="lista" min="1" max="<?= DisenoHoja::MAX_LISTA ?>" value="<?= e($i['lista']) ?>">
      </label>
      <label class="<?= in_array('grupo', $dudosos, true) ? 'dudoso' : '' ?>">Grupo
        <input type="number" name="grupo" min="1" max="<?= (int) $t['grupos'] ?>" value="<?= e($i['grupo']) ?>">
      </label>
    </div>

    <h2>Valoraciones <span class="texto-pequeno"><?= count($i['pendientes']) ?> fila(s) por revisar</span></h2>
    <p class="texto-pequeno">Elija el nivel de cada aspecto (o «—» si está en blanco). Las filas resaltadas tenían marcas dudosas, varias marcas o una marca fuera de los niveles de la rúbrica.</p>
    <div class="bloques">
    <?php for ($g = 1; $g <= (int) $t['grupos']; $g++): $propio = $i['tipo'] === 'alumno' && $i['grupo'] === $g; ?>
      <fieldset class="bloque<?= $propio ? ' bloque--propio' : '' ?>">
        <legend>Grupo <?= $g ?><?= $propio ? ' (su grupo: autoevaluación)' : '' ?></legend>
        <table class="rejilla-marcas">
          <thead><tr><th></th><th title="En blanco">—</th><?php foreach ($niveles as $n => $nv): ?><th title="<?= e($nv['titulo']) ?>"><?= e(DisenoHoja::LETRAS[$n]) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
          <?php foreach ($t['rubrica']['aspectos'] as $k => $asp): $a = $k + 1; $v = $i['valoraciones'][$g][$a] ?? null;
              $pend = in_array("$g-$a", $i['pendientes'], true);
              $leidas = (array) ($l['marcas'][(string) DisenoHoja::indiceFila($g, $a)] ?? []); ?>
            <tr class="<?= $pend ? 'pendiente' : '' ?>" title="<?= e($asp['titulo']) ?><?= $leidas ? ' · leído: ' . implode('+', array_map(fn ($x) => DisenoHoja::LETRAS[$x], $leidas)) : '' ?>">
              <th><?= $a ?></th>
              <td><input type="radio" name="v[<?= $g ?>][<?= $a ?>]" value="-1"<?= $v === null && !$pend ? ' checked' : '' ?> aria-label="Grupo <?= $g ?>, aspecto <?= $a ?>: en blanco"></td>
              <?php foreach ($niveles as $n => $nv): ?>
                <td><input type="radio" name="v[<?= $g ?>][<?= $a ?>]" value="<?= $n ?>"<?= $v === $n ? ' checked' : '' ?> aria-label="Grupo <?= $g ?>, aspecto <?= $a ?>: <?= e($nv['titulo']) ?>"></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </fieldset>
    <?php endfor; ?>
    </div>

    <label class="casilla"><input type="checkbox" name="ignorada" value="1"<?= !empty($hoja['ignorada']) ? ' checked' : '' ?>> Ignorar esta hoja (no cuenta en el informe)</label>
    <div class="barra-acciones">
      <button class="boton" type="submit">Guardar revisión</button>
      <?php if ($siguientePendiente): ?>
        <button class="boton boton--primario" type="submit" name="ir" value="<?= e($siguientePendiente) ?>">Guardar e ir a la siguiente por revisar</button>
      <?php elseif ($siguiente): ?>
        <button class="boton boton--primario" type="submit" name="ir" value="<?= e($siguiente) ?>">Guardar y siguiente</button>
      <?php endif; ?>
    </div>
  </form>
</div>
