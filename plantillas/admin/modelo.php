<?php
/**
 * @file admin/modelo.php
 * @brief Revisión de un modelo o propuesta. Variables: $modelo, $errores.
 */
use EvaluadorRubricas\Modelo\Rubrica;

$r = $modelo['rubrica'];
?>
<div class="cabecera-pagina">
  <h1><?= e($r['titulo']) ?></h1>
  <a class="boton" href="<?= e(url('admin/modelos')) ?>">Volver</a>
</div>
<section class="tarjeta">
  <p class="texto-pequeno">Nivel: <?= e($r['nivel_educativo']) ?> · <?= count($r['aspectos']) ?> aspectos × <?= count($r['niveles']) ?> niveles
    <?php if (!empty($modelo['autor'])): ?> · Propuesta por <?= e(($modelo['nombre'] ?? '') . ' (' . $modelo['autor'] . ')') ?> el <?= e(formato_fecha($modelo['propuesto'] ?? null)) ?><?php endif; ?></p>
  <?php foreach ($errores as $err): ?><div class="aviso aviso--error"><span><?= e($err) ?></span></div><?php endforeach; ?>
  <?= $this->parcial('rubricas/_tabla', ['rubrica' => $r]) ?>
</section>
<?php if ($modelo['origen'] === 'propuesta'): ?>
<section class="tarjeta">
  <h2>Decisión</h2>
  <form method="post" action="<?= e(url('admin/modelo-aprobar')) ?>" class="formulario rejilla-3">
    <?= campo_csrf() ?>
    <input type="hidden" name="id" value="<?= e($modelo['id']) ?>">
    <label>Título del modelo<input name="titulo" value="<?= e($r['titulo']) ?>" maxlength="120"></label>
    <label>Nivel educativo
      <select name="nivel_educativo">
        <?php foreach (Rubrica::NIVELES_EDUCATIVOS as $n): ?><option<?= $n === $r['nivel_educativo'] ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
      </select>
    </label>
    <div class="acciones alinear-abajo"><button class="boton boton--primario" type="submit">Aprobar como modelo</button></div>
  </form>
  <form method="post" action="<?= e(url('admin/modelo-eliminar')) ?>" data-confirmar="¿Rechazar y eliminar esta propuesta?">
    <?= campo_csrf() ?><input type="hidden" name="origen" value="propuesta"><input type="hidden" name="id" value="<?= e($modelo['id']) ?>">
    <button class="boton boton--peligro" type="submit">Rechazar propuesta</button>
  </form>
</section>
<?php endif; ?>
