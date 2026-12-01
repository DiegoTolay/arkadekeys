<?php
/**
 * app/funciones.php · utilidades comunes (TP12)
 * Sesión segura, avisos, token CSRF y formatos de dinero y fecha.
 */

// ---------------------------------------------------------------------------
// Sesión segura
//  - httponly: JavaScript no puede leer la cookie de sesión
//  - samesite: el navegador no la manda en pedidos que vienen de otros sitios
//  - secure: solo por HTTPS (se activa sola cuando el sitio se publica con https)
// ---------------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('ARKADESESION');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    session_start();
}

const ROLES = ['Administrador', 'Vendedor', 'Cliente'];

/**
 * Dirección a la que se conecta el navegador para el tiempo real.
 *   - En producción (detrás de HTTPS): wss://tu-sitio/ws  (Apache la reenvía al servidor Ratchet)
 *   - En tu computadora: ws://localhost:9880/notificaciones
 * WS_PUBLICO permite fijarla a mano.
 */
function urlWebSocket(): string
{
    if ($publica = env('WS_PUBLICO')) return $publica;
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if ($https) return 'wss://' . $host . '/ws';
    return 'ws://' . preg_replace('/:\d+$/', '', $host) . ':' . env('WS_PORT', '9880') . '/notificaciones';
}
const TIEMPO_INACTIVIDAD = 1800;   // 30 minutos sin actividad cierran la sesión

