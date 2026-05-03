// Guarda el estado principal de la aplicacion en un solo objeto.
const estado = {
    usuario: null,
    chatActivo: null,
    intervalo: null,
    tema: localStorage.getItem("temaMensajeria") || "claro"
};

// Centraliza las referencias a elementos del DOM para reutilizarlas en todo el archivo.
const ui = {
    authView: document.getElementById("authView"),
    chatView: document.getElementById("chatView"),
    loginTab: document.getElementById("loginTab"),
    registerTab: document.getElementById("registerTab"),
    loginForm: document.getElementById("loginForm"),
    registerForm: document.getElementById("registerForm"),
    userInitial: document.getElementById("userInitial"),
    userName: document.getElementById("userName"),
    userEmail: document.getElementById("userEmail"),
    logoutBtn: document.getElementById("logoutBtn"),
    themeBtn: document.getElementById("themeBtn"),
    emailSearch: document.getElementById("emailSearch"),
    searchBtn: document.getElementById("searchBtn"),
    searchResults: document.getElementById("searchResults"),
    chatList: document.getElementById("chatList"),
    chatTitle: document.getElementById("chatTitle"),
    chatSubtitle: document.getElementById("chatSubtitle"),
    messages: document.getElementById("messages"),
    messageForm: document.getElementById("messageForm"),
    messageInput: document.getElementById("messageInput"),
    sendBtn: document.getElementById("sendBtn"),
    deleteChatBtn: document.getElementById("deleteChatBtn")
};

// Aplica el tema guardado antes de iniciar cualquier otra interaccion.
document.body.classList.toggle("dark", estado.tema === "oscuro");

// Envia peticiones POST al backend y devuelve la respuesta JSON.
async function post(accion, datos = {}) {
    const cuerpo = new FormData();
    cuerpo.append("accion", accion);
    Object.entries(datos).forEach(([clave, valor]) => cuerpo.append(clave, valor));

    const respuesta = await fetch("api.php", { method: "POST", body: cuerpo });
    return respuesta.json();
}

// Envia peticiones GET al backend para lecturas simples.
async function get(accion, params = {}) {
    const url = new URL("api.php", window.location.href);
    url.searchParams.set("accion", accion);
    Object.entries(params).forEach(([clave, valor]) => url.searchParams.set(clave, valor));

    const respuesta = await fetch(url);
    return respuesta.json();
}

// Muestra alertas bonitas con SweetAlert2.
function alerta(icono, titulo, texto = "") {
    return Swal.fire({ icon: icono, title: titulo, text: texto, confirmButtonColor: "#2563eb" });
}

// Evita inyecciones HTML al pintar datos recibidos de la base de datos.
function escapar(texto) {
    const div = document.createElement("div");
    div.textContent = texto ?? "";
    return div.innerHTML;
}

// Obtiene la inicial visible de un nombre o correo.
function inicial(valor) {
    return (valor || "U").trim().charAt(0).toUpperCase();
}

// Cambia entre formularios de inicio de sesion y registro.
function cambiarAuth(modo) {
    const registro = modo === "registro";
    ui.loginTab.classList.toggle("active", !registro);
    ui.registerTab.classList.toggle("active", registro);
    ui.loginForm.classList.toggle("hidden", registro);
    ui.registerForm.classList.toggle("hidden", !registro);
}

// Muestra la vista correcta segun exista o no una sesion activa.
function pintarSesion() {
    const autenticado = Boolean(estado.usuario);
    ui.authView.classList.toggle("hidden", autenticado);
    ui.chatView.classList.toggle("hidden", !autenticado);

    if (autenticado) {
        ui.userInitial.textContent = inicial(estado.usuario.nombre);
        ui.userName.textContent = estado.usuario.nombre;
        ui.userEmail.textContent = estado.usuario.correo;
    }
}

// Carga la sesion actual al abrir la pagina.
async function cargarSesion() {
    const res = await get("sesion");
    estado.usuario = res.datos.autenticado ? res.datos : null;
    pintarSesion();

    if (estado.usuario) {
        await listarChats();
        iniciarActualizacion();
    }
}

// Lista todos los chats y los pinta en la columna izquierda.
async function listarChats() {
    const res = await get("listar_chats");
    if (!res.ok) return;

    ui.chatList.innerHTML = res.datos.length ? "" : "<div class='empty-state'><span>No hay chats todavia.</span></div>";

    res.datos.forEach(chat => {
        const boton = document.createElement("button");
        boton.className = `chat-item ${estado.chatActivo?.id === Number(chat.id) ? "active" : ""}`;
        boton.type = "button";
        boton.innerHTML = `
            <span class="avatar">${escapar(inicial(chat.nombre))}</span>
            <span class="chat-copy">
                <strong>${escapar(chat.nombre)}</strong>
                <span>${escapar(chat.ultimo_mensaje)}</span>
            </span>
            ${Number(chat.no_leidos) > 0 ? `<span class="badge">${chat.no_leidos}</span>` : "<span class='chat-meta'>Chat</span>"}
        `;
        boton.addEventListener("click", () => abrirChat(chat));
        ui.chatList.appendChild(boton);
    });
}

