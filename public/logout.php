<?php
/** logout.php · cierra la sesión. Solo por POST con token CSRF. */
require_once __DIR__ . '/../app/inicio.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrfValido()) {
    cerrarSesion();
    session_start();
    session_regenerate_id(true);
    avisar('ok', 'Cerraste sesión. ¡Hasta la próxima!');
}
redirigir('login.php');
