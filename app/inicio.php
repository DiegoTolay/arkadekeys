<?php
/**
 * app/inicio.php · punto de arranque común (TP12)
 *
 * Cada página pública empieza con:
 *     require_once __DIR__ . '/../app/inicio.php';      (o '/../../app/...' si está dentro de una subcarpeta)
 * y con eso ya tiene entorno (.env), base de datos, sesión segura, permisos y notificaciones.
 * Los módulos más específicos (consultas del panel, pedidos) se piden aparte donde hacen falta.
 *
 * El servidor WebSocket (ratchet-server.php) NO usa este archivo: no tiene sesión ni HTML.
 */
define('RAIZ_PROYECTO', dirname(__DIR__));
define('APP', __DIR__);
define('INCLUDES', RAIZ_PROYECTO . '/includes');

require_once RAIZ_PROYECTO . '/config/conexion.php';   // incluye config/entorno.php
require_once APP . '/funciones.php';
require_once APP . '/seguridad.php';
require_once APP . '/notificaciones.php';