/** Escapa texto antes de imprimirlo en HTML (evita XSS). */
function h(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirigir(string $destino): void
{
    header('Location: ' . $destino);
    exit;
}

function avisar(string $tipo, string $mensaje): void
{
    $_SESSION['avisos'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function tomarAvisos(): array
{
    $avisos = $_SESSION['avisos'] ?? [];
    unset($_SESSION['avisos']);
    return $avisos;
}

function tokenCsrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfValido(): bool
{
    $recibido = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) $recibido);
}

function dinero(float|string $monto): string
{
    $monto = (float) $monto;
    return '$ ' . number_format($monto, floor($monto) == $monto ? 0 : 2, ',', '.');
}

/** Fecha y hora de MySQL -> "03/11/2026 21:45" */
function fechaCorta(?string $fecha): string
{
    return $fecha ? date('d/m/Y H:i', strtotime($fecha)) : '—';
}

/** Sello de color para el estado de un pedido (HTML ya escapado). */
function selloEstado(string $estado): string
{
    $clase = [
        'pendiente' => 'ak-sello--pend', 'pagado' => 'ak-sello--fisico', 'enviado' => 'ak-sello--fisico',
        'entregado' => 'ak-sello--ok', 'cancelado' => 'ak-sello--no',
    ][$estado] ?? '';
    return '<span class="ak-sello ' . $clase . '">' . h($estado) . '</span>';
}

function selloFormato(string $formato): string
{
    return '<span class="ak-sello ' . ($formato === 'Digital' ? 'ak-sello--digital' : 'ak-sello--fisico') . '">' . h($formato) . '</span>';
}

/** Lee un entero de la URL dentro de un rango (para páginas y límites). */
function entero(string $clave, int $defecto, int $min, int $max): int
{
    return max($min, min($max, (int) ($_GET[$clave] ?? $defecto)));
}

/** Lee un texto de la URL solo si está en la lista de valores permitidos. */
function opcion(string $clave, array $permitidos, string $defecto = ''): string
{
    $v = (string) ($_GET[$clave] ?? $defecto);
    return in_array($v, $permitidos, true) ? $v : $defecto;
}

/** Lee una fecha AAAA-MM-DD de la URL (o '' si no es válida). */
function fechaGet(string $clave): string
{
    $v = (string) ($_GET[$clave] ?? '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : '';
}

/** URL de la página actual con parámetros cambiados (para ordenar y paginar sin perder los filtros). */
function urlCon(array $cambios): string
{
    $params = array_filter(array_merge($_GET, $cambios), fn($v) => $v !== '' && $v !== null);
    return '?' . http_build_query($params);
}

/** Dibuja la botonera de páginas. */
function paginador(int $pagina, int $paginas): void
{
    if ($paginas <= 1) return;
    echo '<nav class="paginado" aria-label="Páginas">';
    for ($i = 1; $i <= $paginas; $i++) {
        $actual = $i === $pagina;
        echo '<a href="' . h(urlCon(['pagina' => $i])) . '" class="' . ($actual ? 'activo' : '') . '"' . ($actual ? ' aria-current="page"' : '') . '>' . $i . '</a>';
    }
    echo '</nav>';
}

/** Encabezado de columna que se puede ordenar. */
function columnaOrden(string $clave, string $texto, string $ordenActual, string $claseExtra = ''): string
{
    $activa = $ordenActual === $clave;
    return '<th class="' . h($claseExtra) . '" aria-sort="' . ($activa ? 'ascending' : 'none') . '"><a class="orden' . ($activa ? ' activo' : '') . '" href="' . h(urlCon(['orden' => $clave, 'pagina' => ''])) . '">' . h($texto) . '</a></th>';
}

/** Cantidad de requisitos de contraseña que faltan (devuelve la lista de lo que falta). */
function requisitosFaltantes(string $clave): array
{
    $falta = [];
    if (mb_strlen($clave) < 8) $falta[] = '8 caracteres o más';
    if (!preg_match('/[A-ZÁÉÍÓÚÑ]/u', $clave)) $falta[] = 'una mayúscula';
    if (!preg_match('/[a-záéíóúñ]/u', $clave)) $falta[] = 'una minúscula';
    if (!preg_match('/\d/', $clave)) $falta[] = 'un número';
    return $falta;
}

/**
 * Valida el formulario de registro. Devuelve [datos_limpios, errores].
 * El rol NO se lee del formulario: todo registro nuevo es "Cliente"
 * (si no, cualquiera podría registrarse como administrador).
 */
function validarRegistro(PDO $pdo, array $entrada): array
{
    $datos = [
        'usuario' => trim((string) ($entrada['usuario'] ?? '')),
        'email' => mb_strtolower(trim((string) ($entrada['email'] ?? ''))),
        'password' => (string) ($entrada['password'] ?? ''),
        'confirmar' => (string) ($entrada['confirmar'] ?? ''),
    ];
    $errores = [];

    if ($datos['usuario'] === '') {
        $errores['usuario'] = 'Elegí un nombre de usuario.';
    } elseif (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $datos['usuario'])) {
        $errores['usuario'] = 'Entre 3 y 30 caracteres: letras, números o guion bajo.';
    } else {
        $sql = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE usuario = :u');
        $sql->execute([':u' => $datos['usuario']]);
        if ((int) $sql->fetchColumn() > 0) $errores['usuario'] = 'Ese nombre de usuario ya está en uso.';
    }

    if ($datos['email'] === '') {
        $errores['email'] = 'Escribí tu correo electrónico.';
    } elseif (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($datos['email']) > 120) {
        $errores['email'] = 'El correo no parece válido. Ejemplo: nombre@correo.com';
    } else {
        $sql = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE email = :e');
        $sql->execute([':e' => $datos['email']]);
        if ((int) $sql->fetchColumn() > 0) $errores['email'] = 'Ya hay una cuenta con ese correo.';
    }

    if ($datos['password'] === '') {
        $errores['password'] = 'Elegí una contraseña.';
    } elseif ($falta = requisitosFaltantes($datos['password'])) {
        $errores['password'] = 'A la contraseña le falta: ' . implode(', ', $falta) . '.';
    } elseif (strlen($datos['password']) > 72) {
        $errores['password'] = 'La contraseña no puede pasar de 72 caracteres.';   // límite de bcrypt
    }

    if ($datos['confirmar'] !== $datos['password']) {
        $errores['confirmar'] = 'Las contraseñas no coinciden.';
    }

    return [$datos, $errores];
}
