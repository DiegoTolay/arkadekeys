<?php
/**
 * ratchet-server.php · servidor WebSocket (TP12)
 *
 * Se enciende desde una terminal, en la carpeta del proyecto:
 *      php ratchet-server.php
 * y queda corriendo (Ctrl+C lo apaga). Hace dos cosas a la vez, en un mismo bucle de eventos:
 *
 *   1. Atiende a los navegadores por WebSocket:   ws://localhost:9880/notificaciones?token=...
 *   2. Atiende a PHP por un canal interno (TCP 127.0.0.1:9881) para que las páginas puedan
 *      mandar avisos en vivo (nuevo pedido, código listo, stock bajo).
 *
 * Mensajes del navegador al servidor (JSON):
 *      {"tipo":"mensaje",  "para":2, "texto":"Hola", "tmp":"c1"}   enviar un mensaje de chat
 *      {"tipo":"leer",     "ids":[5,6]}                            marcar notificaciones como leídas
 *      {"tipo":"leer_todas"}
 *      {"tipo":"escribiendo", "para":2}                            "está escribiendo…"
 *      {"tipo":"ping"}                                             mantiene viva la conexión
 *
 * Mensajes del servidor al navegador: hola, notificacion, enviado, leidas, presencia, escribiendo, error, pong.
 */
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/conexion.php';      // incluye config/entorno.php (lee el .env)
require __DIR__ . '/app/notificaciones.php';   // sin sesión ni HTML: el servidor WebSocket corre en la terminal

use Ratchet\ConnectionInterface;
use Ratchet\MessageComponentInterface;
use Ratchet\Http\HttpServer;
use Ratchet\Http\OriginCheck;
use Ratchet\Server\IoServer;
use Ratchet\WebSocket\WsServer;
use React\EventLoop\Loop;
use React\Socket\SocketServer;

// Ratchet 0.4 todavía crea propiedades dinámicas: PHP 8.2+ lo avisa como "deprecated". No afecta al funcionamiento.
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('America/Argentina/Buenos_Aires');

function registrar(string $texto): void
{
    echo '[' . date('H:i:s') . '] ' . $texto . PHP_EOL;
}

class ServidorNotificaciones implements MessageComponentInterface
{
    /** @var SplObjectStorage<ConnectionInterface, int> conexión => id de usuario */
    private SplObjectStorage $conexiones;
    /** @var array<int, SplObjectStorage> id de usuario => sus conexiones (puede tener varias pestañas abiertas) */
    private array $porUsuario = [];
    /** @var array<int, float[]> id de conexión => momentos de sus últimos mensajes (límite de velocidad) */
    private array $envios = [];
    private ?PDO $pdo = null;

    public function __construct()
    {
        $this->conexiones = new SplObjectStorage();
    }

    /** Conexión a MySQL que se reabre sola si el servidor la cerró por inactividad. */
    private function bd(): PDO
    {
        try {
            if ($this->pdo) {
                $this->pdo->query('SELECT 1');
                return $this->pdo;
            }
        } catch (PDOException $e) {
            registrar('MySQL cerró la conexión; se vuelve a abrir.');
        }
        $this->pdo = conectar(true);   // true: crear una conexión nueva en lugar de reusar la anterior
        return $this->pdo;
    }

    // ----------------------------------------------------------------- navegadores
    public function onOpen(ConnectionInterface $conn): void
    {
        // Solo existe una "sala": /notificaciones
        if ($conn->httpRequest->getUri()->getPath() !== '/notificaciones') {
            $conn->close();
            return;
        }
        parse_str($conn->httpRequest->getUri()->getQuery(), $query);
        $usuarioId = verificarTokenWs((string) ($query['token'] ?? ''));

        // Sin pase válido no se acepta la conexión: se avisa y se cierra
        if ($usuarioId === null) {
            registrar('Conexión rechazada: pase inválido o vencido.');
            $conn->send(json_encode(['tipo' => 'error', 'codigo' => 'token', 'mensaje' => 'Sesión inválida o vencida.']));
            $conn->close();
            return;
        }

        $primera = empty($this->porUsuario[$usuarioId]);
        $this->conexiones->attach($conn, $usuarioId);
        $this->porUsuario[$usuarioId] ??= new SplObjectStorage();
        $this->porUsuario[$usuarioId]->attach($conn);

        registrar("Usuario #$usuarioId conectado (" . count($this->porUsuario[$usuarioId]) . ' pestaña/s, ' . count($this->porUsuario) . ' usuarios en línea).');
        $this->enviar($conn, ['tipo' => 'hola', 'yo' => $usuarioId, 'en_linea' => array_keys($this->porUsuario)]);

        // Presencia: solo se avisa al conectarse la primera pestaña de esa persona
        if ($primera) $this->difundir(['tipo' => 'presencia', 'usuario_id' => $usuarioId, 'en_linea' => true], $usuarioId);
    }

