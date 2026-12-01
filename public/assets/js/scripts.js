/* ==========================================================================
   scripts.js · comportamientos comunes del panel (TP12)
   ========================================================================== */

// Cerrar los avisos
document.querySelectorAll("[data-cerrar-aviso]").forEach((b) => b.addEventListener("click", () => b.closest(".ak-aviso").remove()));

// En los filtros, los selectores y las fechas aplican al cambiar (el botón "Filtrar" sigue sirviendo sin JavaScript)
document.querySelectorAll(".filtros select, .filtros input[type=date], .filtros input[type=checkbox]").forEach((c) => {
  c.addEventListener("change", () => c.form.requestSubmit());
});

// El panel lateral deslizable se cierra al elegir un enlace (en celulares)
document.querySelectorAll("#lateral .menu a").forEach((a) => {
  a.addEventListener("click", () => bootstrap.Offcanvas.getInstance(document.getElementById("lateral"))?.hide());
});
