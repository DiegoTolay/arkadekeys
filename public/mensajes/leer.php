<?php
/** mensajes/leer.php · marca notificaciones como leídas (respaldo de ws.js). POST: csrf y ids[] (o todas=1). */
require_once __DIR__ . '/../../app/inicio.php';

header('Content-Type: application/json; charset=utf-8');
$yo = usuarioActual();
if (!$yo) { http_response_code(401); echo json_encode(['ok' => false, 'mensaje' => 'Sesión vencida.']); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValido()) { http_response_code(403); echo json_encode(['ok' => false, 'mensaje' => 'Pedido no válido.']); exit; }

$pdo = conectar();
$ids = isset($_POST['todas']) ? null : (array) ($_POST['ids'] ?? []);
$marcadas = marcarLeidas($pdo, $yo['id'], $ids);
$pendientes = contarNoLeidas($pdo, $yo['id']);
empujarAWebSocket([$yo['id']], ['tipo' => 'leidas', 'ids' => $marcadas, 'pendientes' => $pendientes]);
echo json_encode(['ok' => true, 'ids' => $marcadas, 'pendientes' => $pendientes]);
