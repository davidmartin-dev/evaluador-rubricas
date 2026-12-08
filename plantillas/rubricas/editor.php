<?php
/**
 * @file rubricas/editor.php
 * @brief Editor de rúbricas (lo construye assets/js/editor-rubrica.js).
 *
 * Variables: $trabajo, $datosEditor (rúbrica, escalas, valores, consejos, modelos, límites y URL).
 * Los datos se pasan en un bloque JSON (no ejecutable), compatible con la política CSP.
 */
?>
<div class="cabecera-pagina">
  <div>
    <p class="miga"><a href="<?= e(url('trabajos/ver', ['t' => $trabajo['id']])) ?>">← <?= e($trabajo['titulo']) ?></a></p>
    <h1>Editor de rúbrica <span class="estado estado--diseno">Borrador</span></h1>
  </div>
</div>

<noscript><div class="aviso aviso--error"><span>El editor de rúbricas necesita JavaScript.</span></div></noscript>

<script type="application/json" id="datos-editor"><?= json_encode($datosEditor, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="assets/js/editor-rubrica.js?v=<?= e(\EvaluadorRubricas\Nucleo\Config::VERSION) ?>" defer></script>

<div id="editor-rubrica" data-csrf="<?= e(\EvaluadorRubricas\Nucleo\Sesion::tokenCsrf()) ?>">
  <section class="tarjeta">
    <h2>1. Datos generales</h2>
    <div class="formulario rejilla-3">
      <label class="ancho-2">Título descriptivo<input id="r-titulo" maxlength="120" required></label>
      <label>Nivel educativo<select id="r-nivel"></select></label>
    </div>
    <details class="importar">
      <summary>Importar una rúbrica modelo</summary>
      <div class="formulario rejilla-3">
        <label class="ancho-2">Modelo<select id="r-modelo"></select></label>
        <div class="acciones alinear-abajo"><button type="button" class="boton" id="r-importar">Importar</button></div>
      </div>
      <p class="texto-pequeno">Al importar se sustituye la rúbrica actual (título, niveles y aspectos).</p>
    </details>
  </section>

  <section class="tarjeta">
    <h2>2. Niveles de desempeño <span class="texto-pequeno" id="r-cuenta-niveles"></span></h2>
    <div class="formulario rejilla-3">
      <label class="ancho-2">Propuesta de niveles<select id="r-escala"></select></label>
      <label>Valores<select id="r-valores"></select></label>
    </div>
    <p class="texto-pequeno">El primer nivel corresponde a la letra A de la hoja de respuestas, el segundo a la B, etc. Puede editar los títulos y valores.</p>
    <ul class="consejos texto-pequeno" id="r-consejos"></ul>
  </section>

  <section class="tarjeta">
    <h2>3. Aspectos a evaluar <span class="texto-pequeno" id="r-cuenta-aspectos"></span></h2>
    <p class="texto-pequeno">Arrastre las filas por el asa ⠿ para cambiar su orden. Cada aspecto tiene un peso de 1 a 10 y una descripción para cada nivel.</p>
    <div class="tabla-contenedor">
      <table class="tabla tabla--editor" id="r-tabla"></table>
    </div>
    <div class="acciones">
      <button type="button" class="boton" id="r-mas-aspecto">+ Añadir aspecto</button>
      <button type="button" class="boton" id="r-mas-nivel">+ Añadir nivel</button>
    </div>
  </section>

  <div class="barra-acciones">
    <span id="r-estado" class="texto-pequeno" role="status" aria-live="polite"></span>
    <button type="button" class="boton" id="r-guardar">Guardar borrador</button>
    <button type="button" class="boton boton--primario" id="r-confirmar">Confirmar rúbrica</button>
  </div>
  <div id="r-errores" class="aviso aviso--error" role="alert" hidden></div>
</div>
