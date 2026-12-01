<?php
/**
 * public/biblioteca.php · "Mi biblioteca": comprar, ver los pedidos propios y los códigos de activación. Solo Cliente.
 * Al comprar, el personal recibe el aviso en vivo; al confirmarse el pago, el código le llega al cliente por WebSocket.
 */
require_once __DIR__ . '/../app/inicio.php';
require_once APP . '/pedidos.php';

$yo = exigirRol(['Cliente']);
$pdo = conectar();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirCsrf();
    $r = crearPedido($pdo, $yo['id'], (int) ($_POST['producto'] ?? 0), (int) ($_POST['cantidad'] ?? 0));
    if ($r['ok']) {
        $prod = $r['producto'];
        avisar('ok', $r['mensaje'] . ' La tienda ya fue avisada.');
        foreach (idsPorRol($pdo, ['Administrador', 'Vendedor']) as $staff) {
            notificar($pdo, $staff, $yo['id'], 'pedido', "Nuevo pedido #{$r['pedido_id']}",
                ($yo['nombre'] ?: $yo['usuario']) . " compró {$prod['nombre']} ({$prod['plataforma']}, {$prod['formato']}) x" . (int) $_POST['cantidad'] . '.');
        }
    } else {
        avisar('error', $r['mensaje']);
    }
    redirigir('biblioteca.php');
}

$productos = $pdo->query('SELECT id, nombre, plataforma, formato, precio, stock FROM productos WHERE stock > 0 ORDER BY nombre, plataforma')->fetchAll();

// Solo pedidos del usuario de la sesión: el id sale de $_SESSION, no de la URL
$sql = $pdo->prepare(
    'SELECT p.id, p.cantidad, p.total, p.estado, p.creado, pr.nombre AS juego, pr.plataforma, pr.formato
       FROM pedidos p JOIN productos pr ON pr.id = p.producto_id WHERE p.usuario_id = :u ORDER BY p.creado DESC, p.id DESC LIMIT 30'
);
$sql->execute([':u' => $yo['id']]);
$pedidos = $sql->fetchAll();

$claves = [];
if ($pedidos) {
    $ids = array_column($pedidos, 'id');
    $sql = $pdo->prepare('SELECT pedido_id, codigo FROM claves WHERE pedido_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
    $sql->execute($ids);
    foreach ($sql->fetchAll() as $c) $claves[$c['pedido_id']][] = $c['codigo'];
}

$titulo = 'Mi biblioteca';
$seccion = 'biblioteca';
$subtitulo = 'cliente';
$raiz = '';
include INCLUDES . '/header.php';
?>
<div class="ak-ficha mb-4">
  <div class="ak-ficha__cab"><h2>Comprar un juego</h2><span class="ak-etiqueta">la tienda recibe el aviso al instante</span></div>
  <form method="post" action="biblioteca.php" class="ak-ficha__cuerpo compra">
    <input type="hidden" name="csrf" value="<?= h(tokenCsrf()) ?>">
    <div class="compra__juego">
      <label for="producto" class="form-label">Juego</label>
      <select class="form-select" id="producto" name="producto" required>
        <?php foreach ($productos as $p): ?>
          <option value="<?= (int) $p['id'] ?>"><?= h($p['nombre']) ?> · <?= h($p['plataforma']) ?> · <?= h($p['formato']) ?> · <?= dinero($p['precio']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="compra__cant">
      <label for="cantidad" class="form-label">Cantidad</label>
      <input type="number" class="form-control" id="cantidad" name="cantidad" min="1" max="5" value="1" required>
    </div>
    <button type="submit" class="ak-btn ak-btn--rojo">Comprar</button>
  </form>
</div>

<h2 class="ak-titulo h3 mb-3">Mis pedidos</h2>
<?php if (!$pedidos): ?>
  <div class="ak-aviso ak-aviso--info"><span>Todavía no compraste nada. Elegí un juego arriba.</span></div>
<?php endif; ?>
<div class="biblioteca">
<?php foreach ($pedidos as $p): ?>
  <article class="ak-ficha">
    <div class="ak-ficha__cab"><h3><?= h($p['juego']) ?> <small>· <?= h($p['plataforma']) ?></small></h3><?= selloEstado($p['estado']) ?></div>
    <div class="ak-ficha__cuerpo">
      <p class="ak-etiqueta mb-2">Pedido #<?= (int) $p['id'] ?> · <?= h(fechaCorta($p['creado'])) ?> · x<?= (int) $p['cantidad'] ?> · <?= dinero($p['total']) ?> · <?= h($p['formato']) ?></p>
      <?php if (!empty($claves[$p['id']])): ?>
        <?php foreach ($claves[$p['id']] as $codigo): ?><div class="ak-codigo"><?= h($codigo) ?></div><?php endforeach; ?>
      <?php elseif ($p['formato'] === 'Digital' && $p['estado'] !== 'cancelado'): ?>
        <p class="mb-0 texto-chico">Tu código aparece acá cuando se confirme el pago.</p>
      <?php elseif ($p['formato'] === 'Físico'): ?>
        <p class="mb-0 texto-chico">Envío físico: seguí el estado en este pedido.</p>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php include INCLUDES . '/footer.php'; ?>
