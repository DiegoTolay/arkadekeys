/* ==========================================================================
   validaciones.js · formularios de login y registro (TP9)
   Es una ayuda para quien usa el formulario: el servidor vuelve a validar todo
   (un navegador puede saltearse este archivo, el servidor no).
   ========================================================================== */

// Botón "Ver / Ocultar" de las contraseñas
document.querySelectorAll("[data-mostrar-clave]").forEach((boton) => {
  const campo = document.getElementById(boton.dataset.mostrarClave);
  boton.addEventListener("click", () => {
    const visible = campo.type === "text";
    campo.type = visible ? "password" : "text";
    boton.textContent = visible ? "Ver" : "Ocultar";
    boton.setAttribute("aria-pressed", String(!visible));
  });
});

document.querySelectorAll("[data-cerrar-aviso]").forEach((b) => b.addEventListener("click", () => b.closest(".ak-aviso").remove()));

/** Marca un campo como válido/inválido y escribe su mensaje. */
function mostrar(campo, mensaje) {
  const caja = document.getElementById("error-" + campo.id);
  if (caja) caja.textContent = mensaje;
  campo.classList.toggle("is-invalid", mensaje !== "");
  campo.classList.toggle("is-valid", mensaje === "" && campo.value !== "");
  campo.setAttribute("aria-invalid", mensaje !== "" ? "true" : "false");
  return mensaje === "";
}

/** Conecta las reglas de un formulario: valida al salir del campo, al enviar, y vuelve a validar mientras se corrige. */
function conectar(form, reglas) {
  const campos = Object.keys(reglas).map((id) => form.elements[id]);
  const validar = (campo) => mostrar(campo, reglas[campo.id](campo.value));

  campos.forEach((campo) => {
    // Un campo vacío no se marca al salir de él: si no, el mensaje corre el diseño y se pierde el clic en otro botón
    campo.addEventListener("blur", () => {
      if (campo.value === "" && !form.dataset.intentado) return;
      campo.dataset.tocado = "1";
      validar(campo);
    });
    campo.addEventListener("input", () => { if (campo.dataset.tocado || campo.classList.contains("is-invalid")) validar(campo); });
  });
  form.addEventListener("submit", (e) => {
    form.dataset.intentado = "1";
    const resultados = campos.map(validar);
    if (resultados.includes(false)) {
      e.preventDefault();
      campos[resultados.indexOf(false)].focus();
    }
  });
  return { campos, validar };
}

/* ---------- Login ---------- */
const formLogin = document.getElementById("formLogin");
if (formLogin) {
  conectar(formLogin, {
    usuario: (v) => (v.trim() ? "" : "Escribí tu usuario o correo."),
    password: (v) => (v ? "" : "Escribí tu contraseña."),
  });
}

/* ---------- Registro ---------- */
const formRegistro = document.getElementById("formRegistro");
if (formRegistro) {
  const requisitos = {
    largo: (v) => v.length >= 8,
    mayus: (v) => /[A-ZÁÉÍÓÚÑ]/.test(v),
    minus: (v) => /[a-záéíóúñ]/.test(v),
    numero: (v) => /\d/.test(v),
  };
  const textos = { largo: "8 caracteres o más", mayus: "una mayúscula", minus: "una minúscula", numero: "un número" };
  const campoClave = formRegistro.elements.password;

  // La lista de requisitos se tilda mientras se escribe
  campoClave.addEventListener("input", () => {
    for (const [clave, cumple] of Object.entries(requisitos)) {
      document.querySelector(`[data-req="${clave}"]`).classList.toggle("cumple", cumple(campoClave.value));
    }
  });

  const { validar } = conectar(formRegistro, {
    usuario(v) {
      v = v.trim();
      if (!v) return "Elegí un nombre de usuario.";
      return /^[A-Za-z0-9_]{3,30}$/.test(v) ? "" : "Entre 3 y 30 caracteres: letras, números o guion bajo.";
    },
    email(v) {
      v = v.trim();
      if (!v) return "Escribí tu correo electrónico.";
      return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) ? "" : "El correo no parece válido. Ejemplo: nombre@correo.com";
    },
    password(v) {
      if (!v) return "Elegí una contraseña.";
      const falta = Object.keys(requisitos).filter((k) => !requisitos[k](v)).map((k) => textos[k]);
      return falta.length ? "A la contraseña le falta: " + falta.join(", ") + "." : "";
    },
    confirmar: (v) => (v === campoClave.value ? "" : "Las contraseñas no coinciden."),
  });

  // Si cambia la contraseña y ya había repetido la confirmación, se vuelve a comparar
  campoClave.addEventListener("input", () => {
    const conf = formRegistro.elements.confirmar;
    if (conf.value) validar(conf);
  });
}