    public function onMessage(ConnectionInterface $from, $mensaje): void
    {
        if (!$this->conexiones->contains($from)) return;
        $yo = $this->conexiones[$from];

        if (strlen($mensaje) > 4000) {
            $this->enviar($from, ['tipo' => 'error', 'mensaje' => 'Mensaje demasiado largo.']);
            return;
        }
        $datos = json_decode($mensaje, true);
        if (!is_array($datos) || !isset($datos['tipo']) || !is_string($datos['tipo'])) {
            $this->enviar($from, ['tipo' => 'error', 'mensaje' => 'Formato de mensaje inválido.']);
            return;
        }

        try {
            switch ($datos['tipo']) {
                case 'ping':
                    $this->enviar($from, ['tipo' => 'pong']);
                    break;

                case 'mensaje':
                    $this->recibirMensaje($from, $yo, $datos);
                    break;

                case 'leer':
                case 'leer_todas':
                    $ids = $datos['tipo'] === 'leer_todas' ? null : (is_array($datos['ids'] ?? null) ? $datos['ids'] : []);
                    $marcadas = marcarLeidas($this->bd(), $yo, $ids);
                    // Se avisa a todas las pestañas del usuario para que sincronicen el contador
                    $this->aUsuario($yo, ['tipo' => 'leidas', 'ids' => $marcadas, 'pendientes' => contarNoLeidas($this->bd(), $yo)]);
                    break;

                case 'escribiendo':
                    $para = (int) ($datos['para'] ?? 0);
                    if ($para > 0 && $para !== $yo) $this->aUsuario($para, ['tipo' => 'escribiendo', 'de' => $yo]);
                    break;

                default:
                    $this->enviar($from, ['tipo' => 'error', 'mensaje' => 'Tipo de mensaje desconocido.']);
            }
        } catch (Throwable $e) {
            registrar('Error al procesar un mensaje: ' . $e->getMessage());
            $this->enviar($from, ['tipo' => 'error', 'mensaje' => 'No se pudo procesar el mensaje. Intentá de nuevo.']);
        }
    }

    private function recibirMensaje(ConnectionInterface $from, int $yo, array $datos): void
    {
        $tmp = is_string($datos['tmp'] ?? null) ? mb_substr($datos['tmp'], 0, 30) : null;

        // Límite de velocidad: 10 mensajes cada 10 segundos por conexión (frena el spam)
        $id = spl_object_id($from);
        $ahora = microtime(true);
        $this->envios[$id] = array_values(array_filter($this->envios[$id] ?? [], fn($t) => $ahora - $t < 10));
        if (count($this->envios[$id]) >= 10) {
            $this->enviar($from, ['tipo' => 'error', 'tmp' => $tmp, 'mensaje' => 'Estás escribiendo demasiado rápido. Esperá unos segundos.']);
            return;
        }
        $this->envios[$id][] = $ahora;

        // El remitente es el usuario del pase, nunca un dato que mande el navegador
        [$fila, $error] = guardarMensaje($this->bd(), $yo, (int) ($datos['para'] ?? 0), (string) ($datos['texto'] ?? ''));
        if ($error !== '') {
            $this->enviar($from, ['tipo' => 'error', 'tmp' => $tmp, 'mensaje' => $error]);
            return;
        }

        registrar("Mensaje #{$fila['id']}: usuario #$yo -> #{$fila['usuario_id']}");
        $this->aUsuario((int) $fila['usuario_id'], ['tipo' => 'notificacion', 'notificacion' => $fila]);   // al destinatario
        $this->aUsuario($yo, ['tipo' => 'enviado', 'mensaje' => $fila, 'tmp' => $tmp]);                    // confirmación a quien lo envió (todas sus pestañas)
    }

    public function onClose(ConnectionInterface $conn): void
    {
        if (!$this->conexiones->contains($conn)) return;   // conexión rechazada: nunca llegó a registrarse
        $usuarioId = $this->conexiones[$conn];
        $this->conexiones->detach($conn);
        unset($this->envios[spl_object_id($conn)]);
        $this->porUsuario[$usuarioId]->detach($conn);

        if (count($this->porUsuario[$usuarioId]) === 0) {
            unset($this->porUsuario[$usuarioId]);
            $this->difundir(['tipo' => 'presencia', 'usuario_id' => $usuarioId, 'en_linea' => false]);
        }
        registrar("Usuario #$usuarioId desconectado (" . count($this->porUsuario) . ' usuarios en línea).');
    }

