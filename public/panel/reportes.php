<?php
/** panel/reportes.php · reporte de ventas por rango de fechas, con descarga en CSV. */
require_once __DIR__ . '/../../app/inicio.php';

exigirRol(['Administrador', 'Vendedor'], '../');
$pdo = conectar();

// Rango por defecto: últimos 90 días. Si las fechas vienen al revés se intercambian.
$hasta = fechaGet('hasta') ?: date('Y-m-d');
$desde = fechaGet('desde') ?: date('Y-m-d', strtotime('-90 days'));
if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
$rango = [':d' => $desde, ':h' => $hasta];
$cond = "p.estado <> 'cancelado' AND p.creado >= :d AND p.creado < DATE_ADD(:h, INTERVAL 1 DAY)";

if (isset($_GET['exportar'])) {
    $sql = $pdo->prepare(
        "SELECT p.id, p.creado, u.usuario, pr.nombre, pr.plataforma, pr.formato, p.cantidad, p.total, p.estado
           FROM pedidos p JOIN usuarios u ON u.id = p.usuario_id JOIN productos pr ON pr.id = p.producto_id
          WHERE p.creado >= :d AND p.creado < DATE_ADD(:h, INTERVAL 1 DAY) ORDER BY p.creado"
    );
    $sql->execute($rango);
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"ventas_{$desde}_a_{$hasta}.csv\"");
    $salida = fopen('php://output', 'w');
    fwrite($salida, "\xEF\xBB\xBF");   // marca UTF-8 para que Excel muestre bien las tildes
    fputcsv($salida, ['Pedido', 'Fecha', 'Cliente', 'Juego', 'Plataforma', 'Formato', 'Cantidad', 'Total', 'Estado'], ';');
    foreach ($sql as $fila) {
        // Si un texto empezara con = + - @ Excel lo tomaría como fórmula: se le antepone una comilla
        $fila = array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $fila);
        fputcsv($salida, $fila, ';');
    }
    exit;
}

$resumen = $pdo->prepare("SELECT COUNT(*) AS pedidos, COALESCE(SUM(p.total), 0) AS total, COALESCE(SUM(p.cantidad), 0) AS unidades FROM pedidos p WHERE $cond");
$resumen->execute($rango);
$r = $resumen->fetch();
$ticket = $r['pedidos'] > 0 ? $r['total'] / $r['pedidos'] : 0;

$porFormato = $pdo->prepare("SELECT pr.formato, COUNT(*) AS pedidos, SUM(p.total) AS total FROM pedidos p JOIN productos pr ON pr.id = p.producto_id WHERE $cond GROUP BY pr.formato ORDER BY total DESC");
$porFormato->execute($rango);
$porFormato = $porFormato->fetchAll();

$porPlataforma = $pdo->prepare("SELECT pr.plataforma, COUNT(*) AS pedidos, SUM(p.total) AS total FROM pedidos p JOIN productos pr ON pr.id = p.producto_id WHERE $cond GROUP BY pr.plataforma ORDER BY total DESC");
$porPlataforma->execute($rango);
$porPlataforma = $porPlataforma->fetchAll();

$top = $pdo->prepare("SELECT pr.nombre, SUM(p.cantidad) AS unidades, SUM(p.total) AS total FROM pedidos p JOIN productos pr ON pr.id = p.producto_id WHERE $cond GROUP BY pr.nombre ORDER BY total DESC LIMIT 10");
$top->execute($rango);
$top = $top->fetchAll();
$maximo = $top ? max(array_column($top, 'total')) : 1;

