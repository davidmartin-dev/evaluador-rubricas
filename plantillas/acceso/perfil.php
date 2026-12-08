<?php
/**
 * @file acceso/perfil.php
 * @brief Datos de la cuenta y cambio de contraseña. Variables: $datos.
 */
?>
<section class="tarjeta tarjeta--estrecha">
  <h1>Mi cuenta</h1>
  <dl class="datos">
    <dt>Usuario</dt><dd><?= e($datos['usuario']) ?></dd>
    <dt>Nombre</dt><dd><?= e($datos['nombre']) ?></dd>
    <dt>Perfil</dt><dd><?= $datos['rol'] === 'admin' ? 'Administrador' : 'Profesor' ?></dd>
    <dt>Accesos</dt><dd><?= (int) ($datos['accesos'] ?? 0) ?> (último: <?= e(formato_fecha($datos['ultimo_acceso'] ?? null)) ?>)</dd>
  </dl>
  <h2>Cambiar la contraseña</h2>
  <form method="post" action="<?= e(url('perfil')) ?>" class="formulario">
    <?= campo_csrf() ?>
    <label>Contraseña actual<input type="password" name="actual" required autocomplete="current-password"></label>
    <label>Contraseña nueva<input type="password" name="nueva" required minlength="8" autocomplete="new-password"></label>
    <label>Repita la nueva<input type="password" name="repetida" required minlength="8" autocomplete="new-password"></label>
    <div class="acciones"><button class="boton boton--primario" type="submit">Cambiar</button></div>
  </form>
</section>
