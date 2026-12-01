<?php
/**
 * public/notificaciones.php · historial de notificaciones y chat, para los tres roles.
 * La página llega con el esqueleto; ws.js llena las listas pidiendo datos a mensajes/listar.php
 * y las mantiene al día con lo que llega por el WebSocket.
 */
require_once __DIR__ . '/../app/inicio.php';

$yo = exigirSesion();
$titulo = 'Avisos y chat';
$seccion = 'notificaciones';
$subtitulo = 'en vivo por WebSocket';
$raiz = '';
include INCLUDES . '/header.php';
?>
<p class="ak-etiqueta mb-3" id="resumenPendientes"></p>

<div class="sala-tabs d-lg-none" role="tablist" aria-label="Secciones">
  <button type="button" class="ak-btn ak-btn--chico" role="tab" id="tabNotif" data-vista="notificaciones" aria-selected="true" aria-controls="notificaciones">Notificaciones <span class="chip-n" id="chipNotif" hidden>0</span></button>
  <button type="button" class="ak-btn ak-btn--chico ak-btn--linea" role="tab" id="tabMsj" data-vista="mensajes" aria-selected="false" aria-controls="mensajes">Mensajes <span class="chip-n" id="chipMsj" hidden>0</span></button>
</div>

<div class="sala" id="sala" data-vista="notificaciones">
  <!-- ============ Notificaciones ============ -->
  <section class="ak-ficha panel-notif" id="notificaciones" aria-labelledby="t-notif">
    <div class="ak-ficha__cab">
      <h2 id="t-notif">Notificaciones</h2>
      <button type="button" class="ak-btn ak-btn--linea ak-btn--chico" id="marcarTodas">Marcar todas como leídas</button>
    </div>
    <div class="notif-filtros">
      <div class="notif-filtros__estado" role="group" aria-label="Mostrar">
        <button type="button" class="ak-btn ak-btn--chico" data-filtro-estado="todas" aria-pressed="true">Todas</button>
        <button type="button" class="ak-btn ak-btn--chico ak-btn--linea" data-filtro-estado="no_leidas" aria-pressed="false">Sin leer</button>
      </div>
      <label class="visually-hidden" for="filtroTipo">Tipo de notificación</label>
      <select class="form-select form-select-sm" id="filtroTipo">
        <option value="">Todos los tipos</option>
        <option value="mensaje">Mensajes</option>
        <option value="pedido">Pedidos</option>
        <option value="clave">Códigos</option>
        <option value="stock">Stock</option>
        <option value="sistema">Sistema</option>
      </select>
    </div>
    <ul class="notif-lista" id="listaNotif" aria-live="polite" aria-relevant="additions"></ul>
    <p class="notif-vacio" id="vacioNotif" hidden>No hay notificaciones para mostrar.</p>
    <div class="ak-ficha__cuerpo borde-sup text-center" id="masNotif" hidden>
      <button type="button" class="ak-btn ak-btn--linea ak-btn--chico" id="botonMas">Ver más</button>
    </div>
  </section>

  <!-- ============ Mensajes ============ -->
  <section class="ak-ficha panel-chat" id="mensajes" aria-labelledby="t-msj">
    <div class="ak-ficha__cab"><h2 id="t-msj">Mensajes</h2><span class="ak-etiqueta" id="chatSub">elegí un contacto</span></div>
    <div class="chat">
      <div class="chat__contactos" id="panelContactos">
        <label class="visually-hidden" for="buscarContacto">Buscar contacto</label>
        <input type="search" class="form-control form-control-sm" id="buscarContacto" placeholder="Buscar persona…" autocomplete="off">
        <ul class="contactos" id="listaContactos"></ul>
      </div>
      <div class="chat__hilo" id="panelHilo" hidden>
        <div class="chat__cab">
          <button type="button" class="ak-btn ak-btn--linea ak-btn--chico chat__volver" id="volverContactos" aria-label="Volver a los contactos">←</button>
          <strong id="chatNombre"></strong>
          <span class="enlinea" id="chatEstado"></span>
        </div>
        <div class="hilo" id="hilo" role="log" aria-live="polite" aria-label="Conversación"></div>
        <p class="escribiendo" id="escribiendo" hidden></p>
        <form class="redactar" id="formMensaje" autocomplete="off">
          <label class="visually-hidden" for="textoMensaje">Mensaje</label>
          <input type="text" class="form-control" id="textoMensaje" maxlength="500" placeholder="Escribí un mensaje…" required>
          <button type="submit" class="ak-btn ak-btn--rojo">Enviar</button>
        </form>
        <p class="ak-ayuda redactar__error" id="errorMensaje" role="alert"></p>
      </div>
      <div class="chat__vacio" id="chatVacio">
        <p class="ak-etiqueta">Sin conversación abierta</p>
        <p>Elegí a alguien de la lista para escribirle. Los mensajes llegan al instante si está conectado.</p>
      </div>
    </div>
  </section>
</div>
<?php include INCLUDES . '/footer.php'; ?>
