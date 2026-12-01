<?php
/**
 * mensajes/enviar.php · guardar un mensaje y notificar (JSON).
 * Es el camino de respaldo: ws.js manda los mensajes por el WebSocket, pero si la conexión está
 * caída usa este archivo. Guarda en MySQL y le avisa en vivo al destinatario por el canal interno.
 * Pedido: POST con csrf, para (id del destinatario) y texto.
 */
require_once __DIR__ . '/../../app/inicio.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responder(int $codigo, array $datos): never
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

$yo = usuarioActual();
if (!$yo) responder(401, ['ok' => false, 'mensaje' => 'Sesión vencida.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['ok' => false, 'mensaje' => 'Método no permitido.']);
if (!csrfValido()) responder(403, ['ok' => false, 'mensaje' => 'El formulario venció. Recargá la página.']);

try {
    $pdo = conectar();
    [$fila, $error] = guardarMensaje($pdo, $yo['id'], (int) ($_POST['para'] ?? 0), (string) ($_POST['texto'] ?? ''));
    if ($error !== '') responder(422, ['ok' => false, 'mensaje' => $error]);

    $entregado = empujarAWebSocket([(int) $fila['usuario_id']], ['tipo' => 'notificacion', 'notificacion' => $fila]);
    empujarAWebSocket([$yo['id']], ['tipo' => 'enviado', 'mensaje' => $fila, 'tmp' => $_POST['tmp'] ?? null]);
    responder(201, ['ok' => true, 'mensaje' => $fila, 'en_vivo' => $entregado]);
} catch (Throwable $e) {
    responder(500, ['ok' => false, 'mensaje' => 'No se pudo enviar el mensaje.']);
}
