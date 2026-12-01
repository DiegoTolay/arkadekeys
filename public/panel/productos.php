<?php
/** panel/productos.php · catálogo con búsqueda, filtros, orden y paginación. Solo lectura. */
require_once __DIR__ . '/../../app/inicio.php';

exigirRol(['Administrador', 'Vendedor'], '../');
$pdo = conectar();

$q = trim((string) ($_GET['q'] ?? ''));
$formato = opcion('formato', ['Físico', 'Digital']);
$plataforma = opcion('plataforma', ['PC', 'PS5', 'Xbox', 'Switch']);
$bajoStock = isset($_GET['bajo']);
// El orden se elige de una lista cerrada: nunca se pega texto del usuario en el ORDER BY
$ordenes = ['nombre' => 'p.nombre, p.plataforma', 'precio' => 'p.precio DESC', 'stock' => 'p.stock ASC, p.nombre', 'vendidos' => 'vendidos DESC, p.nombre'];
$orden = opcion('orden', array_keys($ordenes), 'nombre');
$pagina = entero('pagina', 1, 1, 9999);
$porPagina = 12;

$donde = 'WHERE (:q1 = "" OR p.nombre LIKE :q2) AND (:f1 = "" OR p.formato = :f2) AND (:pl1 = "" OR p.plataforma = :pl2)' . ($bajoStock ? ' AND p.stock < 15' : '');
$params = [':q1' => $q, ':q2' => "%$q%", ':f1' => $formato, ':f2' => $formato, ':pl1' => $plataforma, ':pl2' => $plataforma];

$sql = $pdo->prepare("SELECT COUNT(*) FROM productos p $donde");
$sql->execute($params);
$total = (int) $sql->fetchColumn();
$paginas = max(1, (int) ceil($total / $porPagina));
$pagina = min($pagina, $paginas);

$sql = $pdo->prepare(
    "SELECT p.id, p.nombre, p.plataforma, p.formato, p.precio, p.stock,
            COALESCE((SELECT SUM(pe.cantidad) FROM pedidos pe WHERE pe.producto_id = p.id AND pe.estado <> 'cancelado'), 0) AS vendidos
       FROM productos p $donde ORDER BY {$ordenes[$orden]} LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina)
);
$sql->execute($params);
$productos = $sql->fetchAll();

$titulo = 'Productos';
$seccion = 'productos';
$subtitulo = "$total productos";
$raiz = '../';
include INCLUDES . '/header.php';
?>
<form class="filtros" method="get" action="productos.php" id="formFiltros">
  <div class="filtros__campo filtros__campo--ancho">
    <label for="q" class="form-label">Buscar juego</label>
    <input type="search" class="form-control" id="q" name="q" value="<?= h($q) ?>" placeholder="Nombre del juego">
  </div>
  <div class="filtros__campo">
    <label for="formato" class="form-label">Formato</label>
    <select class="form-select" id="formato" name="formato"><option value="">Todos</option><?php foreach (['Físico', 'Digital'] as $o): ?><option <?= $formato === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select>
  </div>
  <div class="filtros__campo">
    <label for="plataforma" class="form-label">Plataforma</label>
    <select class="form-select" id="plataforma" name="plataforma"><option value="">Todas</option><?php foreach (['PC', 'PS5', 'Xbox', 'Switch'] as $o): ?><option <?= $plataforma === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select>
  </div>
  <div class="filtros__campo filtros__check">
    <div class="form-check"><input class="form-check-input" type="checkbox" id="bajo" name="bajo" value="1" <?= $bajoStock ? 'checked' : '' ?>><label class="form-check-label" for="bajo">Solo bajo stock</label></div>
  </div>
  <input type="hidden" name="orden" value="<?= h($orden) ?>">
  <div class="filtros__botones"><button class="ak-btn" type="submit">Filtrar</button><a class="ak-btn ak-btn--linea" href="productos.php">Limpiar</a></div>
</form>

<div class="table-responsive">
  <table class="ak-tabla ak-tabla--apilada">
    <thead><tr>
      <?= columnaOrden('nombre', 'Juego', $orden) ?><th>Plataforma</th><th>Formato</th>
      <?= columnaOrden('precio', 'Precio', $orden, 'ak-num') ?>
      <?= columnaOrden('stock', 'Stock', $orden, 'ak-num') ?>
      <?= columnaOrden('vendidos', 'Vendidos', $orden, 'ak-num') ?>
    </tr></thead>
    <tbody>
    <?php foreach ($productos as $p): ?>
      <tr>
        <td data-label="Juego" class="titulo-juego"><?= h($p['nombre']) ?></td>
        <td data-label="Plataforma"><?= h($p['plataforma']) ?></td>
        <td data-label="Formato"><?= selloFormato($p['formato']) ?></td>
        <td data-label="Precio" class="ak-num ak-mono"><?= dinero($p['precio']) ?></td>
        <td data-label="Stock" class="ak-num ak-mono"><?= (int) $p['stock'] < 15 ? '<span class="ak-sello ak-sello--pend">' . (int) $p['stock'] . '</span>' : (int) $p['stock'] ?></td>
        <td data-label="Vendidos" class="ak-num ak-mono"><?= (int) $p['vendidos'] ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$productos): ?><tr><td colspan="6" class="text-center py-4">No hay productos con esos filtros.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php paginador($pagina, $paginas); ?>
<?php include INCLUDES . '/footer.php'; ?>
