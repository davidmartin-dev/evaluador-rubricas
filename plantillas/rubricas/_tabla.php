<?php
/**
 * @file rubricas/_tabla.php
 * @brief Tabla de solo lectura de una rúbrica. Variables: $rubrica.
 */
use EvaluadorRubricas\Omr\DisenoHoja;
?>
<div class="tabla-contenedor">
<table class="tabla tabla--rubrica">
  <thead>
    <tr>
      <th>Aspecto</th><th class="num">Peso</th>
      <?php foreach ($rubrica['niveles'] as $i => $n): ?>
        <th><?= e(DisenoHoja::LETRAS[$i]) ?> · <?= e($n['titulo']) ?><br><span class="texto-pequeno">valor <?= e(formato_numero((float) $n['valor'])) ?></span></th>
      <?php endforeach; ?>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($rubrica['aspectos'] as $k => $a): ?>
    <tr>
      <th scope="row"><?= $k + 1 ?>. <?= e($a['titulo']) ?></th>
      <td class="num"><?= (int) $a['peso'] ?></td>
      <?php foreach ($a['descriptores'] as $d): ?><td><?= nl2br(e($d)) ?></td><?php endforeach; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
