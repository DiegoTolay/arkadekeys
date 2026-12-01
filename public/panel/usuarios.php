<?php
/** panel/usuarios.php · usuarios, su actividad y el cambio de rol. Solo Administrador (el vendedor recibe 403). */
require_once __DIR__ . '/../../app/inicio.php';

$yo = exigirRol(['Administrador'], '../');
$pdo = conectar();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirCsrf('../');
    $id = (int) ($_POST['usuario'] ?? 0);
    $nuevo = (string) ($_POST['rol'] ?? '');
    if (!in_array($nuevo, ROLES, true)) {
        avisar('error', 'Ese rol no existe.');
    } elseif ($id === $yo['id']) {
        avisar('error', 'No podés cambiar tu propio rol: te quedarías sin acceso al panel.');   // el sistema nunca queda sin administrador
    } else {
        $q = $pdo->prepare('SELECT usuario, rol FROM usuarios WHERE id = :id');
        $q->execute([':id' => $id]);
        $u = $q->fetch();
        if (!$u) {
            avisar('error', 'Ese usuario no existe.');
        } elseif ($u['rol'] === $nuevo) {
            avisar('ok', "{$u['usuario']} ya tiene el rol $nuevo.");
        } else {
            $pdo->prepare('UPDATE usuarios SET rol = :r WHERE id = :id')->execute([':r' => $nuevo, ':id' => $id]);
            notificar($pdo, $id, $yo['id'], 'sistema', 'Cambió tu rol', "Un administrador cambió tu rol de {$u['rol']} a $nuevo.");
            avisar('ok', "{$u['usuario']} ahora es $nuevo.");
        }
    }
    redirigir('usuarios.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . ($_SERVER['QUERY_STRING'] ?? '') : ''));
}

$q = trim((string) ($_GET['q'] ?? ''));
$rol = opcion('rol', ['Administrador', 'Vendedor', 'Cliente']);
$ordenes = ['usuario' => 'u.usuario', 'pedidos' => 'pedidos DESC, u.usuario', 'gastado' => 'gastado DESC, u.usuario', 'registro' => 'u.fecha_registro DESC'];
$orden = opcion('orden', array_keys($ordenes), 'usuario');
$pagina = entero('pagina', 1, 1, 9999);
$porPagina = 15;

$donde = 'WHERE (:q1 = "" OR u.usuario LIKE :q2 OR u.email LIKE :q3) AND (:r1 = "" OR u.rol = :r2)';
$params = [':q1' => $q, ':q2' => "%$q%", ':q3' => "%$q%", ':r1' => $rol, ':r2' => $rol];

$sql = $pdo->prepare("SELECT COUNT(*) FROM usuarios u $donde");
$sql->execute($params);
$total = (int) $sql->fetchColumn();
$paginas = max(1, (int) ceil($total / $porPagina));
$pagina = min($pagina, $paginas);

$sql = $pdo->prepare(
    "SELECT u.id, u.usuario, u.email, u.rol, u.pais, u.fecha_registro,
            COUNT(p.id) AS pedidos, COALESCE(SUM(CASE WHEN p.estado <> 'cancelado' THEN p.total END), 0) AS gastado
       FROM usuarios u LEFT JOIN pedidos p ON p.usuario_id = u.id $donde
      GROUP BY u.id ORDER BY {$ordenes[$orden]} LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina)
);
$sql->execute($params);
$usuarios = $sql->fetchAll();

$titulo = 'Usuarios';
$seccion = 'usuarios';
$subtitulo = "$total usuarios";
$raiz = '../';
include INCLUDES . '/header.php';
?>
<form class="filtros" method="get" action="usuarios.php">
  <div class="filtros__campo filtros__campo--ancho">
    <label for="q" class="form-label">Buscar</label>
    <input type="search" class="form-control" id="q" name="q" value="<?= h($q) ?>" placeholder="Usuario o correo">
  </div>
  <div class="filtros__campo">
    <label for="rol" class="form-label">Rol</label>
    <select class="form-select" id="rol" name="rol"><option value="">Todos</option><?php foreach (['Administrador', 'Vendedor', 'Cliente'] as $o): ?><option <?= $rol === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select>
  </div>
  <input type="hidden" name="orden" value="<?= h($orden) ?>">
  <div class="filtros__botones"><button class="ak-btn" type="submit">Filtrar</button><a class="ak-btn ak-btn--linea" href="usuarios.php">Limpiar</a></div>
</form>

<div class="table-responsive">
  <table class="ak-tabla ak-tabla--apilada">
    <thead><tr>
      <?= columnaOrden('usuario', 'Usuario', $orden) ?><th>Correo</th><th>Rol</th><th>Cambiar rol</th><th>País</th>
      <?= columnaOrden('registro', 'Alta', $orden) ?>
      <?= columnaOrden('pedidos', 'Pedidos', $orden, 'ak-num') ?>
      <?= columnaOrden('gastado', 'Gastado', $orden, 'ak-num') ?>
    </tr></thead>
    <tbody>
    <?php foreach ($usuarios as $u): ?>
      <tr>
        <td data-label="Usuario" class="titulo-juego"><?= h($u['usuario']) ?></td>
        <td data-label="Correo" class="ak-mono"><?= h($u['email']) ?></td>
        <td data-label="Rol"><span class="ak-sello ak-sello--rol"><?= h($u['rol']) ?></span></td>
        <td data-label="Cambiar rol">
          <?php if ((int) $u['id'] === $yo['id']): ?><span class="texto-chico">es tu cuenta</span>
          <?php else: ?>
          <form method="post" action="usuarios.php<?= ($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . h(($_SERVER['QUERY_STRING'] ?? '')) : '' ?>" class="cambio-rol">
            <input type="hidden" name="csrf" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="usuario" value="<?= (int) $u['id'] ?>">
            <label class="visually-hidden" for="rol-<?= (int) $u['id'] ?>">Nuevo rol de <?= h($u['usuario']) ?></label>
            <select class="form-select form-select-sm" id="rol-<?= (int) $u['id'] ?>" name="rol"><?php foreach (ROLES as $o): ?><option <?= $u['rol'] === $o ? 'selected' : '' ?>><?= h($o) ?></option><?php endforeach; ?></select>
            <button type="submit" class="ak-btn ak-btn--linea ak-btn--chico">Guardar</button>
          </form>
          <?php endif; ?>
        </td>
        <td data-label="País"><?= h($u['pais'] ?: '—') ?></td>
        <td data-label="Alta" class="ak-mono"><?= h(date('d/m/Y', strtotime($u['fecha_registro']))) ?></td>
        <td data-label="Pedidos" class="ak-num ak-mono"><?= (int) $u['pedidos'] ?></td>
        <td data-label="Gastado" class="ak-num ak-mono"><?= dinero($u['gastado']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$usuarios): ?><tr><td colspan="8" class="text-center py-4">No hay usuarios con esos filtros.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php paginador($pagina, $paginas); ?>
<?php include INCLUDES . '/footer.php'; ?>
