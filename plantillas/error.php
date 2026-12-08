<?php
/**
 * @file error.php
 * @brief Página de error genérica. Variables: $titulo, $mensaje.
 */
?>
<section class="tarjeta tarjeta--estrecha">
  <h1><?= e($titulo ?? 'Error') ?></h1>
  <p><?= e($mensaje ?? '') ?></p>
  <p><a class="boton" href="<?= e(url()) ?>">Volver al inicio</a></p>
</section>
