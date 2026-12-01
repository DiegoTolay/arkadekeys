/* ==========================================================================
   charts.js · gráficos del resumen con datos reales (TP12)
   Los números no están en este archivo: se piden a panel/datos.php, que los
   calcula con consultas SQL. Al cambiar el período se vuelve a pedir sin recargar.
   ========================================================================== */

const COLORES = { rojo: "#C93A26", tinta: "#1B1A17", amarillo: "#F0B72A", verde: "#1F6F4D", gris: "#9C9582", hoja: "#FBF8F1" };
const pesos = new Intl.NumberFormat("es-AR", { style: "currency", currency: "ARS", maximumFractionDigits: 0 });
const MESES_CORTOS = ["ene", "feb", "mar", "abr", "may", "jun", "jul", "ago", "sep", "oct", "nov", "dic"];

Chart.defaults.font.family = '"Plex Mono", ui-monospace, monospace';
Chart.defaults.font.size = 11;
Chart.defaults.color = COLORES.tinta;
Chart.defaults.borderColor = "rgba(27,26,23,.14)";

const tooltip = {
  backgroundColor: COLORES.tinta, padding: 10, cornerRadius: 0, boxPadding: 4,
  titleFont: { family: '"Plex Mono", monospace', weight: "600" }, bodyFont: { family: '"Plex Mono", monospace' },
};
const leyenda = { align: "start", labels: { boxWidth: 12, boxHeight: 12, padding: 14 } };

const graficos = {};   // instancias de Chart.js, para actualizarlas en lugar de crearlas de nuevo
const estado = document.getElementById("estado-grafico");

/** "2026-03" -> "mar 26" */
function etiquetaMes(clave) {
  const [anio, mes] = clave.split("-");
  return `${MESES_CORTOS[Number(mes) - 1]} ${anio.slice(2)}`;
}

/** Crea el gráfico la primera vez y, las siguientes, solo cambia sus datos. */
function dibujar(id, config) {
  if (graficos[id]) {
    graficos[id].data = config.data;
    graficos[id].update();
  } else {
    graficos[id] = new Chart(document.getElementById(id), config);
  }
}

/** Mini-gráfica de línea de las ventas diarias. */
function sparkline(valores) {
  const contenedor = document.querySelector("[data-spark]");
  if (!contenedor || valores.length < 2) return;
  const ancho = 90, alto = 28, min = Math.min(...valores), rango = Math.max(...valores) - min || 1;
  const puntos = valores.map((v, i) => `${((i / (valores.length - 1)) * ancho).toFixed(1)},${(alto - 3 - ((v - min) / rango) * (alto - 6)).toFixed(1)}`);
  const [ux, uy] = puntos[puntos.length - 1].split(",");
  contenedor.innerHTML = `<svg viewBox="0 0 ${ancho} ${alto}" width="${ancho}" height="${alto}" aria-hidden="true">
    <polyline points="${puntos.join(" ")}" fill="none" stroke="currentColor" stroke-width="1.5"/>
    <circle cx="${ux}" cy="${uy}" r="3" fill="${COLORES.rojo}"/></svg>`;
}

function pintar(d) {
  dibujar("graf-mensual", {
    type: "bar",
    data: {
      labels: d.mensual.map((m) => etiquetaMes(m.mes)),
      datasets: [
        { label: "Digital", data: d.mensual.map((m) => m.digital), backgroundColor: COLORES.rojo },
        { label: "Físico", data: d.mensual.map((m) => m.fisico), backgroundColor: COLORES.tinta },
      ],
    },
    options: {
      responsive: true, maintainAspectRatio: false, categoryPercentage: 0.78, barPercentage: 0.95,
      plugins: { legend: leyenda, tooltip: { ...tooltip, callbacks: { label: (c) => ` ${c.dataset.label}: ${pesos.format(c.parsed.y)}` } } },
      scales: {
        x: { grid: { display: false } },
        y: { beginAtZero: true, border: { display: false }, ticks: { maxTicksLimit: 6, callback: (v) => (v / 1000000).toLocaleString("es-AR") + " M" } },
      },
    },
  });

  dibujar("graf-plataforma", {
    type: "doughnut",
    data: {
      labels: d.plataformas.map((p) => p.plataforma),
      datasets: [{ data: d.plataformas.map((p) => Number(p.total)), backgroundColor: [COLORES.tinta, COLORES.rojo, COLORES.amarillo, COLORES.gris], borderColor: COLORES.hoja, borderWidth: 3 }],
    },
    options: {
      responsive: true, maintainAspectRatio: false, cutout: "60%",
      plugins: { legend: { position: "bottom", labels: leyenda.labels }, tooltip: { ...tooltip, callbacks: { label: (c) => ` ${c.label}: ${pesos.format(c.parsed)}` } } },
    },
  });

  dibujar("graf-top", {
    type: "bar",
    data: { labels: d.top.map((j) => j.nombre), datasets: [{ label: "Unidades", data: d.top.map((j) => Number(j.unidades)), backgroundColor: COLORES.tinta }] },
    options: {
      indexAxis: "y", responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { ...tooltip, callbacks: { label: (c) => ` ${c.parsed.x} unidades` } } },
      scales: { x: { beginAtZero: true, border: { display: false }, ticks: { precision: 0 } }, y: { grid: { display: false } } },
    },
  });

  const ordenEstados = Object.keys(d.estados);
  dibujar("graf-estados", {
    type: "bar",
    data: {
      labels: ordenEstados,
      datasets: [{ label: "Pedidos", data: ordenEstados.map((e) => d.estados[e]), backgroundColor: [COLORES.amarillo, COLORES.gris, COLORES.tinta, COLORES.verde, COLORES.rojo] }],
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { ...tooltip, callbacks: { label: (c) => ` ${c.parsed.y} pedidos` } } },
      scales: { x: { grid: { display: false } }, y: { beginAtZero: true, border: { display: false }, ticks: { precision: 0 } } },
    },
  });

  sparkline(d.diario);
}

let pedidoActual = 0;   // numera los pedidos: si llegan dos respuestas, solo se usa la última

async function cargar(meses) {
  const numero = ++pedidoActual;
  estado.textContent = "Cargando datos…";
  try {
    const respuesta = await fetch(`datos.php?meses=${meses}`, { headers: { Accept: "application/json" } });
    if (respuesta.status === 401) { location.href = "../login.php"; return; }      // la sesión venció
    const datos = await respuesta.json();
    if (!respuesta.ok || !datos.ok) throw new Error(datos.mensaje || "HTTP " + respuesta.status);
    if (numero !== pedidoActual) return;
    pintar(datos);
    estado.textContent = "";
  } catch (error) {
    if (numero === pedidoActual) estado.textContent = "No se pudieron cargar los gráficos. Recargá la página para reintentar.";
  }
}

document.querySelectorAll("[data-meses]").forEach((boton) => {
  boton.addEventListener("click", () => {
    document.querySelectorAll("[data-meses]").forEach((b) => {
      const activo = b === boton;
      b.classList.toggle("ak-btn--linea", !activo);
      b.setAttribute("aria-pressed", String(activo));
    });
    cargar(Number(boton.dataset.meses));
  });
});

cargar(Number(document.querySelector("[data-meses][aria-pressed=true]")?.dataset.meses || 12));
