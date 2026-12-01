<?php
/** login.php · inicio de sesión (usuario o correo + contraseña). */
require_once __DIR__ . '/../app/inicio.php';
require_once APP . '/autenticacion.php';

if (usuarioActual()) redirigir(paginaInicial(usuarioActual()['rol']));

$error = '';
$identificador = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido()) {
        http_response_code(403);
        $error = 'El formulario venció. Recargá la página e intentá de nuevo.';
    } else {
        $identificador = trim((string) ($_POST['usuario'] ?? ''));
        $error = iniciarSesion(conectar(), $identificador, (string) ($_POST['password'] ?? ''));
        if ($error === null) {
            avisar('ok', 'Hola, ' . ($_SESSION['usuario']['nombre'] ?: $_SESSION['usuario']['usuario']) . '. Ingresaste como ' . $_SESSION['usuario']['rol'] . '.');
            redirigir(paginaInicial($_SESSION['usuario']['rol']));
        }
        http_response_code(401);
    }
}

$scripts = ['assets/js/validaciones.js'];
$titulo = 'Ingresar';
$seccion = 'login';
$publica = true;
$raiz = '';
include INCLUDES . '/header.php';
?>
<div class="acceso">
  <div>
    <p class="ak-etiqueta">Acceso</p>
    <h1 class="ak-titulo titulo-pagina">Ingresar<br>a tu cuenta</h1>
    <p class="bajada">Entrá para comprar, ver tus códigos de activación y recibir los avisos de la tienda al instante.</p>
  </div>

  <div class="ak-ficha">
    <div class="ak-ficha__cab"><h2>Datos de acceso</h2></div>
    <form method="post" action="login.php" id="formLogin" novalidate class="ak-ficha__cuerpo">
      <input type="hidden" name="csrf" value="<?= h(tokenCsrf()) ?>">
      <?php if ($error): ?>
        <div class="ak-aviso ak-aviso--error mb-3" role="alert"><span><?= h($error) ?></span></div>
      <?php endif; ?>
      <div class="mb-3">
        <label for="usuario" class="form-label">Usuario o correo</label>
        <input type="text" class="form-control<?= $error ? ' is-invalid' : '' ?>" id="usuario" name="usuario" maxlength="120" value="<?= h($identificador) ?>" autocomplete="username" aria-describedby="error-usuario" required autofocus>
        <div class="invalid-feedback" id="error-usuario"></div>
      </div>
      <div class="mb-3">
        <label for="password" class="form-label">Contraseña</label>
        <div class="campo-clave">
          <input type="password" class="form-control" id="password" name="password" maxlength="72" autocomplete="current-password" aria-describedby="error-password" required>
          <button type="button" class="ak-btn ak-btn--linea ak-btn--chico" data-mostrar-clave="password" aria-pressed="false">Ver</button>
        </div>
        <div class="invalid-feedback" id="error-password"></div>
      </div>
      <button type="submit" class="ak-btn ak-btn--rojo w-100">Ingresar</button>
    </form>
    <div class="ak-ficha__cuerpo borde-sup">
      <p class="mb-0 texto-chico">¿Todavía no tenés cuenta? <a href="registro.php">Crear cuenta</a></p>
    </div>
  </div>
</div>

<aside class="cuentas-demo" aria-label="Cuentas de prueba">
  <p class="ak-etiqueta">Cuentas de prueba (datos inventados)</p>
  <table class="ak-tabla">
    <thead><tr><th>Rol</th><th>Usuario</th><th>Contraseña</th></tr></thead>
    <tbody>
      <tr><td>Administrador</td><td class="ak-mono">admin</td><td class="ak-mono">Admin#2026</td></tr>
      <tr><td>Vendedor</td><td class="ak-mono">vendedor</td><td class="ak-mono">Vende#2026</td></tr>
      <tr><td>Cliente</td><td class="ak-mono">cliente</td><td class="ak-mono">Cliente#2026</td></tr>
      <tr><td colspan="3"><small>Abrí dos ventanas con cuentas distintas para ver los avisos en vivo.</small></td></tr>
    </tbody>
  </table>
</aside>
<?php include INCLUDES . '/footer.php'; ?>
