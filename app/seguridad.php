<?php
/**
 * app/seguridad.php · protección de páginas por sesión y por rol (TP12)
 *
 * Uso al principio de cada página privada:
 *     $usuario = exigirSesion();                       // cualquier usuario con sesión
 *     $usuario = exigirRol(['Administrador']);         // solo esos roles
 *
 * El control se hace SIEMPRE en el servidor: ocultar un botón en el menú no protege nada.
 */

function usuarioActual(): ?array
{
    static $verificado = null;       // id del usuario ya contrastado con la base en esta petición
    $u = $_SESSION['usuario'] ?? null;
    if ($u && $verificado !== $u['id']) {
        // El rol se relee de la base en cada petición: si un administrador cambia o da de baja a alguien,
        // el cambio vale al instante y no recién cuando esa persona vuelva a ingresar.
        $q = conectar()->prepare('SELECT rol, nombre FROM usuarios WHERE id = :id');
        $q->execute([':id' => $u['id']]);
        $fila = $q->fetch();
        if (!$fila) {
            $_SESSION = [];
            return null;
        }
        $_SESSION['usuario']['rol'] = $fila['rol'];
        $_SESSION['usuario']['nombre'] = $fila['nombre'];
        $u = $_SESSION['usuario'];
        $verificado = $u['id'];
    }
    return $u;
}

/** Cierra la sesión por completo (datos, cookie y archivo de sesión en el servidor). */
function cerrarSesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $c = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
    }
    session_destroy();
}

/**
 * Exige una sesión iniciada y vigente. $raiz es la ruta hasta la carpeta principal ('' o '../').
 */
function exigirSesion(string $raiz = ''): array
{
    $usuario = usuarioActual();
    if (!$usuario) {
        avisar('error', 'Iniciá sesión para entrar a esa página.');
        redirigir($raiz . 'login.php');
    }

    // Inactividad: pasado el límite, la sesión se cierra sola
    if (time() - ($_SESSION['actividad'] ?? 0) > TIEMPO_INACTIVIDAD) {
        cerrarSesion();
        session_start();
        avisar('error', 'Tu sesión se cerró por inactividad. Volvé a ingresar.');
        redirigir($raiz . 'login.php');
    }
    $_SESSION['actividad'] = time();
    return $usuario;
}

/** Exige sesión y que el rol del usuario esté en la lista; si no, muestra el error 403. */
function exigirRol(array $permitidos, string $raiz = ''): array
{
    $usuario = exigirSesion($raiz);
    if (!in_array($usuario['rol'], $permitidos, true)) {
        http_response_code(403);
        $titulo = 'Acceso restringido';
            include INCLUDES . '/header.php';
        ?>
        <div class="restringido">
          <p class="ak-etiqueta">Error 403</p>
          <h1 class="ak-titulo titulo-pagina">Acceso<br>restringido</h1>
          <p class="bajada">Tu rol (<strong><?= h($usuario['rol']) ?></strong>) no tiene permiso para ver esta página.
             Esta sección es solo para: <?= h(implode(', ', $permitidos)) ?>.</p>
          <a href="<?= h($raiz . paginaInicial($usuario['rol'] ?? 'Cliente')) ?>" class="ak-btn mt-3">Volver a mi página</a>
        </div>
        <?php
        include INCLUDES . '/footer.php';
        exit;
    }
    return $usuario;
}

/**
 * Corta la petición con un 403 cuando el token CSRF falta o no coincide
 * (formulario vencido o pedido armado desde otro sitio). No hace redirección: el 403 tiene que verse.
 */
function exigirCsrf(string $raiz = ''): void
{
    if (csrfValido()) return;
    http_response_code(403);
    $titulo = 'Formulario vencido';
    include INCLUDES . '/header.php';
    ?>
    <div class="restringido">
      <p class="ak-etiqueta">Error 403</p>
      <h1 class="ak-titulo titulo-pagina">Formulario<br>vencido</h1>
      <p class="bajada">No se pudo verificar que el pedido salió de esta página. Volvé atrás, recargá y probá de nuevo.</p>
      <a href="<?= h($raiz . (usuarioActual() ? paginaInicial(usuarioActual()['rol']) : 'login.php')) ?>" class="ak-btn mt-3">Volver</a>
    </div>
    <?php
    include INCLUDES . '/footer.php';
    exit;
}

/** Página principal de cada rol: el personal entra al panel; el cliente, a su biblioteca. */
function paginaInicial(string $rol): string
{
    return in_array($rol, ['Administrador', 'Vendedor'], true) ? 'panel/index.php' : 'biblioteca.php';
}
