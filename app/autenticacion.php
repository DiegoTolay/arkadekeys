<?php
/**
 * app/autenticacion.php · login con límite de intentos (TP12)
 *
 * - Las contraseñas se guardan con password_hash() (bcrypt) y se comprueban con password_verify().
 * - Después de 5 fallos en 10 minutos para un mismo usuario (o 20 desde la misma IP) se bloquea
 *   el ingreso hasta que pase la ventana. Los fallos se guardan en la tabla intentos_login.
 * - El mensaje de error es siempre el mismo, exista o no el usuario, para no revelar cuentas.
 */
const MAX_INTENTOS_USUARIO = 5;
const MAX_INTENTOS_IP = 20;
const VENTANA_MINUTOS = 10;

function ipCliente(): string
{
    // Detrás del proxy de Render, REMOTE_ADDR es el del proxy; con TRUST_PROXY=1 se usa la primera IP de X-Forwarded-For
    if (env('TRUST_PROXY') === '1' && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    }
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/** Minutos de espera restantes si el ingreso está bloqueado, o 0 si puede intentar. */
function minutosDeBloqueo(PDO $pdo, string $usuario): int
{
    $sql = $pdo->prepare(
        'SELECT COUNT(*) AS por_ip, MIN(fecha) AS primero
           FROM intentos_login
          WHERE ip = :ip AND fecha > NOW() - INTERVAL ' . VENTANA_MINUTOS . ' MINUTE'
    );
    $sql->execute([':ip' => ipCliente()]);
    $r = $sql->fetch();

    // El bloqueo por usuario cuenta los fallos de cualquier IP
    $sql = $pdo->prepare('SELECT COUNT(*), MIN(fecha) FROM intentos_login WHERE usuario = :u AND fecha > NOW() - INTERVAL ' . VENTANA_MINUTOS . ' MINUTE');
    $sql->execute([':u' => $usuario]);
    [$fallosUsuario, $primeroUsuario] = $sql->fetch(PDO::FETCH_NUM);

    $bloqueado = (int) $fallosUsuario >= MAX_INTENTOS_USUARIO || (int) $r['por_ip'] >= MAX_INTENTOS_IP;
    if (!$bloqueado) return 0;

    $primero = strtotime((int) $fallosUsuario >= MAX_INTENTOS_USUARIO ? $primeroUsuario : $r['primero']);
    return max(1, (int) ceil(($primero + VENTANA_MINUTOS * 60 - time()) / 60));
}

function registrarFallo(PDO $pdo, string $usuario): void
{
    $pdo->prepare('INSERT INTO intentos_login (usuario, ip, fecha) VALUES (:u, :ip, NOW())')
        ->execute([':u' => mb_substr($usuario, 0, 30), ':ip' => ipCliente()]);
}

function limpiarFallos(PDO $pdo, string $usuario): void
{
    $pdo->prepare('DELETE FROM intentos_login WHERE usuario = :u')->execute([':u' => mb_substr($usuario, 0, 30)]);
    $pdo->exec('DELETE FROM intentos_login WHERE fecha < NOW() - INTERVAL 1 DAY');   // mantenimiento
}

/**
 * Intenta iniciar sesión. Devuelve null si salió bien o el texto del error.
 * $identificador puede ser el nombre de usuario o el correo.
 */
function iniciarSesion(PDO $pdo, string $identificador, string $clave): ?string
{
    $identificador = trim($identificador);
    if ($identificador === '' || $clave === '') return 'Completá usuario y contraseña.';

    $espera = minutosDeBloqueo($pdo, $identificador);
    if ($espera > 0) return "Demasiados intentos fallidos. Probá de nuevo en $espera min.";

    $sql = $pdo->prepare('SELECT id, usuario, email, password, rol, nombre FROM usuarios WHERE usuario = :a OR email = :b LIMIT 1');
    $sql->execute([':a' => $identificador, ':b' => mb_strtolower($identificador)]);
    $fila = $sql->fetch();

    // Con usuario inexistente se verifica igual contra un hash falso: tarda lo mismo y no delata si la cuenta existe
    $hash = $fila['password'] ?? '$2y$10$mK6YugNXevbK1fmWQjejeesp9zCKwDOjx0Mvi4kAtXt6MBvbQWxnK';
    $ok = password_verify($clave, $hash) && $fila;

    if (!$ok || !in_array($fila['rol'], ROLES, true)) {
        registrarFallo($pdo, $identificador);
        return 'Usuario o contraseña incorrectos.';
    }

    limpiarFallos($pdo, $identificador);
    if (password_needs_rehash($fila['password'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE usuarios SET password = :p WHERE id = :id')
            ->execute([':p' => password_hash($clave, PASSWORD_DEFAULT), ':id' => $fila['id']]);
    }

    session_regenerate_id(true);   // identificador nuevo al ingresar: evita la fijación de sesión
    $_SESSION['usuario'] = ['id' => (int) $fila['id'], 'usuario' => $fila['usuario'], 'rol' => $fila['rol'], 'nombre' => $fila['nombre']];
    $_SESSION['actividad'] = time();
    return null;
}
