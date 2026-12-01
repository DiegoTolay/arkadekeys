/* ==========================================================================
   ws.js · cliente WebSocket (TP12)

   Se carga en todas las páginas con sesión. Siempre hace tres cosas:
     1. Mantiene abierta la conexión con el servidor Ratchet (y la reabre sola si se corta)
     2. Muestra un aviso emergente cuando llega una notificación
     3. Actualiza el contador de la campana
   Y si la página es el panel (notificaciones.php), además dibuja el historial y el chat.

   Regla de seguridad del lado del navegador: todo texto que viene del servidor se escribe con
   textContent, nunca con innerHTML, así un mensaje con <script> se ve como texto y no se ejecuta.
   ========================================================================== */
(() => {
  "use strict";

  const cuerpo = document.body;
  if (!cuerpo.dataset.yo) return;                       // páginas públicas: no hay conexión
  const YO = Number(cuerpo.dataset.yo);
  const RUTA = cuerpo.dataset.ruta || "";
  const CSRF = cuerpo.dataset.csrf;
  const $ = (id) => document.getElementById(id);

  /* ------------------------------------------------------------------ utilidades */
  const ETIQUETAS = { mensaje: "Mensaje", pedido: "Pedido", clave: "Código", stock: "Stock", sistema: "Sistema" };

  /** Crea un elemento con clase y texto (el texto nunca se interpreta como HTML). */
  function el(etiqueta, clase, texto) {
    const e = document.createElement(etiqueta);
    if (clase) e.className = clase;
    if (texto !== undefined) e.textContent = texto;
    return e;
  }

  /** Momento (en milisegundos) en que ocurrió algo, a partir de "hace N segundos" que calcula el servidor. */
  const momento = (haceSeg) => Date.now() - Number(haceSeg) * 1000;

  function haceCuanto(ts) {
    const seg = Math.max(0, Math.round((Date.now() - ts) / 1000));
    if (seg < 45) return "ahora";
    if (seg < 3600) return `hace ${Math.max(1, Math.round(seg / 60))} min`;
    if (seg < 86400) return `hace ${Math.round(seg / 3600)} h`;
    return new Date(ts).toLocaleDateString("es-AR", { day: "2-digit", month: "2-digit" });
  }

  function horaCorta(ts) {
    const f = new Date(ts), hoy = new Date();
    const hora = f.toLocaleTimeString("es-AR", { hour: "2-digit", minute: "2-digit" });
    return f.toDateString() === hoy.toDateString() ? hora : `${f.toLocaleDateString("es-AR", { day: "2-digit", month: "2-digit" })} ${hora}`;
  }

  async function pedirJson(url, opciones = {}) {
    const r = await fetch(RUTA + url, { headers: { Accept: "application/json" }, ...opciones });
    if (r.status === 401) { location.href = RUTA + "login.php"; throw new Error("sesión vencida"); }
    return r.json();
  }

  function enviarFormulario(url, datos) {
    const f = new FormData();
    f.append("csrf", CSRF);
    Object.entries(datos).forEach(([k, v]) => (Array.isArray(v) ? v.forEach((x) => f.append(k + "[]", x)) : f.append(k, v)));
    return pedirJson(url, { method: "POST", body: f });
  }

  document.querySelectorAll("[data-cerrar-aviso]").forEach((b) => b.addEventListener("click", () => b.closest(".ak-aviso").remove()));

  /* ------------------------------------------------------------------ contador de pendientes */
  let pendientes = Number(cuerpo.dataset.pendientes || 0);
  const tituloOriginal = document.title;

  function fijarPendientes(n) {
    pendientes = Math.max(0, Number(n) || 0);
    const campana = $("contadorCampana");
    if (campana) { campana.textContent = pendientes > 99 ? "99+" : pendientes; campana.hidden = pendientes === 0; }
    const chip = $("chipNotif");
    if (chip) { chip.textContent = pendientes; chip.hidden = pendientes === 0; }
    const resumen = $("resumenPendientes");
    if (resumen) resumen.textContent = pendientes ? `${pendientes} sin leer` : "Todo al día";
    document.title = pendientes ? `(${pendientes}) ${tituloOriginal}` : tituloOriginal;
  }
  fijarPendientes(pendientes);

  /* ------------------------------------------------------------------ avisos emergentes */
  function mostrarToast(n) {
    const zona = $("zonaToasts");
    if (!zona || !window.bootstrap) return;
    const t = el("div", `toast toast-tipo toast-tipo--${n.tipo}`);
    t.setAttribute("role", "status");
    t.setAttribute("aria-atomic", "true");
    const cab = el("div", "toast-header");
    cab.append(el("strong", "me-auto", n.tipo === "mensaje" ? (n.remitente || ETIQUETAS.mensaje) : n.titulo), el("small", "", "ahora"));
    const cerrar = el("button", "btn-close");
    cerrar.type = "button"; cerrar.setAttribute("data-bs-dismiss", "toast"); cerrar.setAttribute("aria-label", "Cerrar");
    cab.append(cerrar);
    const cuerpoToast = el("div", "toast-body", n.mensaje.length > 120 ? n.mensaje.slice(0, 117) + "…" : n.mensaje);
    t.append(cab, cuerpoToast);
    zona.append(t);
    const toast = new bootstrap.Toast(t, { delay: 6000 });
    t.addEventListener("hidden.bs.toast", () => t.remove());
    toast.show();
    while (zona.children.length > 4) zona.firstElementChild.remove();   // nunca más de 4 a la vez
  }

  /* ------------------------------------------------------------------ conexión */
  const indicador = $("estadoWs");
  let socket = null, intentos = 0, temporizador = null, latido = null, cerradaAProposito = false;
  const enLinea = new Set();

  function fijarEstado(estado) {
    if (!indicador) return;
    const textos = { conectado: "En vivo", conectando: "Conectando…", desconectado: "Sin conexión" };
    indicador.className = `estado-ws estado-ws--${estado}`;
    indicador.lastElementChild.textContent = textos[estado];
    indicador.title = estado === "conectado" ? "Recibís avisos al instante" : "Reintentando conectar…";
  }

  const conectado = () => socket && socket.readyState === WebSocket.OPEN;

  async function conectar() {
    clearTimeout(temporizador);
    fijarEstado("conectando");
    try {
      // Pase firmado: se pide a PHP cada vez, así uno vencido nunca se reutiliza
      const datos = await pedirJson("mensajes/token.php");
      if (!datos.ok) throw new Error(datos.mensaje);
      socket = new WebSocket(datos.url + (datos.url.includes("?") ? "&" : "?") + "token=" + encodeURIComponent(datos.token));
    } catch (error) {
      return reintentar();
    }

    socket.addEventListener("open", () => {
      intentos = 0;
      fijarEstado("conectado");
      clearInterval(latido);
      latido = setInterval(() => conectado() && socket.send('{"tipo":"ping"}'), 25000);
      if (typeof alReconectar === "function") alReconectar();
    });
    socket.addEventListener("message", (e) => {
      let m;
      try { m = JSON.parse(e.data); } catch { return; }
      alRecibir(m);
    });
    socket.addEventListener("close", () => {
      clearInterval(latido);
      enLinea.clear();
      if (typeof pintarPresencia === "function") pintarPresencia();
      if (!cerradaAProposito) { fijarEstado("desconectado"); reintentar(); }
    });
  }

  /** Reintento con espera creciente (1 s, 2 s, 4 s… hasta 15 s) y un poco de azar para no saturar al servidor. */
  function reintentar() {
    fijarEstado("desconectado");
    const espera = Math.min(1000 * 2 ** intentos, 15000) + Math.random() * 500;
    intentos++;
    temporizador = setTimeout(conectar, espera);
  }

  window.addEventListener("beforeunload", () => { cerradaAProposito = true; socket && socket.close(); });
  // Si el celular o la notebook volvieron de suspensión, se intenta reconectar enseguida
  window.addEventListener("online", () => { if (!conectado()) { intentos = 0; conectar(); } });

  function enviarWs(datos) {
    if (!conectado()) return false;
    socket.send(JSON.stringify(datos));
    return true;
  }

  /* ------------------------------------------------------------------ mensajes del servidor */
  function alRecibir(m) {
    switch (m.tipo) {
      case "hola":
        m.en_linea.forEach((id) => enLinea.add(id));
        if (typeof pintarPresencia === "function") pintarPresencia();
        break;
      case "presencia":
        m.en_linea ? enLinea.add(m.usuario_id) : enLinea.delete(m.usuario_id);
        if (typeof pintarPresencia === "function") pintarPresencia();
        break;
      case "notificacion": nuevaNotificacion(m.notificacion); break;
      case "enviado": if (typeof mensajeEnviado === "function") mensajeEnviado(m); break;
      case "leidas":
        fijarPendientes(m.pendientes);
        if (typeof marcarLeidasEnPantalla === "function") marcarLeidasEnPantalla(m.ids);
        break;
      case "escribiendo": if (typeof alEscribir === "function") alEscribir(m.de); break;
      case "error":
        if (m.codigo === "token") return;              // el cierre de conexión dispara la reconexión con un pase nuevo
        if (typeof errorDeEnvio === "function") errorDeEnvio(m);
        break;
    }
  }

  function nuevaNotificacion(n) {
    n.ts = momento(n.hace_seg);
    // Si justo tengo abierta la conversación con quien escribe, el mensaje entra al hilo y se marca leído
    const hiloAbierto = typeof contactoActual !== "undefined" && contactoActual && n.tipo === "mensaje" && Number(n.remitente_id) === contactoActual.id;
    if (hiloAbierto) {
      agregarBurbuja(n, false);
      enviarWs({ tipo: "leer", ids: [n.id] });
      return;
    }
    fijarPendientes(pendientes + 1);
    mostrarToast(n);
    if (typeof agregarAlHistorial === "function") agregarAlHistorial(n);
    if (n.tipo === "mensaje" && typeof cargarContactos === "function") cargarContactos();
  }

  /* ======================================================================
     Panel (solo en notificaciones.php): historial, contactos y chat
     ====================================================================== */
  const lista = $("listaNotif");
  let alReconectar, pintarPresencia, mensajeEnviado, marcarLeidasEnPantalla, alEscribir, errorDeEnvio, agregarAlHistorial, cargarContactos, agregarBurbuja;
  let contactoActual = null;

  if (lista) {
    /* ---------- Historial de notificaciones ---------- */
    const filtros = { estado: "todas", tipo: "", pagina: 1 };
    const items = new Map();   // id -> <li>, para evitar duplicados y marcar leídas

    function crearItem(n) {
      const li = el("li", `notif ${Number(n.leida) ? "" : "notif--nueva"} notif--${n.tipo}`);
      li.dataset.id = n.id;
      li.dataset.ts = n.ts ?? momento(n.hace_seg);
      const boton = el("button", "notif__boton");
      boton.type = "button";
      const marca = el("span", "notif__tipo", ETIQUETAS[n.tipo] || n.tipo);
      const cuerpoItem = el("span", "notif__cuerpo");
      cuerpoItem.append(el("strong", "", n.titulo), el("span", "notif__texto", n.mensaje));
      const hora = el("time", "notif__hora", haceCuanto(Number(li.dataset.ts)));
      hora.title = n.fecha || "";
      boton.append(marca, cuerpoItem, hora);
      boton.addEventListener("click", () => {
        if (n.tipo === "mensaje" && n.remitente_id) abrirConversacion({ id: Number(n.remitente_id), nombre: n.remitente || "Contacto" });
        else if (li.classList.contains("notif--nueva")) marcarLeida(n.id);
      });
      li.append(boton);
      items.set(Number(n.id), li);
      return li;
    }

    const coincideFiltro = (n) =>
      (filtros.tipo === "" || n.tipo === filtros.tipo) && (filtros.estado === "todas" || !Number(n.leida));

    function actualizarVacio() {
      $("vacioNotif").hidden = lista.children.length > 0;
    }

    async function cargarHistorial(reiniciar) {
      if (reiniciar) { filtros.pagina = 1; lista.replaceChildren(); items.clear(); }
      const p = new URLSearchParams({ modo: "historial", tipo: filtros.tipo, pagina: filtros.pagina });
      if (filtros.estado === "no_leidas") p.set("no_leidas", "1");
      try {
        const d = await pedirJson("mensajes/listar.php?" + p);
        if (!d.ok) throw new Error(d.mensaje);
        d.notificaciones.forEach((n) => { n.ts = momento(n.hace_seg); if (!items.has(Number(n.id))) lista.append(crearItem(n)); });
        $("masNotif").hidden = filtros.pagina >= d.paginas;
        fijarPendientes(d.pendientes);
      } catch (e) {
        if (reiniciar) { lista.replaceChildren(el("li", "notif-error", "No se pudo cargar el historial. Recargá la página.")); }
      }
      actualizarVacio();
    }

    agregarAlHistorial = (n) => {
      if (items.has(Number(n.id)) || !coincideFiltro(n)) return;
      lista.prepend(crearItem(n));
      actualizarVacio();
    };

    function marcarLeida(id) {
      // Primero WebSocket (rápido); si está caído, el respaldo por HTTP
      if (!enviarWs({ tipo: "leer", ids: [id] })) enviarFormulario("mensajes/leer.php", { ids: [id] }).then((d) => d.ok && fijarPendientes(d.pendientes));
      marcarLeidasEnPantalla([id]);
    }

    marcarLeidasEnPantalla = (ids) => {
      ids.forEach((id) => items.get(Number(id))?.classList.remove("notif--nueva"));
      if (filtros.estado === "no_leidas") ids.forEach((id) => { items.get(Number(id))?.remove(); items.delete(Number(id)); });
      actualizarVacio();
      if (typeof cargarContactos === "function") cargarContactos();
    };

    $("marcarTodas").addEventListener("click", () => {
      if (!enviarWs({ tipo: "leer_todas" })) {
        enviarFormulario("mensajes/leer.php", { todas: 1 }).then((d) => { if (d.ok) { fijarPendientes(d.pendientes); marcarLeidasEnPantalla(d.ids); } });
      }
    });

    document.querySelectorAll("[data-filtro-estado]").forEach((b) => b.addEventListener("click", () => {
      filtros.estado = b.dataset.filtroEstado;
      document.querySelectorAll("[data-filtro-estado]").forEach((x) => {
        const activo = x === b;
        x.classList.toggle("ak-btn--linea", !activo);
        x.setAttribute("aria-pressed", String(activo));
      });
      cargarHistorial(true);
    }));
    $("filtroTipo").addEventListener("change", (e) => { filtros.tipo = e.target.value; cargarHistorial(true); });
    $("botonMas").addEventListener("click", () => { filtros.pagina++; cargarHistorial(false); });

    // "hace 3 min" se actualiza solo
    setInterval(() => lista.querySelectorAll(".notif").forEach((li) => { li.querySelector(".notif__hora").textContent = haceCuanto(Number(li.dataset.ts)); }), 30000);

    /* ---------- Contactos ---------- */
    const listaContactos = $("listaContactos");
    let contactos = [];
    let busqueda = "";
    let peticionContactos = 0;

    cargarContactos = async () => {
      const numero = ++peticionContactos;
      try {
        const d = await pedirJson("mensajes/listar.php?modo=contactos&q=" + encodeURIComponent(busqueda));
        if (!d.ok || numero !== peticionContactos) return;
        contactos = d.contactos;
        pintarContactos();
      } catch (e) { /* si falla, queda la lista anterior */ }
    };

    function pintarContactos() {
      listaContactos.replaceChildren(...contactos.map((c) => {
        const li = el("li");
        const b = el("button", `contacto ${contactoActual && contactoActual.id === Number(c.id) ? "contacto--activo" : ""}`);
        b.type = "button";
        b.dataset.id = c.id;
        const punto = el("i", `punto ${enLinea.has(Number(c.id)) ? "punto--en-linea" : ""}`);
        punto.setAttribute("aria-hidden", "true");
        const nombre = el("span", "contacto__nombre");
        nombre.append(el("strong", "", c.nombre), el("small", "", c.rol));
        b.append(punto, nombre);
        if (Number(c.sin_leer) > 0) b.append(el("span", "chip-n", c.sin_leer));
        b.setAttribute("aria-label", `${c.nombre}, ${c.rol}${enLinea.has(Number(c.id)) ? ", en línea" : ""}${Number(c.sin_leer) ? `, ${c.sin_leer} sin leer` : ""}`);
        b.addEventListener("click", () => abrirConversacion({ id: Number(c.id), nombre: c.nombre }));
        li.append(b);
        return li;
      }));
      if (!contactos.length) listaContactos.append(el("li", "contactos__vacio", busqueda ? "Nadie coincide con la búsqueda." : "Todavía no hay contactos."));
      const total = contactos.reduce((s, c) => s + Number(c.sin_leer), 0);
      const chip = $("chipMsj");
      if (chip) { chip.textContent = total; chip.hidden = total === 0; }
    }

    pintarPresencia = () => {
      pintarContactos();
      actualizarEstadoChat();
    };

    let temporizadorBusqueda;
    $("buscarContacto").addEventListener("input", (e) => {
      clearTimeout(temporizadorBusqueda);
      temporizadorBusqueda = setTimeout(() => { busqueda = e.target.value.trim(); cargarContactos(); }, 250);
    });

    /* ---------- Conversación ---------- */
    const hilo = $("hilo");
    const burbujas = new Map();   // id de notificación o tmp -> elemento

    function actualizarEstadoChat() {
      if (!contactoActual) return;
      const on = enLinea.has(contactoActual.id);
      const e = $("chatEstado");
      e.textContent = on ? "en línea" : "desconectado";
      e.classList.toggle("enlinea--si", on);
    }

    agregarBurbuja = (n, propio, tmp) => {
      if (n.id && burbujas.has(Number(n.id))) return burbujas.get(Number(n.id));
      const b = el("div", `burbuja ${propio ? "burbuja--yo" : "burbuja--otro"}`);
      b.append(el("p", "", n.mensaje), el("span", "burbuja__hora", horaCorta(n.ts ?? momento(n.hace_seg ?? 0))));
      hilo.append(b);
      if (n.id) burbujas.set(Number(n.id), b);
      if (tmp) burbujas.set(tmp, b);
      hilo.scrollTop = hilo.scrollHeight;
      return b;
    };

    async function abrirConversacion(contacto) {
      contactoActual = contacto;
      burbujas.clear();
      hilo.replaceChildren();
      $("chatVacio").hidden = true;
      $("panelHilo").hidden = false;
      $("panelContactos").classList.add("chat__contactos--oculto");
      $("chatNombre").textContent = contacto.nombre;
      $("chatSub").textContent = contacto.nombre;
      $("errorMensaje").textContent = "";
      actualizarEstadoChat();
      pintarContactos();
      cambiarVista("mensajes");
      try {
        const d = await pedirJson("mensajes/listar.php?modo=conversacion&con=" + contacto.id);
        if (!d.ok || !contactoActual || contactoActual.id !== contacto.id) return;
        d.mensajes.forEach((n) => { n.ts = momento(n.hace_seg); agregarBurbuja(n, Number(n.remitente_id) === YO); });
        if (!d.mensajes.length) hilo.append(el("p", "hilo__vacio", "Todavía no hay mensajes. ¡Escribí el primero!"));
        fijarPendientes(d.pendientes);
        if (d.leidos.length) { enviarWs({ tipo: "leer", ids: d.leidos }); marcarLeidasEnPantalla(d.leidos); }
        $("textoMensaje").focus({ preventScroll: true });
      } catch (e) {
        hilo.append(el("p", "hilo__vacio", "No se pudo cargar la conversación."));
      }
    }

    $("volverContactos").addEventListener("click", () => {
      contactoActual = null;
      $("panelHilo").hidden = true;
      $("chatVacio").hidden = false;
      $("panelContactos").classList.remove("chat__contactos--oculto");
      $("chatSub").textContent = "elegí un contacto";
      pintarContactos();
    });

    /* ----- enviar ----- */
    let contadorTmp = 0;
    $("formMensaje").addEventListener("submit", async (e) => {
      e.preventDefault();
      const campo = $("textoMensaje");
      const texto = campo.value.trim();
      const error = $("errorMensaje");
      error.textContent = "";
      if (!texto || !contactoActual) return;
      if (texto.length > 500) { error.textContent = "El mensaje no puede pasar de 500 caracteres."; return; }

      hilo.querySelector(".hilo__vacio")?.remove();
      const tmp = `t${++contadorTmp}`;
      const burbuja = agregarBurbuja({ mensaje: texto, ts: Date.now() }, true, tmp);
      burbuja.classList.add("burbuja--enviando");
      campo.value = "";

      if (enviarWs({ tipo: "mensaje", para: contactoActual.id, texto, tmp })) return;   // la confirmación llega como "enviado"

      // Respaldo: sin WebSocket se envía por HTTP; PHP guarda y le avisa al destinatario por el canal interno
      try {
        const d = await enviarFormulario("mensajes/enviar.php", { para: contactoActual.id, texto, tmp });
        if (!d.ok) throw new Error(d.mensaje);
        d.mensaje.ts = momento(d.mensaje.hace_seg);
        confirmarBurbuja(tmp, d.mensaje);
      } catch (err) {
        fallarBurbuja(tmp, err.message || "No se pudo enviar.");
      }
    });

    function confirmarBurbuja(tmp, fila) {
      const b = burbujas.get(tmp);
      if (b) {
        b.classList.remove("burbuja--enviando");
        burbujas.set(Number(fila.id), b);
        burbujas.delete(tmp);
      }
    }

    function fallarBurbuja(tmp, texto) {
      const b = burbujas.get(tmp);
      if (b) { b.classList.remove("burbuja--enviando"); b.classList.add("burbuja--fallo"); b.append(el("span", "burbuja__error", "No enviado")); }
      $("errorMensaje").textContent = texto;
    }

    mensajeEnviado = (m) => {
      const fila = m.mensaje;
      fila.ts = momento(fila.hace_seg);
      if (m.tmp && burbujas.has(m.tmp)) { confirmarBurbuja(m.tmp, fila); return; }
      // Enviado desde otra pestaña mía: si tengo ese chat abierto, aparece acá también
      if (contactoActual && Number(fila.usuario_id) === contactoActual.id) { hilo.querySelector(".hilo__vacio")?.remove(); agregarBurbuja(fila, true); }
      cargarContactos();
    };

    errorDeEnvio = (m) => {
      if (m.tmp && burbujas.has(m.tmp)) fallarBurbuja(m.tmp, m.mensaje);
      else $("errorMensaje").textContent = m.mensaje;
    };

    /* ----- "está escribiendo…" ----- */
    let ultimoAviso = 0, ocultarEscribiendo;
    $("textoMensaje").addEventListener("input", () => {
      if (!contactoActual || Date.now() - ultimoAviso < 2000) return;
      ultimoAviso = Date.now();
      enviarWs({ tipo: "escribiendo", para: contactoActual.id });
    });
    alEscribir = (de) => {
      if (!contactoActual || contactoActual.id !== Number(de)) return;
      const p = $("escribiendo");
      p.textContent = `${contactoActual.nombre} está escribiendo…`;
      p.hidden = false;
      clearTimeout(ocultarEscribiendo);
      ocultarEscribiendo = setTimeout(() => (p.hidden = true), 3000);
    };

    /* ---------- Pestañas en pantallas chicas ---------- */
    function cambiarVista(vista) {
      $("sala").dataset.vista = vista;
      document.querySelectorAll("[data-vista].ak-btn").forEach((b) => {
        const activo = b.dataset.vista === vista;
        b.classList.toggle("ak-btn--linea", !activo);
        b.setAttribute("aria-selected", String(activo));
      });
    }
    document.querySelectorAll("[data-vista].ak-btn").forEach((b) => b.addEventListener("click", () => cambiarVista(b.dataset.vista)));
    if (location.hash === "#notificaciones") cambiarVista("notificaciones");

    // Al reconectar se recupera lo que pudo llegar mientras la conexión estuvo caída
    let primeraConexion = true;
    alReconectar = () => {
      if (primeraConexion) { primeraConexion = false; return; }
      cargarHistorial(true);
      cargarContactos();
      if (contactoActual) abrirConversacion(contactoActual);
    };

    cargarHistorial(true);
    cargarContactos();
  }

  conectar();
})();