$titulo = 'Reportes';
$seccion = 'reportes';
$subtitulo = 'Ventas del ' . date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta));
$raiz = '../';
include INCLUDES . '/header.php';
?>
<form class="filtros" method="get" action="reportes.php">
  <div class="filtros__campo"><label for="desde" class="form-label">Desde</label><input type="date" class="form-control" id="desde" name="desde" value="<?= h($desde) ?>" max="<?= h(date('Y-m-d')) ?>"></div>
  <div class="filtros__campo"><label for="hasta" class="form-label">Hasta</label><input type="date" class="form-control" id="hasta" name="hasta" value="<?= h($hasta) ?>" max="<?= h(date('Y-m-d')) ?>"></div>
  <div class="filtros__botones">
    <button class="ak-btn" type="submit">Generar</button>
    <a class="ak-btn ak-btn--linea" href="<?= h('reportes.php?' . http_build_query(['desde' => $desde, 'hasta' => $hasta, 'exportar' => 1])) ?>">Descargar CSV</a>
  </div>
</form>

<div class="marcador marcador--3">
  <article class="marcador__celda"><p class="ak-etiqueta">Vendido</p><p class="marcador__valor"><?= dinero($r['total']) ?></p><p class="marcador__nota">sin pedidos cancelados</p></article>
  <article class="marcador__celda"><p class="ak-etiqueta">Pedidos</p><p class="marcador__valor"><?= (int) $r['pedidos'] ?></p><p class="marcador__nota"><?= (int) $r['unidades'] ?> unidades</p></article>
  <article class="marcador__celda"><p class="ak-etiqueta">Ticket promedio</p><p class="marcador__valor"><?= dinero(round($ticket)) ?></p><p class="marcador__nota">por pedido</p></article>
</div>

<div class="row g-4 mt-1">
  <div class="col-lg-6">
    <section class="ak-ficha h-100">
      <div class="ak-ficha__cab"><h2>Por formato</h2></div>
      <div class="table-responsive"><table class="ak-tabla"><thead><tr><th>Formato</th><th class="ak-num">Pedidos</th><th class="ak-num">Total</th></tr></thead><tbody>
        <?php foreach ($porFormato as $f): ?><tr><td><?= selloFormato($f['formato']) ?></td><td class="ak-num ak-mono"><?= (int) $f['pedidos'] ?></td><td class="ak-num ak-mono"><?= dinero($f['total']) ?></td></tr><?php endforeach; ?>
        <?php if (!$porFormato): ?><tr><td colspan="3" class="text-center py-3">Sin ventas en este período.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
  </div>
  <div class="col-lg-6">
    <section class="ak-ficha h-100">
      <div class="ak-ficha__cab"><h2>Por plataforma</h2></div>
      <div class="table-responsive"><table class="ak-tabla"><thead><tr><th>Plataforma</th><th class="ak-num">Pedidos</th><th class="ak-num">Total</th></tr></thead><tbody>
        <?php foreach ($porPlataforma as $f): ?><tr><td class="titulo-juego"><?= h($f['plataforma']) ?></td><td class="ak-num ak-mono"><?= (int) $f['pedidos'] ?></td><td class="ak-num ak-mono"><?= dinero($f['total']) ?></td></tr><?php endforeach; ?>
        <?php if (!$porPlataforma): ?><tr><td colspan="3" class="text-center py-3">Sin ventas en este período.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
  </div>
  <div class="col-12">
    <section class="ak-ficha">
      <div class="ak-ficha__cab"><h2>Los 10 juegos con más ventas</h2><span class="ak-etiqueta">por monto</span></div>
      <ol class="ranking">
        <?php foreach ($top as $i => $j): ?>
          <li>
            <span class="ranking__n ak-mono"><?= sprintf('%02d', $i + 1) ?></span>
            <span class="ranking__juego titulo-juego"><?= h($j['nombre']) ?> <small>· <?= (int) $j['unidades'] ?> u.</small></span>
            <span class="ranking__barra" role="img" aria-label="<?= h(dinero($j['total'])) ?>"><i style="width: <?= round($j['total'] / $maximo * 100) ?>%"></i></span>
            <span class="ranking__monto ak-mono"><?= dinero($j['total']) ?></span>
          </li>
        <?php endforeach; ?>
        <?php if (!$top): ?><li>Sin ventas en este período.</li><?php endif; ?>
      </ol>
    </section>
  </div>
</div>
<?php include INCLUDES . '/footer.php'; ?>
