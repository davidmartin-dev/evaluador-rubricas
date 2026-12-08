<?php
/**
 * @file admin/configuracion.php
 * @brief Configuración general. Variables: $config.
 */
?>
<div class="cabecera-pagina"><h1>Configuración</h1></div>
<form method="post" action="<?= e(url('admin/configuracion')) ?>" class="tarjeta formulario">
  <?= campo_csrf() ?>
  <h2>Centro</h2>
  <label>Nombre del centro (aparece en los informes)<input name="centro" value="<?= e($config['centro']) ?>" maxlength="120"></label>

  <h2>Tratamiento de imágenes</h2>
  <div class="rejilla-2">
    <label>Motor de imagen
      <select name="motor_imagen">
        <?php foreach (['auto' => 'Automático (ImageMagick › GraphicsMagick › GD)', 'imagemagick' => 'ImageMagick', 'graphicsmagick' => 'GraphicsMagick', 'gd' => 'Solo GD'] as $v => $t): ?>
          <option value="<?= e($v) ?>"<?= $config['motor_imagen'] === $v ? ' selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Tamaño máximo por fichero (MB)<input type="number" name="tam_max_mb" min="1" max="500" value="<?= (int) $config['tam_max_mb'] ?>"></label>
    <label>Ruta de ImageMagick (vacío = automático)<input name="ruta_imagemagick" value="<?= e($config['ruta_imagemagick']) ?>" placeholder="C:\Program Files\ImageMagick-7.1.1-Q16\magick.exe"></label>
    <label>Ruta de GraphicsMagick (vacío = automático)<input name="ruta_graphicsmagick" value="<?= e($config['ruta_graphicsmagick']) ?>" placeholder="/usr/bin/gm"></label>
    <label>Ruta de pdftoppm (vacío = automático)<input name="ruta_pdftoppm" value="<?= e($config['ruta_pdftoppm']) ?>" placeholder="C:\poppler\Library\bin\pdftoppm.exe"></label>
    <label>Cuota por profesor en MB (0 = sin límite)<input type="number" name="cuota_mb" min="0" value="<?= (int) $config['cuota_mb'] ?>"></label>
  </div>

  <h2>Lectura de marcas</h2>
  <p class="texto-pequeno">Relleno relativo de una burbuja (0 = vacía, 1 = como los cuadrados negros). Los valores por defecto (0,45 y 0,20) están validados con hojas sintéticas; cámbielos solo si observa errores sistemáticos.</p>
  <div class="rejilla-2">
    <label>Umbral de marca<input name="umbral_marca" value="<?= e(formato_numero((float) $config['umbral_marca'])) ?>" inputmode="decimal"></label>
    <label>Umbral de duda<input name="umbral_duda" value="<?= e(formato_numero((float) $config['umbral_duda'])) ?>" inputmode="decimal"></label>
  </div>
  <div class="acciones"><button class="boton boton--primario" type="submit">Guardar</button></div>
</form>
