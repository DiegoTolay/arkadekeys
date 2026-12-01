<?php
/** includes/sidebar.php · menú lateral único. Qué enlaces se ven depende del rol de la sesión. */
$personal = ['Administrador', 'Vendedor'];
$menu = [
    ['resumen', 'Resumen', 'panel/index.php', $personal],
    ['productos', 'Productos', 'panel/productos.php', $personal],
    ['pedidos', 'Pedidos', 'panel/pedidos.php', $personal],
    ['reportes', 'Reportes', 'panel/reportes.php', $personal],
    ['usuarios', 'Usuarios', 'panel/usuarios.php', ['Administrador']],
    ['biblioteca', 'Mi biblioteca', 'biblioteca.php', ['Cliente']],
    ['notificaciones', 'Avisos y chat', 'notificaciones.php', ['Administrador', 'Vendedor', 'Cliente']],
];
$n = 0;
?>
    <aside id="lateral" class="lateral offcanvas-lg offcanvas-start" tabindex="-1" aria-label="Navegación principal">
      <div class="lateral__cab">
        <a class="ak-marca" href="<?= h($raiz . paginaInicial($yo['rol'])) ?>"><img src="<?= h($raiz) ?>assets/img/logo.svg" alt="" width="30" height="30"><span>Arkade<b>Keys</b></span></a>
        <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#lateral" aria-label="Cerrar menú"></button>
      </div>

      <nav aria-label="Secciones">
        <p class="ak-etiqueta lateral__rotulo"><?= $yo['rol'] === 'Cliente' ? 'Mi cuenta' : 'Administración' ?></p>
        <ol class="menu">
<?php foreach ($menu as [$clave, $texto, $destino, $roles]): if (!in_array($yo['rol'], $roles, true)) continue; $n++; ?>
          <li><a href="<?= h($raiz . $destino) ?>" class="<?= $seccion === $clave ? 'activo' : '' ?>" <?= $seccion === $clave ? 'aria-current="page"' : '' ?>><span class="n"><?= sprintf('%02d', $n) ?></span><?= h($texto) ?></a></li>
<?php endforeach; ?>
        </ol>
      </nav>

      <div class="lateral__pie">
        <span class="ak-etiqueta">Sesión</span>
        <strong><?= h($yo['nombre'] ?: $yo['usuario']) ?></strong>
        <span class="ak-sello ak-sello--rol"><?= h($yo['rol']) ?></span>
        <form action="<?= h($raiz) ?>logout.php" method="post" class="mt-2">
          <input type="hidden" name="csrf" value="<?= h(tokenCsrf()) ?>">
          <button type="submit" class="ak-btn ak-btn--linea ak-btn--chico lateral__salir">Cerrar sesión</button>
        </form>
      </div>
    </aside>
