<?php
/**
 * @file admin/diagnostico.php
 * @brief Verificación de requisitos. Variables: $diagnostico.
 */
?>
<div class="cabecera-pagina"><h1>Diagnóstico del servidor</h1></div>
<section class="tarjeta">
  <p class="texto-pequeno">Comprobación de los requisitos y de las herramientas que usa la aplicación.</p>
  <?= $this->parcial('_diagnostico', ['diagnostico' => $diagnostico]) ?>
</section>
