<?php
/**
 * mensajes/token.php · entrega el pase firmado para abrir el WebSocket.
 * ws.js lo pide cada vez que va a conectarse (así un pase vencido nunca se reutiliza).
 */
require_once __DIR__ . '/../../app/inicio.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$yo = usuarioActual();
if (!$yo) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'mensaje' => 'Sesión vencida.']);
    exit;
}
$_SESSION['actividad'] = time();
echo json_encode(['ok' => true, 'token' => crearTokenWs($yo['id']), 'url' => urlWebSocket()]);
