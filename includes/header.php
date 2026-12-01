<?php
/**
 * includes/header.php · abre la página: <head> y, según el caso, el menú lateral o la barra pública.
 *
 * Variables que espera la página antes de incluirlo:
 *   $titulo      título de la pestaña y del encabezado
 *   $seccion     clave del menú activo (resumen, productos, pedidos, ...)
 *   $raiz        ruta hasta public/ ('' en public/, '../' en public/panel/ y public/mensajes/)
 *   $subtitulo   (opcional) texto chico sobre el título
 *   $publica     true en páginas sin sesión (inicio, login, registro)
 */
$titulo = $titulo ?? 'ArkadeKeys';
$seccion = $seccion ?? '';
$raiz = $raiz ?? ($ruta ?? '');
$subtitulo = $subtitulo ?? '';
$publica = $publica ?? false;
$yo = usuarioActual();
$pendientes = $yo ? contarNoLeidas(conectar(), $yo['id']) : 0;
$conWs = (bool) $yo;
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($titulo) ?> · ArkadeKeys</title>
  <link rel="icon" href="<?= h($raiz) ?>assets/img/logo.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= h($raiz) ?>assets/vendor/bootstrap.min.css">
  <link rel="stylesheet" href="<?= h($raiz) ?>assets/css/base.css">
  <link rel="stylesheet" href="<?= h($raiz) ?>assets/css/estilos.css">
</head>
<body data-csrf="<?= h(tokenCsrf()) ?>"<?php if ($conWs): ?> data-ruta="<?= h($raiz) ?>" data-yo="<?= (int) $yo['id'] ?>" data-ws="<?= h(urlWebSocket()) ?>" data-pendientes="<?= $pendientes ?>"<?php endif; ?>>
  <a class="visually-hidden-focusable ak-btn ak-btn--rojo" href="#contenido">Saltar al contenido</a>
<?php if ($publica || !$yo): ?>
  <div class="contenedor-publico">
    <header class="cab-publica">
      <a class="ak-marca" href="<?= h($raiz) ?>index.php"><img src="<?= h($raiz) ?>assets/img/logo.svg" alt="" width="30" height="30"><span>Arkade<b>Keys</b></span></a>
      <nav aria-label="Acceso">
        <a href="<?= h($raiz) ?>login.php" class="ak-btn ak-btn--chico <?= $seccion === 'login' ? '' : 'ak-btn--linea' ?>">Ingresar</a>
        <a href="<?= h($raiz) ?>registro.php" class="ak-btn ak-btn--chico <?= $seccion === 'registro' ? '' : 'ak-btn--linea' ?>">Crear cuenta</a>
      </nav>
    </header>
    <main id="contenido" tabindex="-1">
<?php else: ?>
  <div class="app">
    <?php include INCLUDES . '/sidebar.php'; ?>

    <div class="principal">
      <header class="barra">
        <button type="button" class="ak-btn ak-btn--linea ak-btn--chico d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#lateral" aria-controls="lateral">Menú</button>
        <div class="barra__titulo">
          <p class="ak-etiqueta mb-1"><?= h($subtitulo ?: date('d/m/Y')) ?></p>
          <h1 class="ak-titulo"><?= h($titulo) ?></h1>
        </div>
        <div class="barra__herramientas">
          <span class="estado-ws estado-ws--conectando" id="estadoWs" role="status" aria-live="polite"><i></i><span>Conectando…</span></span>
          <a href="<?= h($raiz) ?>notificaciones.php" class="campana" aria-label="Notificaciones sin leer: <?= $pendientes ?>">
            <span>Avisos</span><span class="campana__n" id="contadorCampana" <?= $pendientes ? '' : 'hidden' ?>><?= $pendientes > 99 ? '99+' : $pendientes ?></span>
          </a>
        </div>
      </header>
      <hr class="ak-regla ak-regla--doble">

      <main id="contenido" tabindex="-1">
<?php endif; ?>
<?php foreach (tomarAvisos() as $aviso): ?>
        <div class="ak-aviso ak-aviso--<?= $aviso['tipo'] === 'ok' ? 'ok' : 'error' ?> mb-3" role="<?= $aviso['tipo'] === 'ok' ? 'status' : 'alert' ?>">
          <span><?= h($aviso['mensaje']) ?></span>
          <button type="button" class="cerrar" aria-label="Cerrar aviso" data-cerrar-aviso>×</button>
        </div>
<?php endforeach; ?>