// Abre una conversacion, activa el formulario y carga su historial.
async function abrirChat(chat) {
    estado.chatActivo = { id: Number(chat.id), nombre: chat.nombre, correo: chat.correo };
    ui.chatTitle.textContent = chat.nombre;
    ui.chatSubtitle.textContent = chat.correo;
    ui.messageInput.disabled = false;
    ui.sendBtn.disabled = false;
    ui.deleteChatBtn.classList.remove("hidden");
    await listarChats();
    await leerMensajes();
    ui.messageInput.focus();
}

// Lee el historial de mensajes del chat activo.
async function leerMensajes() {
    if (!estado.chatActivo) return;

    const res = await get("leer_mensajes", { conversacion_id: estado.chatActivo.id });
    if (!res.ok) {
        alerta("error", "No se pudo leer el chat", res.mensaje);
        return;
    }

    ui.messages.innerHTML = "";
    if (!res.datos.length) {
        ui.messages.innerHTML = "<div class='empty-state'><strong>Empieza la conversacion</strong><span>El primer mensaje aparecera aqui.</span></div>";
        return;
    }

    res.datos.forEach(mensaje => pintarMensaje(mensaje));
    ui.messages.scrollTop = ui.messages.scrollHeight;
}

// Pinta cada mensaje y agrega acciones de editar/eliminar cuando pertenece al usuario actual.
function pintarMensaje(mensaje) {
    const propio = Number(mensaje.remitente_id) === Number(estado.usuario.id);
    const fila = document.createElement("article");
    fila.className = `message ${propio ? "own" : "other"}`;
    fila.innerHTML = `
        <div class="bubble">${escapar(mensaje.contenido)}</div>
        <div class="message-meta">${propio ? "Tu" : escapar(mensaje.nombre)} · ${escapar(mensaje.creado_en)}</div>
    `;

    if (propio) {
        const acciones = document.createElement("div");
        const editar = document.createElement("button");
        const eliminar = document.createElement("button");

        acciones.className = "message-actions";
        editar.type = "button";
        editar.textContent = "Editar";
        editar.dataset.editar = mensaje.id;
        editar.dataset.texto = mensaje.contenido;

        eliminar.type = "button";
        eliminar.textContent = "Eliminar";
        eliminar.dataset.eliminar = mensaje.id;

        acciones.append(editar, eliminar);
        fila.appendChild(acciones);
    }

    ui.messages.appendChild(fila);
}

// Busca contactos por correo y permite abrir el chat con un clic.
async function buscarUsuarios() {
    const correo = ui.emailSearch.value.trim();
    if (!correo) {
        alerta("info", "Escribe un correo", "Puedes buscar por una parte del correo electronico.");
        return;
    }

    const res = await post("buscar_usuario", { correo });
    ui.searchResults.innerHTML = "";

    if (!res.datos.length) {
        ui.searchResults.innerHTML = "<div class='result-item'><small>No se encontraron usuarios.</small></div>";
        return;
    }

    res.datos.forEach(usuario => {
        const item = document.createElement("button");
        item.className = "result-item";
        item.type = "button";
        item.innerHTML = `<strong>${escapar(usuario.nombre)}</strong><small>${escapar(usuario.correo)}</small>`;
        item.addEventListener("click", () => crearChat(usuario.id));
        ui.searchResults.appendChild(item);
    });
}

// Crea o recupera una conversacion con el usuario seleccionado.
async function crearChat(usuarioId) {
    const res = await post("crear_chat", { usuario_id: usuarioId });
    if (!res.ok) {
        alerta("error", "No se pudo abrir el chat", res.mensaje);
        return;
    }

    ui.searchResults.innerHTML = "";
    ui.emailSearch.value = "";
    await listarChats();

    const chats = await get("listar_chats");
    const chat = chats.datos.find(item => Number(item.id) === Number(res.datos.conversacion_id));
    if (chat) await abrirChat(chat);
}

// Envia un nuevo mensaje al chat activo.
async function enviarMensaje(evento) {
    evento.preventDefault();
    if (!estado.chatActivo) return;

    const contenido = ui.messageInput.value.trim();
    if (!contenido) return;

    const res = await post("crear_mensaje", { conversacion_id: estado.chatActivo.id, contenido });
    if (!res.ok) {
        alerta("error", "No se envio el mensaje", res.mensaje);
        return;
    }

    ui.messageInput.value = "";
    await leerMensajes();
    await listarChats();
}

// Edita mensajes propios usando SweetAlert2 como cuadro de entrada.
async function editarMensaje(id, textoActual) {
    const resultado = await Swal.fire({
        title: "Editar mensaje",
        input: "text",
        inputValue: textoActual,
        showCancelButton: true,
        confirmButtonText: "Guardar",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#2563eb",
        inputValidator: valor => !valor.trim() && "El mensaje no puede quedar vacio."
    });

    if (!resultado.isConfirmed) return;

    const res = await post("actualizar_mensaje", { mensaje_id: id, contenido: resultado.value.trim() });
    await alerta(res.ok ? "success" : "error", res.mensaje);
    await leerMensajes();
    await listarChats();
}

