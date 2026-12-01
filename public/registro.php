<?php
/** registro.php · alta de cuenta nueva. Todo registro nuevo queda con rol Cliente. */
require_once __DIR__ . '/../app/inicio.php';

if (usuarioActual()) redirigir(paginaInicial(usuarioActual()['rol']));

$errores = [];
$datos = ['usuario' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = conectar();
    if (!csrfValido()) {
        http_response_code(403);
        $errores['general'] = 'El formulario venció. Recargá la página e intentá de nuevo.';
    } else {
        [$datos, $errores] = validarRegistro($pdo, $_POST);
        if (!$errores) {
            try {
                $pdo->prepare("INSERT INTO usuarios (usuario, email, password, rol) VALUES (:u, :e, :p, 'Cliente')")
                    ->execute([
                        ':u' => $datos['usuario'],
                        ':e' => $datos['email'],
                        ':p' => password_hash($datos['password'], PASSWORD_DEFAULT),   // nunca se guarda la contraseña en claro
                    ]);
                avisar('ok', 'Cuenta creada. Ya podés ingresar con tu usuario.');
                redirigir('login.php');
            } catch (PDOException $e) {
                // Dos registros simultáneos pueden pasar la validación: lo frena el índice UNIQUE
                $errores['general'] = 'Ese usuario o correo ya existe.';
            }
        }
        http_response_code(422);
    }
}

$campo = fn(string $n) => h($datos[$n] ?? '');
$clase = fn(string $n) => isset($errores[$n]) ? ' is-invalid' : '';
$scripts = ['assets/js/validaciones.js'];
$titulo = 'Crear cuenta';
$seccion = 'registro';
$publica = true;
$raiz = '';
include INCLUDES . '/header.php';
?>
<div class="acceso">
  <div>
    <p class="ak-etiqueta">Registro</p>
    <h1 class="ak-titulo titulo-pagina">Crear<br>cuenta</h1>
    <p class="bajada">Las cuentas nuevas son de cliente. Los permisos de vendedor o administrador los asigna un administrador.</p>
  </div>

  <div class="ak-ficha">
    <div class="ak-ficha__cab"><h2>Tus datos</h2><span class="ak-etiqueta">todo obligatorio</span></div>
    <form method="post" action="registro.php" id="formRegistro" novalidate class="ak-ficha__cuerpo">
      <input type="hidden" name="csrf" value="<?= h(tokenCsrf()) ?>">
      <?php if (isset($errores['general'])): ?>
        <div class="ak-aviso ak-aviso--error mb-3" role="alert"><span><?= h($errores['general']) ?></span></div>
      <?php endif; ?>
      <div class="mb-3">
        <label for="usuario" class="form-label">Nombre de usuario</label>
        <input type="text" class="form-control<?= $clase('usuario') ?>" id="usuario" name="usuario" maxlength="30" value="<?= $campo('usuario') ?>" autocomplete="username" aria-describedby="error-usuario" required>
        <div class="invalid-feedback" id="error-usuario"><?= h($errores['usuario'] ?? '') ?></div>
      </div>
      <div class="mb-3">
        <label for="email" class="form-label">Correo electrónico</label>
        <input type="email" class="form-control<?= $clase('email') ?>" id="email" name="email" maxlength="120" value="<?= $campo('email') ?>" autocomplete="email" aria-describedby="error-email" required>
        <div class="invalid-feedback" id="error-email"><?= h($errores['email'] ?? '') ?></div>
      </div>
      <div class="mb-3">
        <label for="password" class="form-label">Contraseña</label>
        <div class="campo-clave">
          <input type="password" class="form-control<?= $clase('password') ?>" id="password" name="password" maxlength="72" autocomplete="new-password" aria-describedby="requisitos error-password" required>
          <button type="button" class="ak-btn ak-btn--linea ak-btn--chico" data-mostrar-clave="password" aria-pressed="false">Ver</button>
        </div>
        <ul class="requisitos" id="requisitos" aria-live="polite">
          <li data-req="largo">8 caracteres o más</li>
          <li data-req="mayus">una mayúscula</li>
          <li data-req="minus">una minúscula</li>
          <li data-req="numero">un número</li>
        </ul>
        <div class="invalid-feedback" id="error-password"><?= h($errores['password'] ?? '') ?></div>
      </div>
      <div class="mb-3">
        <label for="confirmar" class="form-label">Repetir contraseña</label>
        <input type="password" class="form-control<?= $clase('confirmar') ?>" id="confirmar" name="confirmar" maxlength="72" autocomplete="new-password" aria-describedby="error-confirmar" required>
        <div class="invalid-feedback" id="error-confirmar"><?= h($errores['confirmar'] ?? '') ?></div>
      </div>
      <button type="submit" class="ak-btn ak-btn--rojo w-100">Crear cuenta</button>
      <p class="mt-3 mb-0 texto-chico">¿Ya tenés cuenta? <a href="login.php">Ingresar</a></p>
    </form>
  </div>
</div>
<?php include INCLUDES . '/footer.php'; ?>
