<?php
/**
 * @file trabajos/formulario.php
 * @brief Alta o edición de los datos de un trabajo. Variables: $datos, $error, $trabajo (null = nuevo).
 */
?>
<section class="tarjeta tarjeta--media">
  <h1><?= $trabajo ? 'Editar trabajo' : 'Nuevo trabajo de evaluación' ?></h1>
  <?php if ($error !== ''): ?><div class="aviso aviso--error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post" action="<?= e($trabajo ? url('trabajos/editar', ['t' => $trabajo['id']]) : url('trabajos/nuevo')) ?>" class="formulario">
    <?= campo_csrf() ?>
    <label>Título<input name="titulo" value="<?= e($datos['titulo']) ?>" maxlength="120" required autofocus></label>
    <label>Descripción<textarea name="descripcion" rows="4" maxlength="2000"><?= e($datos['descripcion']) ?></textarea></label>
    <label>Número de grupos de trabajo (1 a 12)
      <input type="number" name="grupos" min="1" max="12" value="<?= (int) $datos['grupos'] ?>" required>
    </label>
    <?php if ($trabajo): ?><p class="texto-pequeno">Si cambia el número de grupos después de escanear, deberá regenerar el informe.</p><?php endif; ?>
    <div class="acciones">
      <a class="boton" href="<?= e($trabajo ? url('trabajos/ver', ['t' => $trabajo['id']]) : url()) ?>">Cancelar</a>
      <button class="boton boton--primario" type="submit"><?= $trabajo ? 'Guardar' : 'Crear y diseñar la rúbrica' ?></button>
    </div>
  </form>
</section>
