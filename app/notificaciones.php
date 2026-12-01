<?php
/**
 * app/notificaciones.php · lógica de notificaciones y mensajes (TP12)
 *
 * Lo usan DOS programas distintos:
 *   - las páginas PHP (Apache / php -S), que atienden cada pedido y terminan
 *   - ratchet-server.php, un proceso que queda corriendo y mantiene los WebSockets abiertos
 * Por eso este archivo NO inicia sesión ni imprime HTML: solo funciones sobre PDO.
 *
 * Una notificación es una fila de la tabla `notificaciones`. Un mensaje de chat es una
 * notificación de tipo 'mensaje' con remitente: la conversación entre A y B son las filas
 * donde (usuario_id = A y remitente_id = B) o (usuario_id = B y remitente_id = A).
 */

const TIPOS_NOTIFICACION = ['mensaje', 'pedido', 'clave', 'stock', 'sistema'];
const LARGO_MAXIMO_MENSAJE = 500;
const DURACION_TOKEN_WS = 3600;   // segundos que vale el pase para abrir el WebSocket

// ---------------------------------------------------------------------------
// Configuración (variables de entorno, ver config/entorno.php)
// ---------------------------------------------------------------------------
function secretoApp(): string
{
    return env('APP_SECRETO', 'arkadekeys-secreto-de-desarrollo-cambialo-al-publicar');
}

function puertoWs(): int
{
    return (int) env('WS_PORT', '9880');
}

function puertoCanalInterno(): int
{
    return (int) env('WS_CANAL_PORT', '9881');
}

// ---------------------------------------------------------------------------
// Pase de acceso al WebSocket
//
// El navegador no puede mandar cabeceras propias al abrir un WebSocket y el servidor Ratchet
// no comparte la sesión PHP. Entonces PHP (que sí sabe quién está logueado) entrega un pase
// firmado con HMAC: "id.vencimiento.firma". El servidor lo verifica con el mismo secreto.
// Nadie puede fabricar un pase para otro usuario sin conocer el secreto.
// ---------------------------------------------------------------------------
function crearTokenWs(int $usuarioId, int $duracion = DURACION_TOKEN_WS): string
{
    $datos = $usuarioId . '.' . (time() + $duracion);
    return $datos . '.' . hash_hmac('sha256', $datos, secretoApp());
}

/** Devuelve el id de usuario si el pase es auténtico y no venció; si no, null. */
function verificarTokenWs(string $token): ?int
{
    $partes = explode('.', $token);
    if (count($partes) !== 3 || !ctype_digit($partes[0]) || !ctype_digit($partes[1])) return null;
    $esperado = hash_hmac('sha256', $partes[0] . '.' . $partes[1], secretoApp());
    if (!hash_equals($esperado, $partes[2])) return null;
    if ((int) $partes[1] < time()) return null;
    return (int) $partes[0];
}

// ---------------------------------------------------------------------------
// Consultas
// ---------------------------------------------------------------------------
const CAMPOS_NOTIFICACION =
    "n.id, n.usuario_id, n.remitente_id, n.tipo, n.titulo, n.mensaje, n.leida,
     DATE_FORMAT(n.creada, '%d/%m/%Y %H:%i') AS fecha,
     TIMESTAMPDIFF(SECOND, n.creada, NOW()) AS hace_seg,
     COALESCE(NULLIF(CONCAT_WS(' ', r.nombre, r.apellido), ''), r.usuario) AS remitente";

/** Inserta una notificación y la devuelve completa (con la fecha que puso MySQL). */
function crearNotificacion(PDO $pdo, int $destino, ?int $remitente, string $tipo, string $titulo, string $mensaje): array
{
    if (!in_array($tipo, TIPOS_NOTIFICACION, true)) throw new InvalidArgumentException('Tipo de notificación inválido');
    $pdo->prepare('INSERT INTO notificaciones (usuario_id, remitente_id, tipo, titulo, mensaje) VALUES (:u, :r, :t, :ti, :m)')
        ->execute([':u' => $destino, ':r' => $remitente, ':t' => $tipo, ':ti' => mb_substr($titulo, 0, 120), ':m' => $mensaje]);
    return obtenerNotificacion($pdo, (int) $pdo->lastInsertId());
}

function obtenerNotificacion(PDO $pdo, int $id): array
{
    $q = $pdo->prepare('SELECT ' . CAMPOS_NOTIFICACION . ' FROM notificaciones n LEFT JOIN usuarios r ON r.id = n.remitente_id WHERE n.id = :id');
    $q->execute([':id' => $id]);
    return $q->fetch() ?: [];
}

