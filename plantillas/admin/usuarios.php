<?php
/**
 * @file admin/usuarios.php
 * @brief Listado y gestión de usuarios. Variables: $filas, $totales, $actual.
 */
?>
<div class="cabecera-pagina">
  <h1>Usuarios</h1>
</div>
<section class="tarjeta">
  <div class="tabla-contenedor">
  <table class="tabla">
    <thead><tr><th>Usuario</th><th>Nombre</th><th>Perfil</th><th class="num">Trabajos</th><th class="num">Imágenes cargadas</th>
      <th class="num">Espacio</th><th class="num">Accesos</th><th>Último acceso</th><th>Alta</th><th>Acciones</th></tr></thead>
    <tbody>
    <?php foreach ($filas as $u): ?>
      <tr>
        <td><strong><?= e($u['usuario']) ?></strong></td>
        <td><?= e($u['nombre']) ?></td>
        <td><span class="etiqueta etiqueta--<?= $u['rol'] === 'admin' ? 'aviso' : 'ok' ?>"><?= $u['rol'] === 'admin' ? 'Administrador' : 'Profesor' ?></span></td>
        <td class="num"><?= (int) $u['trabajos'] ?></td>
        <td class="num"><?= (int) $u['hojas'] ?></td>
        <td class="num"><?= e(formato_bytes((int) $u['espacio'])) ?></td>
        <td class="num"><?= (int) ($u['accesos'] ?? 0) ?></td>
        <td class="texto-pequeno"><?= e(formato_fecha($u['ultimo_acceso'] ?? null)) ?: 'nunca' ?></td>
        <td class="texto-pequeno"><?= e(formato_fecha($u['creado'] ?? null)) ?></td>
        <td>
          <details class="desplegable">
            <summary class="boton boton--pequeno">Editar</summary>
            <form method="post" action="<?= e(url('admin/usuario-editar')) ?>" class="formulario formulario--compacto">
              <?= campo_csrf() ?>
              <input type="hidden" name="usuario" value="<?= e($u['usuario']) ?>">
              <label>Nombre<input name="nombre" value="<?= e($u['nombre']) ?>" maxlength="80" required></label>
              <label>Perfil
                <select name="rol">
                  <option value="profesor"<?= $u['rol'] === 'profesor' ? ' selected' : '' ?>>Profesor</option>
                  <option value="admin"<?= $u['rol'] === 'admin' ? ' selected' : '' ?>>Administrador</option>
                </select>
              </label>
              <label>Nueva contraseña (opcional)<input type="password" name="clave" minlength="8" autocomplete="new-password"></label>
              <button class="boton boton--primario boton--pequeno" type="submit">Guardar</button>
            </form>
            <?php if ($u['usuario'] !== $actual): ?>
            <form method="post" action="<?= e(url('admin/usuario-borrar')) ?>" data-confirmar="¿Eliminar a <?= e($u['usuario']) ?> y TODOS sus trabajos? No se puede deshacer.">
              <?= campo_csrf() ?>
              <input type="hidden" name="usuario" value="<?= e($u['usuario']) ?>">
              <button class="boton boton--peligro boton--pequeno" type="submit">Eliminar usuario</button>
            </form>
            <?php endif; ?>
          </details>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="3">Total (<?= count($filas) ?> usuarios)</th><th class="num"><?= (int) $totales['trabajos'] ?></th>
      <th class="num"><?= (int) $totales['hojas'] ?></th><th class="num"><?= e(formato_bytes((int) $totales['espacio'])) ?></th>
      <th class="num"><?= (int) $totales['accesos'] ?></th><th colspan="3"></th></tr></tfoot>
  </table>
  </div>
</section>

<section class="tarjeta">
  <h2>Nuevo usuario</h2>
  <form method="post" action="<?= e(url('admin/usuario-crear')) ?>" class="formulario rejilla-3">
    <?= campo_csrf() ?>
    <label>Usuario<input name="usuario" required pattern="[a-z0-9][a-z0-9._\-]{2,31}" title="3-32 caracteres: minúsculas, números, punto o guion" autocomplete="off"></label>
    <label>Nombre visible<input name="nombre" maxlength="80" required></label>
    <label>Perfil
      <select name="rol"><option value="profesor">Profesor</option><option value="admin">Administrador</option></select>
    </label>
    <label>Contraseña<input type="password" name="clave" required minlength="8" autocomplete="new-password"></label>
    <label>Repita la contraseña<input type="password" name="repetida" required minlength="8" autocomplete="new-password"></label>
    <div class="acciones alinear-abajo"><button class="boton boton--primario" type="submit">Crear usuario</button></div>
  </form>
</section>