// Elimina mensajes propios despues de confirmar la accion.
async function eliminarMensaje(id) {
    const confirmar = await Swal.fire({
        icon: "warning",
        title: "Eliminar mensaje",
        text: "Esta accion quitara el mensaje del historial.",
        showCancelButton: true,
        confirmButtonText: "Eliminar",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#dc2626"
    });

    if (!confirmar.isConfirmed) return;

    const res = await post("eliminar_mensaje", { mensaje_id: id });
    await alerta(res.ok ? "success" : "error", res.mensaje);
    await leerMensajes();
    await listarChats();
}

// Elimina el chat completo para ambos usuarios.
async function eliminarChat() {
    if (!estado.chatActivo) return;

    const confirmar = await Swal.fire({
        icon: "warning",
        title: "Eliminar chat",
        text: "Se eliminara la conversacion completa.",
        showCancelButton: true,
        confirmButtonText: "Eliminar",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#dc2626"
    });

    if (!confirmar.isConfirmed) return;

    const res = await post("eliminar_chat", { conversacion_id: estado.chatActivo.id });
    await alerta(res.ok ? "success" : "error", res.mensaje);
    estado.chatActivo = null;
    ui.chatTitle.textContent = "Selecciona un chat";
    ui.chatSubtitle.textContent = "Abre una conversacion para ver el historial.";
    ui.messages.innerHTML = "<div class='empty-state'><strong>Sin chat activo</strong><span>Busca un correo o selecciona una conversacion existente.</span></div>";
    ui.messageInput.disabled = true;
    ui.sendBtn.disabled = true;
    ui.deleteChatBtn.classList.add("hidden");
    await listarChats();
}

// Mantiene el flujo de mensajes en tiempo casi real mediante consultas periodicas.
function iniciarActualizacion() {
    clearInterval(estado.intervalo);
    estado.intervalo = setInterval(async () => {
        if (estado.usuario) {
            await listarChats();
            if (estado.chatActivo) await leerMensajes();
        }
    }, 2500);
}

// Alterna el tema claro/oscuro y guarda la preferencia local.
function alternarTema() {
    estado.tema = estado.tema === "oscuro" ? "claro" : "oscuro";
    localStorage.setItem("temaMensajeria", estado.tema);
    document.body.classList.toggle("dark", estado.tema === "oscuro");
}

// Conecta eventos de autenticacion, busqueda, mensajes y acciones CRUD.
ui.loginTab.addEventListener("click", () => cambiarAuth("login"));
ui.registerTab.addEventListener("click", () => cambiarAuth("registro"));
ui.themeBtn.addEventListener("click", alternarTema);
ui.searchBtn.addEventListener("click", buscarUsuarios);
ui.messageForm.addEventListener("submit", enviarMensaje);
ui.deleteChatBtn.addEventListener("click", eliminarChat);

// Permite buscar contactos presionando Enter en el campo de correo.
ui.emailSearch.addEventListener("keydown", evento => {
    if (evento.key === "Enter") {
        evento.preventDefault();
        buscarUsuarios();
    }
});

// Maneja el inicio de sesion desde el formulario.
ui.loginForm.addEventListener("submit", async evento => {
    evento.preventDefault();
    const datos = Object.fromEntries(new FormData(ui.loginForm));
    const res = await post("login", datos);

    if (!res.ok) {
        alerta("error", "No se pudo iniciar sesion", res.mensaje);
        return;
    }

    estado.usuario = res.datos;
    pintarSesion();
    await listarChats();
    iniciarActualizacion();
});

// Maneja la creacion de cuentas desde el formulario.
ui.registerForm.addEventListener("submit", async evento => {
    evento.preventDefault();
    const datos = Object.fromEntries(new FormData(ui.registerForm));
    const res = await post("registro", datos);

    if (!res.ok) {
        alerta("error", "No se pudo crear la cuenta", res.mensaje);
        return;
    }

    estado.usuario = res.datos;
    pintarSesion();
    await listarChats();
    iniciarActualizacion();
});

// Cierra sesion y regresa a la pantalla de acceso.
ui.logoutBtn.addEventListener("click", async () => {
    await post("logout");
    estado.usuario = null;
    estado.chatActivo = null;
    clearInterval(estado.intervalo);
    pintarSesion();
});

// Delega acciones de editar y eliminar mensajes desde el contenedor del historial.
ui.messages.addEventListener("click", evento => {
    const editar = evento.target.closest("[data-editar]");
    const eliminar = evento.target.closest("[data-eliminar]");

    if (editar) editarMensaje(editar.dataset.editar, editar.dataset.texto);
    if (eliminar) eliminarMensaje(eliminar.dataset.eliminar);
});

// Arranca la aplicacion cargando la sesion actual.
cargarSesion();