/** Valida y limpia el texto de un mensaje. Devuelve [texto, error]. */
function limpiarTexto(string $texto): array
{
    $texto = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texto) ?? '');
    if ($texto === '') return ['', 'Escribí un mensaje.'];
    if (mb_strlen($texto) > LARGO_MAXIMO_MENSAJE) return ['', 'El mensaje no puede pasar de ' . LARGO_MAXIMO_MENSAJE . ' caracteres.'];
    return [$texto, ''];
}

function nombreVisible(PDO $pdo, int $usuarioId): ?string
{
    $q = $pdo->prepare("SELECT COALESCE(NULLIF(CONCAT_WS(' ', nombre, apellido), ''), usuario) FROM usuarios WHERE id = :id");
    $q->execute([':id' => $usuarioId]);
    $n = $q->fetchColumn();
    return $n === false ? null : (string) $n;
}

/**
 * Guarda un mensaje de chat de $de para $para. Devuelve [fila, error].
 * La fila ya está lista para mandarse como JSON.
 */
function guardarMensaje(PDO $pdo, int $de, int $para, string $texto): array
{
    if ($de === $para) return [null, 'No podés escribirte a vos mismo.'];
    [$texto, $error] = limpiarTexto($texto);
    if ($error !== '') return [null, $error];
    $nombre = nombreVisible($pdo, $de);
    if (nombreVisible($pdo, $para) === null || $nombre === null) return [null, 'Ese usuario no existe.'];
    return [crearNotificacion($pdo, $para, $de, 'mensaje', 'Mensaje de ' . $nombre, $texto), ''];
}

/** Historial de notificaciones de un usuario, con filtros y paginación. */
function listarHistorial(PDO $pdo, int $usuarioId, string $tipo = '', bool $soloNoLeidas = false, int $pagina = 1, int $porPagina = 15): array
{
    $donde = 'WHERE n.usuario_id = :u AND (:t1 = "" OR n.tipo = :t2)' . ($soloNoLeidas ? ' AND n.leida = 0' : '');
    $params = [':u' => $usuarioId, ':t1' => $tipo, ':t2' => $tipo];

    $q = $pdo->prepare("SELECT COUNT(*) FROM notificaciones n $donde");
    $q->execute($params);
    $total = (int) $q->fetchColumn();

    $q = $pdo->prepare(
        'SELECT ' . CAMPOS_NOTIFICACION . " FROM notificaciones n LEFT JOIN usuarios r ON r.id = n.remitente_id $donde
          ORDER BY n.creada DESC, n.id DESC LIMIT " . (int) $porPagina . ' OFFSET ' . (max(0, $pagina - 1) * (int) $porPagina)
    );
    $q->execute($params);
    return ['total' => $total, 'pagina' => $pagina, 'paginas' => max(1, (int) ceil($total / $porPagina)), 'notificaciones' => $q->fetchAll()];
}

function contarNoLeidas(PDO $pdo, int $usuarioId): int
{
    $q = $pdo->prepare('SELECT COUNT(*) FROM notificaciones WHERE usuario_id = :u AND leida = 0');
    $q->execute([':u' => $usuarioId]);
    return (int) $q->fetchColumn();
}

/** Marca como leídas las notificaciones indicadas (o todas si $ids es null). Solo las del propio usuario. */
function marcarLeidas(PDO $pdo, int $usuarioId, ?array $ids = null): array
{
    if ($ids === null) {
        $q = $pdo->prepare('SELECT id FROM notificaciones WHERE usuario_id = :u AND leida = 0');
        $q->execute([':u' => $usuarioId]);
        $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    if (!$ids) return [];
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $q = $pdo->prepare("UPDATE notificaciones SET leida = 1 WHERE usuario_id = ? AND id IN ($marcas)");
    $q->execute([$usuarioId, ...$ids]);
    return $ids;
}

/** Marca como leídos los mensajes que $otro le mandó a $yo. Devuelve los ids marcados. */
function marcarConversacionLeida(PDO $pdo, int $yo, int $otro): array
{
    $q = $pdo->prepare("SELECT id FROM notificaciones WHERE usuario_id = :yo AND remitente_id = :o AND tipo = 'mensaje' AND leida = 0");
    $q->execute([':yo' => $yo, ':o' => $otro]);
    return marcarLeidas($pdo, $yo, array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)));
}