    public function onError(ConnectionInterface $conn, Exception $e): void
    {
        registrar('Error de conexión: ' . $e->getMessage());
        $conn->close();
    }

    // ----------------------------------------------------------------- canal interno (PHP -> servidor)
    /** Recibe una línea JSON de PHP: {"clave":..., "destinos":[ids], "payload":{...}} y la entrega. */
    public function desdePhp(string $linea): void
    {
        $d = json_decode($linea, true);
        if (!is_array($d) || !hash_equals(secretoApp(), (string) ($d['clave'] ?? '')) || !is_array($d['payload'] ?? null)) {
            registrar('Canal interno: aviso ignorado (formato o clave incorrectos).');
            return;
        }
        foreach (array_unique(array_map('intval', $d['destinos'] ?? [])) as $destino) {
            $this->aUsuario($destino, $d['payload']);
        }
        registrar('Aviso de PHP entregado a ' . count($d['destinos'] ?? []) . ' usuario/s.');
    }

    // ----------------------------------------------------------------- envío
    private function enviar(ConnectionInterface $conn, array $datos): void
    {
        $conn->send(json_encode($datos, JSON_UNESCAPED_UNICODE));
    }

    /** Manda un mensaje a todas las pestañas abiertas de un usuario (si está conectado). */
    private function aUsuario(int $usuarioId, array $datos): void
    {
        foreach ($this->porUsuario[$usuarioId] ?? [] as $conn) $this->enviar($conn, $datos);
    }

    /** Difusión (broadcast) a todos los conectados, salvo $excepto. */
    private function difundir(array $datos, ?int $excepto = null): void
    {
        foreach ($this->conexiones as $conn) {
            if ($this->conexiones[$conn] !== $excepto) $this->enviar($conn, $datos);
        }
    }
}

// ---------------------------------------------------------------------------
// Puesta en marcha
// ---------------------------------------------------------------------------
$puerto = puertoWs();
$direccion = env('WS_DIRECCION', '127.0.0.1');   // detrás de Apache (Render) queda en 127.0.0.1; solo Apache lo ve
// Sitios desde los que se acepta abrir un WebSocket: localhost y el dominio público de APP_URL
$origenes = array_filter(array_map('trim', explode(',', env('WS_ORIGENES', 'localhost,127.0.0.1'))));
foreach ([parse_url(env('APP_URL', ''), PHP_URL_HOST), env('RENDER_EXTERNAL_HOSTNAME')] as $host) {   // Render define RENDER_EXTERNAL_HOSTNAME solo
    if ($host && !in_array($host, $origenes, true)) $origenes[] = $host;
}

$loop = Loop::get();
$servidor = new ServidorNotificaciones();

// Pila: conexión TCP -> HTTP -> comprobación de Origin -> protocolo WebSocket -> nuestra clase
// OriginCheck rechaza páginas de otros sitios que quieran abrir un WebSocket usando la sesión del visitante
$ws = new WsServer($servidor);
$ws->enableKeepAlive($loop, 30);   // Ratchet manda "ping" cada 30 s y cierra las conexiones muertas
$pila = new HttpServer(in_array('*', $origenes, true) ? $ws : new OriginCheck($ws, $origenes));
$socket = new SocketServer("$direccion:$puerto", [], $loop);
$io = new IoServer($pila, $socket, $loop);

// Canal interno para PHP: solo escucha en 127.0.0.1, nunca hacia afuera
$canal = new SocketServer('127.0.0.1:' . puertoCanalInterno(), [], $loop);
$canal->on('connection', function ($conexion) use ($servidor) {
    $buffer = '';
    $conexion->on('data', function ($datos) use (&$buffer, $servidor) {
        $buffer .= $datos;
        if (strlen($buffer) > 65536) { $buffer = ''; return; }
        while (($pos = strpos($buffer, "\n")) !== false) {
            $linea = substr($buffer, 0, $pos);
            $buffer = substr($buffer, $pos + 1);
            if ($linea !== '') $servidor->desdePhp($linea);
        }
    });
});

registrar("Servidor WebSocket listo en ws://$direccion:$puerto/notificaciones");
registrar('Canal interno para PHP en 127.0.0.1:' . puertoCanalInterno() . '  ·  Ctrl+C para apagar');
$loop->run();
