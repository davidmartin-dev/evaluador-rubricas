<?php
/**
 * @file _diagnostico.php
 * @brief Tablas de verificación de requisitos. Variables: $diagnostico.
 */
$etiquetas = ['ok' => 'Correcto', 'aviso' => 'Mejorable', 'error' => 'Error', 'opcional' => 'Opcional'];
foreach ($diagnostico as $grupo => $items): ?>
  <h2><?= e($grupo) ?></h2>
  <div class="tabla-contenedor">
  <table class="tabla">
    <thead><tr><th>Componente</th><th>Requiere</th><th>Detectado</th><th>Estado</th><th>Detalles</th></tr></thead>
    <tbody>
    <?php foreach ($items as $i): ?>
      <tr>
        <td><?= e($i['nombre']) ?></td>
        <td><?= e($i['requiere']) ?></td>
        <td class="texto-pequeno"><?= e($i['detectado']) ?></td>
        <td><span class="etiqueta etiqueta--<?= e($i['estado']) ?>"><?= e($etiquetas[$i['estado']] ?? $i['estado']) ?></span></td>
        <td class="texto-pequeno"><?= e($i['detalle']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endforeach; ?>
