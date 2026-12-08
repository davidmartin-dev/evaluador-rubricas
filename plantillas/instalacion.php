<?php
/**
 * @file instalacion.php
 * @brief Asistente de instalación. Variables: $diagnostico, $errores, $datos, $version.
 */
use EvaluadorRubricas\Servicio\Diagnostico;
?>
<section class="tarjeta">
  <h1>Instalación del Evaluador de Rúbricas <?= e($version) ?></h1>
  <p>Este asistente comprueba que el servidor cumple los requisitos y crea la primera cuenta de administración.
     Solo se muestra mientras la aplicación no está instalada.</p>
  <?= $this->parcial('_diagnostico', ['diagnostico' => $diagnostico]) ?>
  <?php if (!Diagnostico::sinErroresGraves($diagnostico)): ?>
    <div class="aviso aviso--error" role="alert"><span>Hay requisitos sin cumplir (en rojo). Corríjalos y recargue la página.</span></div>
  <?php endif; ?>
</section>

<section class="tarjeta">
  <h2>Cuenta de administración</h2>
  <?php foreach ($errores as $err): ?>
    <div class="aviso aviso--error" role="alert"><span><?= e($err) ?></span></div>
  <?php endforeach; ?>
  <form method="post" action="<?= e(url('instalar')) ?>" class="formulario rejilla-2">
    <?= campo_csrf() ?>
    <label>Centro educativo (opcional)<input name="centro" value="<?= e($datos['centro']) ?>" maxlength="120"></label>
    <label>Nombre visible<input name="nombre" value="<?= e($datos['nombre']) ?>" maxlength="80" required></label>
    <label>Usuario<input name="usuario" value="<?= e($datos['usuario']) ?>" required pattern="[a-z0-9][a-z0-9._\-]{2,31}" autocomplete="username"></label>
    <span></span>
    <label>Contraseña<input type="password" name="clave" required minlength="8" autocomplete="new-password"></label>
    <label>Repita la contraseña<input type="password" name="repetida" required minlength="8" autocomplete="new-password"></label>
    <p class="texto-pequeno ancho-completo">Mínimo 8 caracteres combinando letras y números.</p>
    <div class="acciones ancho-completo"><button class="boton boton--primario" type="submit">Instalar</button></div>
  </form>
</section>
