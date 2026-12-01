<?php
/**
 * app/consultas.php · consultas de métricas del panel (TP12)
 *
 * Todas las cifras salen de MySQL en el momento de pedir la página: nada está escrito a mano.
 * Los pedidos cancelados no cuentan como venta.
 */

/** Devuelve la primera columna de la primera fila (para un COUNT o un SUM). */
function valor(PDO $pdo, string $sql, array $params = []): float
{
    $q = $pdo->prepare($sql);
    $q->execute($params);
    return (float) ($q->fetchColumn() ?: 0);
}

/** Métricas del marcador superior. */
function metricas(PDO $pdo): array
{
    $ventas = fn(string $desde, string $hasta) => valor(
        $pdo,
        "SELECT COALESCE(SUM(total), 0) FROM pedidos WHERE estado <> 'cancelado' AND creado >= $desde AND creado < $hasta"
    );
    $actual = $ventas('NOW() - INTERVAL 30 DAY', 'NOW() + INTERVAL 1 DAY');
    $previo = $ventas('NOW() - INTERVAL 60 DAY', 'NOW() - INTERVAL 30 DAY');

    return [
        'ventas30' => $actual,
        'ventas_prev30' => $previo,
        'variacion' => $previo > 0 ? round(($actual - $previo) / $previo * 100, 1) : null,
        'pedidos30' => (int) valor($pdo, "SELECT COUNT(*) FROM pedidos WHERE estado <> 'cancelado' AND creado >= NOW() - INTERVAL 30 DAY"),
        'pendientes' => (int) valor($pdo, "SELECT COUNT(*) FROM pedidos WHERE estado = 'pendiente'"),
        'por_enviar' => (int) valor($pdo, "SELECT COUNT(*) FROM pedidos WHERE estado = 'pagado'"),
        'claves_libres' => (int) valor($pdo, "SELECT COUNT(*) FROM claves WHERE estado = 'disponible'"),
        'claves_vendidas' => (int) valor($pdo, "SELECT COUNT(*) FROM claves WHERE estado = 'vendida'"),
        'clientes' => (int) valor($pdo, "SELECT COUNT(*) FROM usuarios WHERE rol = 'Cliente'"),
        'clientes_nuevos' => (int) valor($pdo, "SELECT COUNT(*) FROM usuarios WHERE rol = 'Cliente' AND fecha_registro >= NOW() - INTERVAL 30 DAY"),
    ];
}

/** Ventas por mes, separadas en digital y físico, de los últimos $meses meses (incluye el mes en curso). */
function ventasPorMes(PDO $pdo, int $meses): array
{
    $q = $pdo->prepare(
        "SELECT DATE_FORMAT(p.creado, '%Y-%m') AS mes,
                COALESCE(SUM(CASE WHEN pr.formato = 'Digital' THEN p.total END), 0) AS digital,
                COALESCE(SUM(CASE WHEN pr.formato = 'Físico' THEN p.total END), 0) AS fisico,
                COUNT(*) AS pedidos
           FROM pedidos p JOIN productos pr ON pr.id = p.producto_id
          WHERE p.estado <> 'cancelado'
            AND p.creado >= DATE_FORMAT(NOW() - INTERVAL :m MONTH, '%Y-%m-01')
          GROUP BY mes ORDER BY mes"
    );
    $q->execute([':m' => $meses - 1]);
    $porMes = array_column($q->fetchAll(), null, 'mes');

    // Se completan los meses sin ventas con ceros para que el eje no tenga saltos
    $salida = [];
    for ($i = $meses - 1; $i >= 0; $i--) {
        $clave = date('Y-m', strtotime("first day of -$i month"));
        $f = $porMes[$clave] ?? ['digital' => 0, 'fisico' => 0, 'pedidos' => 0];
        $salida[] = ['mes' => $clave, 'digital' => (float) $f['digital'], 'fisico' => (float) $f['fisico'], 'pedidos' => (int) $f['pedidos']];
    }
    return $salida;
}

/** Ventas por día de los últimos $dias días (para las mini-gráficas). */
function ventasPorDia(PDO $pdo, int $dias): array
{
    $q = $pdo->prepare(
        "SELECT DATE(creado) AS dia, SUM(total) AS total FROM pedidos
          WHERE estado <> 'cancelado' AND creado >= CURDATE() - INTERVAL :d DAY GROUP BY dia"
    );
    $q->execute([':d' => $dias - 1]);
    $porDia = array_column($q->fetchAll(), 'total', 'dia');
    $salida = [];
    for ($i = $dias - 1; $i >= 0; $i--) {
        $salida[] = (float) ($porDia[date('Y-m-d', strtotime("-$i day"))] ?? 0);
    }
    return $salida;
}

function ventasPorPlataforma(PDO $pdo): array
{
    return $pdo->query(
        "SELECT pr.plataforma, SUM(p.total) AS total, SUM(p.cantidad) AS unidades
           FROM pedidos p JOIN productos pr ON pr.id = p.producto_id
          WHERE p.estado <> 'cancelado' AND p.creado >= NOW() - INTERVAL 12 MONTH
          GROUP BY pr.plataforma ORDER BY total DESC"
    )->fetchAll();
}

function juegosMasVendidos(PDO $pdo, int $limite = 6): array
{
    // Se agrupa por nombre: un mismo juego en dos plataformas o formatos cuenta como uno
    return $pdo->query(
        "SELECT pr.nombre, SUM(p.cantidad) AS unidades, SUM(p.total) AS total
           FROM pedidos p JOIN productos pr ON pr.id = p.producto_id
          WHERE p.estado <> 'cancelado' AND p.creado >= NOW() - INTERVAL 12 MONTH
          GROUP BY pr.nombre ORDER BY unidades DESC, total DESC LIMIT " . (int) $limite
    )->fetchAll();
}

function pedidosPorEstado(PDO $pdo): array
{
    $filas = array_column($pdo->query('SELECT estado, COUNT(*) AS n FROM pedidos GROUP BY estado')->fetchAll(), 'n', 'estado');
    $salida = [];
    foreach (['pendiente', 'pagado', 'enviado', 'entregado', 'cancelado'] as $e) $salida[$e] = (int) ($filas[$e] ?? 0);
    return $salida;
}

/** Productos con poco stock (digitales: códigos que quedan; físicos: unidades). */
function reposicion(PDO $pdo, int $limite = 6): array
{
    return $pdo->query(
        "SELECT id, nombre, plataforma, formato, stock FROM productos WHERE stock < 15 ORDER BY stock, nombre LIMIT " . (int) $limite
    )->fetchAll();
}

function ultimosPedidos(PDO $pdo, int $limite = 8): array
{
    return $pdo->query(
        "SELECT p.id, p.total, p.estado, p.creado, u.usuario, pr.nombre AS juego, pr.plataforma, pr.formato
           FROM pedidos p JOIN usuarios u ON u.id = p.usuario_id JOIN productos pr ON pr.id = p.producto_id
          ORDER BY p.creado DESC, p.id DESC LIMIT " . (int) $limite
    )->fetchAll();
}

/** Todos los datos que necesitan los gráficos, en un solo arreglo (se entrega como JSON). */
function datosGraficos(PDO $pdo, int $meses): array
{
    return [
        'meses' => $meses,
        'mensual' => ventasPorMes($pdo, $meses),
        'plataformas' => ventasPorPlataforma($pdo),
        'top' => juegosMasVendidos($pdo),
        'estados' => pedidosPorEstado($pdo),
        'diario' => ventasPorDia($pdo, 14),
    ];
}
