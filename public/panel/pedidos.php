<?php
/**
 * panel/pedidos.php · listado de pedidos con filtros y, para el personal, las acciones que hacen avanzar cada pedido.
 * Cada acción cambia el estado en una transacción y avisa al cliente en vivo por WebSocket (pagado, código listo,
 * en camino, entregado, cancelado) y, si quedan pocos códigos, al resto del personal.
 */
require_once __DIR__ . '/../../app/inicio.php';

$yo = exigirRol(['Administrador', 'Vendedor'], '../');
$pdo = conectar();
require_once APP . '/pedidos.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirCsrf('../');
    $r = procesarPedidoYNotificar($pdo, (int) ($_POST['pedido'] ?? 0), (string) ($_POST['accion'] ?? ''), $yo['id']);
    avisar($r['ok'] ? 'ok' : 'error', $r['mensaje']);
    redirigir('pedidos.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . ($_SERVER['QUERY_STRING'] ?? '') : ''));
}

$q = trim((string) ($_GET['q'] ?? ''));
$estado = opcion('estado', ['pendiente', 'pagado', 'enviado', 'entregado', 'cancelado']);
$formato = opcion('formato', ['Físico', 'Digital']);
$desde = fechaGet('desde');
$hasta = fechaGet('hasta');
$pagina = entero('pagina', 1, 1, 9999);
$porPagina = 15;

$donde = 'WHERE (:q1 = "" OR u.usuario LIKE :q2 OR pr.nombre LIKE :q3) AND (:e1 = "" OR p.estado = :e2) AND (:f1 = "" OR pr.formato = :f2)
          AND (:d1 = "" OR p.creado >= :d2) AND (:h1 = "" OR p.creado < DATE_ADD(:h2, INTERVAL 1 DAY))';
$params = [':q1' => $q, ':q2' => "%$q%", ':q3' => "%$q%", ':e1' => $estado, ':e2' => $estado, ':f1' => $formato, ':f2' => $formato,
           ':d1' => $desde, ':d2' => $desde ?: '1970-01-01', ':h1' => $hasta, ':h2' => $hasta ?: '1970-01-01'];
$desdeSql = 'FROM pedidos p JOIN usuarios u ON u.id = p.usuario_id JOIN productos pr ON pr.id = p.producto_id';

$sql = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(CASE WHEN p.estado <> 'cancelado' THEN p.total END), 0) $desdeSql $donde");
$sql->execute($params);
[$total, $suma] = $sql->fetch(PDO::FETCH_NUM);
$total = (int) $total;
$paginas = max(1, (int) ceil($total / $porPagina));
$pagina = min($pagina, $paginas);

$sql = $pdo->prepare(
    "SELECT p.id, p.cantidad, p.total, p.estado, p.creado, u.usuario, pr.nombre AS juego, pr.plataforma, pr.formato $desdeSql $donde
      ORDER BY p.creado DESC, p.id DESC LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina)
);
$sql->execute($params);
$pedidos = $sql->fetchAll();

$titulo = 'Pedidos';
$seccion = 'pedidos';
$subtitulo = "$total pedidos · vendido sin cancelados: " . dinero($suma);
$raiz = '../';
include INCLUDES . '/header.php';
?>
<form class="filtros" method="get" action="pedidos.php">
  <div class="filtros__campo filtros__campo--ancho">
    <label for="q" class="form-label">Buscar</label>
    <input type="search" class="form-control" id="q" name="q" value="<?= h($q) ?>" placeholder="Cliente o juego">
  </div>
  <div class="filtros__campo">
    <label for="estado" class="form-label">Estado</label>
    <select class="form-select" id="estado" name="estado"><option value="">Todos</option><?php foreach (['pendiente', 'pagado', 'enviado', 'entregado', 'cancelado'] as $o): ?><option <?= $estado === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select>
  </div>
  <div class="filtros__campo">
    <label for="formato" class="form-label">Formato</label>
    <select class="form-select" id="formato" name="formato"><option value="">Todos</option><?php foreach (['Físico', 'Digital'] as $o): ?><option <?= $formato === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select>
  </div>
  <div class="filtros__campo">
    <label for="desde" class="form-label">Desde</label>
    <input type="date" class="form-control" id="desde" name="desde" value="<?= h($desde) ?>">
  </div>
  <div class="filtros__campo">
    <label for="hasta" class="form-label">Hasta</label>
    <input type="date" class="form-control" id="hasta" name="hasta" value="<?= h($hasta) ?>">
  </div>
  <div class="filtros__botones"><button class="ak-btn" type="submit">Filtrar</button><a class="ak-btn ak-btn--linea" href="pedidos.php">Limpiar</a></div>
</form>

<div class="table-responsive">
  <table class="ak-tabla ak-tabla--apilada">
    <thead><tr><th>N°</th><th>Fecha</th><th>Cliente</th><th>Juego</th><th>Formato</th><th class="ak-num">Total</th><th>Estado</th><th>Acción</th></tr></thead>
    <tbody>
    <?php foreach ($pedidos as $p): ?>
      <tr>
        <td data-label="N°" class="ak-mono">#<?= (int) $p['id'] ?></td>
        <td data-label="Fecha" class="ak-mono"><?= h(fechaCorta($p['creado'])) ?></td>
        <td data-label="Cliente"><?= h($p['usuario']) ?></td>
        <td data-label="Juego" class="titulo-juego"><?= h($p['juego']) ?> <small>· <?= h($p['plataforma']) ?> · x<?= (int) $p['cantidad'] ?></small></td>
        <td data-label="Formato"><?= selloFormato($p['formato']) ?></td>
        <td data-label="Total" class="ak-num ak-mono"><?= dinero($p['total']) ?></td>
        <td data-label="Estado"><?= selloEstado($p['estado']) ?></td>
        <td data-label="Acción" class="acciones">
          <?php
          $acciones = [];
          if ($p['estado'] === 'pendiente') $acciones['confirmar'] = $p['formato'] === 'Digital' ? 'Cobrar y entregar código' : 'Confirmar pago';
          if ($p['estado'] === 'pagado' && $p['formato'] === 'Físico') $acciones['enviar'] = 'Marcar enviado';
          if ($p['estado'] === 'enviado') $acciones['entregar'] = 'Marcar entregado';
          if (in_array($p['estado'], ['pendiente', 'pagado'], true)) $acciones['cancelar'] = 'Cancelar';
          foreach ($acciones as $accion => $texto): ?>
            <form method="post" action="pedidos.php<?= ($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . h(($_SERVER['QUERY_STRING'] ?? '')) : '' ?>" class="d-inline">
              <input type="hidden" name="csrf" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="pedido" value="<?= (int) $p['id'] ?>"><input type="hidden" name="accion" value="<?= h($accion) ?>">
              <button type="submit" class="ak-btn <?= $accion === 'cancelar' ? 'ak-btn--peligro' : 'ak-btn--linea' ?> ak-btn--chico"><?= h($texto) ?></button>
            </form>
          <?php endforeach; ?>
          <?php if (!$acciones): ?><span class="texto-chico">—</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$pedidos): ?><tr><td colspan="8" class="text-center py-4">No hay pedidos con esos filtros.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php paginador($pagina, $paginas); ?>
<?php include INCLUDES . '/footer.php'; ?>
