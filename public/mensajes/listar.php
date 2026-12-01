<?php
/**
 * mensajes/listar.php · lectura de datos para el panel (JSON). Siempre del usuario con sesión.
 *   ?modo=historial&tipo=&no_leidas=1&pagina=1     historial de notificaciones
 *   ?modo=conversacion&con=ID                      mensajes entre yo y otro usuario (y los marca como leídos)
 *   ?modo=contactos&q=texto                        contactos para el chat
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
session_write_close();   // la sesión ya no hace falta: no bloquea otros pedidos del mismo usuario mientras se consulta

try {
    $pdo = conectar();
    $modo = $_GET['modo'] ?? 'historial';

    if ($modo === 'contactos') {
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 40);
        echo json_encode(['ok' => true, 'contactos' => listarContactos($pdo, $yo['id'], $q)], JSON_UNESCAPED_UNICODE);
    } elseif ($modo === 'conversacion') {
        $con = (int) ($_GET['con'] ?? 0);
        if ($con <= 0 || $con === $yo['id'] || nombreVisible($pdo, $con) === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'mensaje' => 'Ese contacto no existe.']);
            exit;
        }
        $leidos = marcarConversacionLeida($pdo, $yo['id'], $con);
        echo json_encode(['ok' => true, 'con' => $con, 'nombre' => nombreVisible($pdo, $con), 'leidos' => $leidos,
                          'pendientes' => contarNoLeidas($pdo, $yo['id']), 'mensajes' => conversacion($pdo, $yo['id'], $con)], JSON_UNESCAPED_UNICODE);
    } else {
        $tipo = in_array($_GET['tipo'] ?? '', TIPOS_NOTIFICACION, true) ? $_GET['tipo'] : '';
        $pagina = max(1, min(9999, (int) ($_GET['pagina'] ?? 1)));
        echo json_encode(['ok' => true, 'pendientes' => contarNoLeidas($pdo, $yo['id'])]
            + listarHistorial($pdo, $yo['id'], $tipo, isset($_GET['no_leidas']), $pagina), JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'mensaje' => 'No se pudieron leer los datos.']);
}
