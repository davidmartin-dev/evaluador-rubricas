<?php
/**
 * @file acceso/entrar.php
 * @brief Formulario de inicio de sesión. Variables: $error, $usuarioEscrito.
 */
?>
<section class="tarjeta tarjeta--estrecha">
  <h1>Entrar</h1>
  <?php if ($error !== ''): ?><div class="aviso aviso--error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post" action="<?= e(url('entrar')) ?>" class="formulario">
    <?= campo_csrf() ?>
    <label>Usuario<input name="usuario" value="<?= e($usuarioEscrito) ?>" required autofocus autocomplete="username"></label>
    <label>Contraseña<input type="password" name="clave" required autocomplete="current-password"></label>
    <div class="acciones"><button class="boton boton--primario" type="submit">Entrar</button></div>
  </form>
</section>
