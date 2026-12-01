<?php
/**
 * config/conexion.php · conexión a MySQL con PDO (TP12)
 *
 * Los datos salen del entorno (ver config/entorno.php):
 *   DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS
 *   DB_SSL=1  si el proveedor de MySQL exige conexión cifrada (la mayoría de los servicios gratuitos en la nube)
 * Sin .env se usan los valores de XAMPP/Laragon: servidor local, usuario root y sin contraseña.
 */
require_once __DIR__ . '/entorno.php';

function conectar(bool $nueva = false): PDO
{
    static $pdo = null;          // una sola conexión por petición (el servidor WebSocket pide una nueva con $nueva = true)
    if ($pdo !== null && !$nueva) {
        return $pdo;
    }

    $host = env('DB_HOST', '127.0.0.1');
    $puerto = env('DB_PORT', '3306');
    $base = env('DB_NAME', 'arkadekeys');
    $opciones = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,       // los errores de SQL lanzan excepciones
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,  // filas como arreglos asociativos
        PDO::ATTR_EMULATE_PREPARES => false,               // consultas preparadas reales
    ];
    if (env('DB_SSL') === '1') {
        // Conexión cifrada: se verifica el certificado del servidor con las autoridades del sistema
        $opciones[PDO::MYSQL_ATTR_SSL_CA] = env('DB_SSL_CA', '/etc/ssl/certs/ca-certificates.crt');
        $opciones[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = env('DB_SSL_VERIFICAR', '1') === '1';
    }

    try {
        $pdo = new PDO("mysql:host=$host;port=$puerto;dbname=$base;charset=utf8mb4", env('DB_USER', 'root'), env('DB_PASS', ''), $opciones);
    } catch (PDOException $e) {
        error_log('Conexión a MySQL fallida: ' . $e->getMessage());   // el detalle va al registro del servidor, nunca a la pantalla
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'No se pudo conectar a MySQL: revisá el archivo .env y que la base esté encendida.' . PHP_EOL);
            exit(1);
        }
        http_response_code(500);
        echo '<!doctype html><meta charset="utf-8"><title>Sin conexión</title>'
           . '<body style="font-family:sans-serif;max-width:36rem;margin:3rem auto;padding:0 1rem">'
           . '<h1>No se pudo conectar a la base de datos</h1>'
           . '<p>Revisá que MySQL esté encendido, que hayas importado <code>base_datos.sql</code> '
           . 'y que los datos del archivo <code>.env</code> sean correctos.</p></body>';
        exit;
    }
    return $pdo;
}
