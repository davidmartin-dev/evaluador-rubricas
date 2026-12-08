<?php
/**
 * @file rubricas/ver.php
 * @brief Rúbrica definitiva (solo lectura). Variables: $trabajo, $hayHojas.
 */
$r = $trabajo['rubrica'];
?>
<div class="cabecera-pagina">
  <div>
    <p class="miga"><a href="<?= e(url('trabajos/ver', ['t' => $trabajo['id']])) ?>">← <?= e($trabajo['titulo']) ?></a></p>
    <h1><?= e($r['titulo']) ?> <span class="estado estado--cargando">Definitiva</span></h1>
  </div>
  <div class="acciones">
    <a class="boton" href="<?= e(url('documentos/rubrica', ['t' => $trabajo['id']])) ?>" target="_blank" rel="noopener">Rúbrica en PDF</a>
    <a class="boton" href="<?= e(url('documentos/plantilla', ['t' => $trabajo['id']])) ?>" target="_blank" rel="noopener">Plantilla adaptada</a>
  </div>
</div>
<section class="tarjeta">
  <p class="texto-pequeno">Nivel educativo: <?= e($r['nivel_educativo']) ?> · <?= count($r['aspectos']) ?> aspectos × <?= count($r['niveles']) ?> niveles · confirmada el <?= e(formato_fecha($trabajo['rubrica_confirmada'] ?? null)) ?></p>
  <?= $this->parcial('rubricas/_tabla', ['rubrica' => $r]) ?>
  <div class="acciones">
    <?php if (empty($trabajo['propuesta_modelo'])): ?>
    <form method="post" action="<?= e(url('rubricas/proponer', ['t' => $trabajo['id']])) ?>" data-confirmar="¿Proponer esta rúbrica como modelo? Un administrador la revisará antes de que aparezca entre los modelos importables.">
      <?= campo_csrf() ?><button class="boton" type="submit">Proponer como modelo</button>
    </form>
    <?php else: ?>
      <span class="texto-pequeno">Propuesta como modelo el <?= e(formato_fecha($trabajo['propuesta_modelo'])) ?>.</span>
    <?php endif; ?>
    <?php if (!$hayHojas): ?>
    <form method="post" action="<?= e(url('rubricas/reabrir', ['t' => $trabajo['id']])) ?>" data-confirmar="¿Volver a poner la rúbrica en borrador para modificarla?">
      <?= campo_csrf() ?><button class="boton" type="submit">Volver a borrador</button>
    </form>
    <?php else: ?>
      <span class="texto-pequeno">La rúbrica no puede modificarse porque ya hay hojas escaneadas.</span>
    <?php endif; ?>
  </div>
</section>
