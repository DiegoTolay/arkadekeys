<?php
/**
 * panel/datos.php · entrega los datos de los gráficos en JSON.
 * charts.js lo consulta con fetch(); si cambia el rango, vuelve a pedirlo sin recargar la página.
 */
require_once __DIR__ . '/../../app/inicio.php';
require_once APP . '/consultas.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Sin sesión o sin rol: JSON de error (no una redirección a HTML, que el gráfico no sabría leer)
$yo = usuarioActual();
if (!$yo) { http_response_code(401); echo json_encode(['ok' => false, 'mensaje' => 'Sesión vencida.']); exit; }
if (!in_array($yo['rol'], ['Administrador', 'Vendedor'], true)) { http_response_code(403); echo json_encode(['ok' => false, 'mensaje' => 'Sin permiso.']); exit; }

$meses = (int) ($_GET['meses'] ?? 12);
if (!in_array($meses, [6, 12], true)) $meses = 12;

try {
    echo json_encode(['ok' => true] + datosGraficos(conectar(), $meses), JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'mensaje' => 'No se pudieron leer los datos.']);
}