/** Últimos mensajes entre dos usuarios, del más viejo al más nuevo. */
function conversacion(PDO $pdo, int $yo, int $otro, int $limite = 50): array
{
    $q = $pdo->prepare(
        'SELECT ' . CAMPOS_NOTIFICACION . " FROM notificaciones n LEFT JOIN usuarios r ON r.id = n.remitente_id
          WHERE n.tipo = 'mensaje' AND ((n.usuario_id = :a1 AND n.remitente_id = :b1) OR (n.usuario_id = :b2 AND n.remitente_id = :a2))
          ORDER BY n.creada DESC, n.id DESC LIMIT " . (int) $limite
    );
    $q->execute([':a1' => $yo, ':b1' => $otro, ':b2' => $otro, ':a2' => $yo]);
    return array_reverse($q->fetchAll());
}

/**
 * Contactos para el chat: quienes ya hablaron conmigo y el personal de la tienda; si hay búsqueda,
 * cualquier usuario cuyo nombre coincida. Cada uno trae cuántos mensajes suyos tengo sin leer.
 */
function listarContactos(PDO $pdo, int $yo, string $busqueda = ''): array
{
    $q = $pdo->prepare(
        "SELECT u.id, u.usuario, u.rol,
                COALESCE(NULLIF(CONCAT_WS(' ', u.nombre, u.apellido), ''), u.usuario) AS nombre,
                (SELECT COUNT(*) FROM notificaciones n WHERE n.usuario_id = :yo1 AND n.remitente_id = u.id AND n.tipo = 'mensaje' AND n.leida = 0) AS sin_leer,
                (SELECT MAX(n.id) FROM notificaciones n WHERE n.tipo = 'mensaje'
                    AND ((n.usuario_id = :yo2 AND n.remitente_id = u.id) OR (n.usuario_id = u.id AND n.remitente_id = :yo3))) AS ultimo
           FROM usuarios u
          WHERE u.id <> :yo4 AND u.rol <> 'Invitado'
            AND (CASE WHEN :b1 = '' THEN (u.rol IN ('Administrador', 'Vendedor') OR EXISTS (
                        SELECT 1 FROM notificaciones n WHERE n.tipo = 'mensaje'
                           AND ((n.usuario_id = :yo5 AND n.remitente_id = u.id) OR (n.usuario_id = u.id AND n.remitente_id = :yo6))))
                      ELSE (u.usuario LIKE :b2 OR u.nombre LIKE :b3 OR u.apellido LIKE :b4) END)
          ORDER BY (ultimo IS NULL), ultimo DESC, nombre LIMIT 20"
    );
    $like = '%' . addcslashes($busqueda, '%_\\') . '%';
    $q->execute([':yo1' => $yo, ':yo2' => $yo, ':yo3' => $yo, ':yo4' => $yo, ':yo5' => $yo, ':yo6' => $yo,
                 ':b1' => $busqueda, ':b2' => $like, ':b3' => $like, ':b4' => $like]);
    return $q->fetchAll();
}

/** Ids de los usuarios con cierto rol (para avisar a todo el personal, por ejemplo). */
function idsPorRol(PDO $pdo, array $roles): array
{
    $marcas = implode(',', array_fill(0, count($roles), '?'));
    $q = $pdo->prepare("SELECT id FROM usuarios WHERE rol IN ($marcas)");
    $q->execute($roles);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
}

// ---------------------------------------------------------------------------
// Aviso al servidor WebSocket desde PHP
//
// Cuando algo ocurre en una página PHP (un cliente compra, un vendedor confirma un pago), PHP
// guarda la notificación en MySQL y le pasa el aviso al proceso Ratchet por un canal interno
// (un socket TCP en 127.0.0.1) para que la entregue al instante a quien esté conectado.
// Si el servidor no está encendido, no pasa nada grave: la notificación ya está guardada y
// la persona la ve en su historial al entrar.
// ---------------------------------------------------------------------------
function empujarAWebSocket(array $destinos, array $payload): bool
{
    $socket = @stream_socket_client('tcp://127.0.0.1:' . puertoCanalInterno(), $codigo, $mensaje, 0.5);
    if (!$socket) return false;
    $linea = json_encode(['clave' => secretoApp(), 'destinos' => array_values($destinos), 'payload' => $payload], JSON_UNESCAPED_UNICODE) . "\n";
    $ok = @fwrite($socket, $linea) !== false;
    fclose($socket);
    return $ok;
}

/** Guarda una notificación y se la entrega en vivo al destinatario. Devuelve la fila. */
function notificar(PDO $pdo, int $destino, ?int $remitente, string $tipo, string $titulo, string $mensaje): array
{
    $fila = crearNotificacion($pdo, $destino, $remitente, $tipo, $titulo, $mensaje);
    empujarAWebSocket([$destino], ['tipo' => 'notificacion', 'notificacion' => $fila]);
    return $fila;
}
