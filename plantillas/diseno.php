<?php
/**
 * @file diseno.php
 * @brief Diseño común de todas las páginas (cabecera, menú, avisos y pie).
 *
 * Variables: $contenido, $titulo, $usuario, $nombre, $esAdmin, $mensajes, $centro, $pendientesModelos.
 */
use EvaluadorRubricas\Nucleo\Config;

$usuario ??= null;
$esAdmin ??= false;
$mensajes ??= [];
$pendientesModelos ??= 0;
$ruta = (string) ($_GET['r'] ?? '');
$activo = fn (array $prefijos): string => array_filter($prefijos, fn ($p) => $p === '' ? $ruta === '' : str_starts_with($ruta, $p)) ? ' aria-current="page"' : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(($titulo ?? '') !== '' ? $titulo . ' · ' : '') . Config::NOMBRE ?></title>
  <link rel="icon" href="assets/img/icono.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/css/app.css?v=<?= e(Config::VERSION) ?>">
  <script src="assets/js/app.js?v=<?= e(Config::VERSION) ?>" defer></script>
</head>
<body>
<a class="saltar" href="#principal">Saltar al contenido</a>
<header class="cabecera">
  <div class="contenedor cabecera__fila">
    <a class="marca" href="<?= e(url()) ?>">
      <img src="assets/img/icono.svg" alt="" width="28" height="28">
      <span><?= e(Config::NOMBRE) ?></span>
    </a>
    <?php if ($usuario !== null): ?>
    <nav class="menu" aria-label="Menú principal">
      <a href="<?= e(url()) ?>"<?= $activo(['', 'trabajos', 'rubricas', 'escaneos', 'informes']) ?>>Mis trabajos</a>
      <?php if ($esAdmin): ?>
        <a href="<?= e(url('admin/usuarios')) ?>"<?= $activo(['admin/usuario']) ?>>Usuarios</a>
        <a href="<?= e(url('admin/modelos')) ?>"<?= $activo(['admin/modelo']) ?>>Modelos<?php if ($pendientesModelos > 0): ?> <span class="insignia" title="Propuestas pendientes"><?= (int) $pendientesModelos ?></span><?php endif; ?></a>
        <a href="<?= e(url('admin/configuracion')) ?>"<?= $activo(['admin/config']) ?>>Configuración</a>
        <a href="<?= e(url('admin/diagnostico')) ?>"<?= $activo(['admin/diag']) ?>>Diagnóstico</a>
      <?php endif; ?>
    </nav>
    <div class="cuenta">
      <a href="<?= e(url('perfil')) ?>" title="Mi cuenta"><?= e($nombre ?? $usuario) ?></a>
      <form method="post" action="<?= e(url('salir')) ?>">
        <?= campo_csrf() ?>
        <button type="submit" class="boton boton--enlace">Salir</button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</header>

<main id="principal" class="contenedor">
  <?php foreach ($mensajes as $m): ?>
    <div class="aviso aviso--<?= e($m['tipo']) ?>" role="<?= $m['tipo'] === 'error' ? 'alert' : 'status' ?>">
      <span><?= e($m['texto']) ?></span>
      <button type="button" class="aviso__cerrar" data-cerrar aria-label="Cerrar aviso">×</button>
    </div>
  <?php endforeach; ?>
  <?= $contenido ?>
</main>

<footer class="pie contenedor">
  <span><?= e(Config::NOMBRE) ?> v<?= e(Config::VERSION) ?> · CC BY-SA 4.0</span>
  <?php if (!empty($centro)): ?><span><?= e($centro) ?></span><?php endif; ?>
</footer>
</body>
</html>
