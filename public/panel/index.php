<?php
/** panel/index.php · resumen: métricas calculadas en MySQL y gráficos con datos reales. */
require_once __DIR__ . '/../../app/inicio.php';
require_once APP . '/consultas.php';

exigirRol(['Administrador', 'Vendedor'], '../');
$pdo = conectar();
$m = metricas($pdo);
$repos = reposicion($pdo);
$pedidos = ultimosPedidos($pdo);
$meses = entero('meses', 12, 6, 12) === 6 ? 6 : 12;

$titulo = 'Resumen';
$seccion = 'resumen';
$subtitulo = date('d/m/Y') . ' · datos en vivo de MySQL';
$scripts = ['assets/vendor/chart.umd.js', 'assets/js/charts.js'];
$raiz = '../';
include INCLUDES . '/header.php';

$var = $m['variacion'];
?>
<div class="marcador">
  <article class="marcador__celda">
    <p class="ak-etiqueta">Ventas · últimos 30 días</p>
    <p class="marcador__valor"><?= dinero($m['ventas30']) ?></p>
    <p class="marcador__nota">
      <?php if ($var === null): ?>sin período anterior
      <?php else: ?><span class="<?= $var >= 0 ? 'sube' : 'baja' ?>"><?= $var >= 0 ? '▲' : '▼' ?> <?= h(number_format(abs($var), 1, ',', '.')) ?>%</span> vs. 30 días previos<?php endif; ?>
    </p>
    <div class="marcador__spark" data-spark="diario" aria-hidden="true"></div>
  </article>
  <article class="marcador__celda">
    <p class="ak-etiqueta">Pedidos pendientes</p>
    <p class="marcador__valor"><?= $m['pendientes'] ?></p>
    <p class="marcador__nota"><?= $m['por_enviar'] ?> pagados por enviar</p>
  </article>
  <article class="marcador__celda">
    <p class="ak-etiqueta">Códigos disponibles</p>
    <p class="marcador__valor"><?= number_format($m['claves_libres'], 0, ',', '.') ?></p>
    <p class="marcador__nota"><?= number_format($m['claves_vendidas'], 0, ',', '.') ?> ya entregados</p>
  </article>
  <article class="marcador__celda">
    <p class="ak-etiqueta">Clientes</p>
    <p class="marcador__valor"><?= $m['clientes'] ?></p>
    <p class="marcador__nota"><?= $m['clientes_nuevos'] ?> nuevos en 30 días</p>
  </article>
</div>

<div class="row g-4 mt-1">
  <div class="col-xl-8">
    <section class="ak-ficha h-100" aria-labelledby="t-mensual">
      <div class="ak-ficha__cab">
        <h2 id="t-mensual">Ventas por mes</h2>
        <div class="rango" role="group" aria-label="Período">
          <button type="button" class="ak-btn ak-btn--chico <?= $meses === 6 ? '' : 'ak-btn--linea' ?>" data-meses="6" aria-pressed="<?= $meses === 6 ? 'true' : 'false' ?>">6 meses</button>
          <button type="button" class="ak-btn ak-btn--chico <?= $meses === 12 ? '' : 'ak-btn--linea' ?>" data-meses="12" aria-pressed="<?= $meses === 12 ? 'true' : 'false' ?>">12 meses</button>
        </div>
      </div>
      <div class="ak-ficha__cuerpo">
        <div class="grafico"><canvas id="graf-mensual" role="img" aria-label="Barras de ventas por mes, digital y físico"></canvas></div>
        <p class="estado-grafico ak-ayuda" id="estado-grafico" role="status"></p>
      </div>
    </section>
  </div>
  <div class="col-xl-4">
    <section class="ak-ficha h-100" aria-labelledby="t-plat">
      <div class="ak-ficha__cab"><h2 id="t-plat">Ventas por plataforma</h2><span class="ak-etiqueta">12 meses</span></div>
      <div class="ak-ficha__cuerpo"><div class="grafico"><canvas id="graf-plataforma" role="img" aria-label="Dona de ventas por plataforma"></canvas></div></div>
    </section>
  </div>
  <div class="col-xl-6">
    <section class="ak-ficha h-100" aria-labelledby="t-top">
      <div class="ak-ficha__cab"><h2 id="t-top">Juegos más vendidos</h2><span class="ak-etiqueta">unidades · 12 meses</span></div>
      <div class="ak-ficha__cuerpo"><div class="grafico"><canvas id="graf-top" role="img" aria-label="Barras horizontales de juegos más vendidos"></canvas></div></div>
    </section>
  </div>
  <div class="col-xl-6">
    <section class="ak-ficha h-100" aria-labelledby="t-estados">
      <div class="ak-ficha__cab"><h2 id="t-estados">Pedidos por estado</h2><span class="ak-etiqueta">todos los pedidos</span></div>
      <div class="ak-ficha__cuerpo"><div class="grafico"><canvas id="graf-estados" role="img" aria-label="Barras de pedidos por estado"></canvas></div></div>
    </section>
  </div>

  <div class="col-xl-7">
    <section class="ak-ficha h-100" aria-labelledby="t-ult">
      <div class="ak-ficha__cab"><h2 id="t-ult">Últimos pedidos</h2><a href="pedidos.php" class="ak-etiqueta">ver todos</a></div>
      <div class="table-responsive">
        <table class="ak-tabla ak-tabla--apilada">
          <thead><tr><th>N°</th><th>Cliente</th><th>Juego</th><th class="ak-num">Total</th><th>Estado</th></tr></thead>
          <tbody>
          <?php foreach ($pedidos as $p): ?>
            <tr>
              <td data-label="N°" class="ak-mono">#<?= (int) $p['id'] ?></td>
              <td data-label="Cliente"><?= h($p['usuario']) ?></td>
              <td data-label="Juego" class="titulo-juego"><?= h($p['juego']) ?> <small>· <?= h($p['plataforma']) ?></small></td>
              <td data-label="Total" class="ak-num ak-mono"><?= dinero($p['total']) ?></td>
              <td data-label="Estado"><?= selloEstado($p['estado']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
  <div class="col-xl-5">
    <section class="ak-ficha h-100" aria-labelledby="t-repo">
      <div class="ak-ficha__cab"><h2 id="t-repo">Para reponer</h2><a href="productos.php?orden=stock" class="ak-etiqueta">ver stock</a></div>
      <ul class="reposicion">
        <?php foreach ($repos as $r): $pct = min(100, max(3, $r['stock'] / 15 * 100)); ?>
          <li>
            <div class="d-flex justify-content-between gap-2">
              <span class="titulo-juego"><?= h($r['nombre']) ?> <small>· <?= h($r['plataforma']) ?> · <?= h($r['formato']) ?></small></span>
              <span class="ak-mono"><?= (int) $r['stock'] ?> <?= $r['formato'] === 'Digital' ? 'códigos' : 'u.' ?></span>
            </div>
            <div class="medidor" role="img" aria-label="Stock <?= (int) $r['stock'] ?> de 15"><i style="width: <?= round($pct) ?>%"></i></div>
          </li>
        <?php endforeach; ?>
        <?php if (!$repos): ?><li>Todo el catálogo tiene stock suficiente.</li><?php endif; ?>
      </ul>
    </section>
  </div>
</div>
<?php include INCLUDES . '/footer.php'; ?>
