// Guarda el estado principal de la aplicacion en un solo objeto.
const estado = {
    usuario: null,
    chatActivo: null,
    intervalo: null,
    adjuntoUrl: null,
    ultimoMensajeId: null,
    firmaMensajes: "",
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
    fileInput: document.getElementById("fileInput"),
    attachBtn: document.getElementById("attachBtn"),
    attachmentPreview: document.getElementById("attachmentPreview"),
    sendBtn: document.getElementById("sendBtn"),
    deleteChatBtn: document.getElementById("deleteChatBtn")
};

// Aplica el tema guardado antes de iniciar cualquier otra interaccion.
document.body.classList.toggle("dark", estado.tema === "oscuro");

// Convierte respuestas del backend en JSON y muestra errores claros si PHP o MySQL fallan.
async function leerJsonSeguro(respuesta) {
    const texto = await respuesta.text();

    try {
        return JSON.parse(texto);
    } catch (error) {
        const detalle = texto.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();
        return {
            ok: false,
            mensaje: detalle || "El servidor no devolvio una respuesta valida. Verifica que Apache y MySQL esten activos."
        };
    }
}

// Envia peticiones POST al backend y devuelve una respuesta controlada.
async function post(accion, datos = {}) {
    try {
        const cuerpo = new FormData();
        cuerpo.append("accion", accion);
        Object.entries(datos).forEach(([clave, valor]) => cuerpo.append(clave, valor));

        const respuesta = await fetch("api.php", { method: "POST", body: cuerpo });
        return leerJsonSeguro(respuesta);
    } catch (error) {
        return { ok: false, mensaje: "No se pudo conectar con el servidor. Verifica Apache y MySQL." };
    }
}

// Envia peticiones GET al backend para lecturas simples.
async function get(accion, params = {}) {
    try {
        const url = new URL("api.php", window.location.href);
        url.searchParams.set("accion", accion);
        Object.entries(params).forEach(([clave, valor]) => url.searchParams.set(clave, valor));

        const respuesta = await fetch(url);
        return leerJsonSeguro(respuesta);
    } catch (error) {
        return { ok: false, mensaje: "No se pudo conectar con el servidor. Verifica Apache y MySQL." };
    }
}

// Muestra alertas bonitas con SweetAlert2.
function alerta(icono, titulo, texto = "") {
    if (window.Swal) {
        return Swal.fire({ icon: icono, title: titulo, text: texto, confirmButtonColor: "#2563eb" });
    }

    window.alert(`${titulo}${texto ? ": " + texto : ""}`);
    return Promise.resolve();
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

// Devuelve el limite maximo de adjuntos permitido por el sistema: 1GB.
function maximoAdjunto() {
    return 1024 * 1024 * 1024;
}

// Convierte bytes en una medida corta y legible para el usuario.
function formatoTamano(bytes) {
    if (!bytes) return "";
    const unidades = ["B", "KB", "MB", "GB"];
    let valor = Number(bytes);
    let indice = 0;

    while (valor >= 1024 && indice < unidades.length - 1) {
        valor /= 1024;
        indice++;
    }

    return `${valor.toFixed(valor >= 10 || indice === 0 ? 0 : 1)} ${unidades[indice]}`;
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

// Limpia el chat activo para que una cuenta nueva no herede la posicion ni conversacion anterior.
function reiniciarPanelChat() {
    estado.chatActivo = null;
    estado.ultimoMensajeId = null;
    estado.firmaMensajes = "";
    limpiarAdjunto();

    ui.chatTitle.textContent = "Selecciona un chat";
    ui.chatSubtitle.textContent = "Abre una conversacion para ver el historial.";
    ui.messages.innerHTML = "<div class='empty-state'><strong>Sin chat activo</strong><span>Busca un correo o selecciona una conversacion existente.</span></div>";
    ui.messages.scrollTop = 0;
    ui.messageInput.value = "";
    ui.messageInput.disabled = true;
    ui.sendBtn.disabled = true;
    ui.attachBtn.disabled = true;
    ui.deleteChatBtn.classList.add("hidden");
    ui.chatList.innerHTML = "";
    ui.searchResults.innerHTML = "";
    ui.emailSearch.value = "";
}

// Carga la sesion actual al abrir la pagina.
async function cargarSesion() {
    const res = await get("sesion");

    if (!res.ok || !res.datos) {
        estado.usuario = null;
        reiniciarPanelChat();
        pintarSesion();
        if (res.mensaje) alerta("error", "No se pudo conectar", res.mensaje);
        return;
    }

    estado.usuario = res.datos.autenticado ? res.datos : null;
    reiniciarPanelChat();
    pintarSesion();

    if (estado.usuario) {
        await listarChats();
        iniciarActualizacion();
    }
}

// Lista todos los chats y los pinta en la columna izquierda.
async function listarChats() {
    const usuarioId = estado.usuario?.id;
    const res = await get("listar_chats");
    if (!res.ok || usuarioId !== estado.usuario?.id) return;

    if (estado.chatActivo && !res.datos.some(chat => Number(chat.id) === estado.chatActivo.id)) {
        reiniciarPanelChat();
    }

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
            ${Number(chat.no_leidos) > 0 ? `<span class="badge">${chat.no_leidos}</span>` : Number(chat.borrado_local) === 1 ? "<span class='chat-meta'>Contacto</span>" : "<span class='chat-meta'>Chat</span>"}
        `;
        boton.addEventListener("click", () => Number(chat.borrado_local) === 1 ? crearChat(chat.usuario_id) : abrirChat(chat));
        ui.chatList.appendChild(boton);
    });
}

// Abre una conversacion, activa el formulario y carga su historial.
async function abrirChat(chat) {
    estado.chatActivo = { id: Number(chat.id), nombre: chat.nombre, correo: chat.correo };
    estado.ultimoMensajeId = null;
    estado.firmaMensajes = "";
    ui.chatTitle.textContent = chat.nombre;
    ui.chatSubtitle.textContent = chat.correo;
    ui.messageInput.disabled = false;
    ui.sendBtn.disabled = false;
    ui.attachBtn.disabled = false;
    ui.deleteChatBtn.classList.remove("hidden");
    await listarChats();
    await leerMensajes();
    ui.messageInput.focus();
}

// Lee el historial de mensajes del chat activo.
async function leerMensajes() {
    if (!estado.chatActivo) return;

    const chatId = estado.chatActivo.id;
    const usuarioId = estado.usuario?.id;
    const estabaAbajo = ui.messages.scrollHeight - ui.messages.scrollTop - ui.messages.clientHeight < 90;
    const res = await get("leer_mensajes", { conversacion_id: chatId });
    if (!estado.chatActivo || estado.chatActivo.id !== chatId || estado.usuario?.id !== usuarioId) {
        return;
    }

    if (!res.ok) {
        alerta("error", "No se pudo leer el chat", res.mensaje);
        return;
    }

    if (!res.datos.length) {
        ui.messages.innerHTML = "<div class='empty-state'><strong>Empieza la conversacion</strong><span>El primer mensaje aparecera aqui.</span></div>";
        estado.ultimoMensajeId = null;
        estado.firmaMensajes = "";
        return;
    }

    const firma = res.datos.map(mensaje => [
        mensaje.id,
        mensaje.contenido,
        mensaje.archivo_nombre,
        mensaje.archivo_tamano,
        mensaje.actualizado_en || mensaje.creado_en
    ].join("|")).join("::");

    if (firma === estado.firmaMensajes) {
        return;
    }

    ui.messages.innerHTML = "";
    res.datos.forEach(mensaje => pintarMensaje(mensaje));
    const ultimo = Number(res.datos[res.datos.length - 1].id);

    if (estado.ultimoMensajeId === null || estabaAbajo) {
        ui.messages.scrollTop = ui.messages.scrollHeight;
    }

    estado.ultimoMensajeId = ultimo;
    estado.firmaMensajes = firma;
}

// Pinta cada mensaje y agrega acciones de editar/eliminar cuando pertenece al usuario actual.
function pintarMensaje(mensaje) {
    const propio = Number(mensaje.remitente_id) === Number(estado.usuario.id);
    const fila = document.createElement("article");
    const tieneTexto = Boolean((mensaje.contenido || "").trim());
    const tieneArchivo = Boolean(mensaje.archivo_nombre);
    fila.className = `message ${propio ? "own" : "other"}`;

    if (tieneTexto) {
        const burbuja = document.createElement("div");
        burbuja.className = "bubble";
        burbuja.innerHTML = escapar(mensaje.contenido);
        fila.appendChild(burbuja);
    }

    if (tieneArchivo) {
        fila.appendChild(crearVistaAdjunto(mensaje));
    }

    const meta = document.createElement("div");
    meta.className = "message-meta";
    meta.textContent = `${propio ? "Tu" : mensaje.nombre} - ${mensaje.creado_en}`;
    fila.appendChild(meta);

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

// Detecta el tipo visual usando MIME y extension para cubrir archivos antiguos.
function tipoVisualAdjunto(mensaje) {
    const mime = (mensaje.archivo_mime || "").toLowerCase();
    const nombre = (mensaje.archivo_nombre || "").toLowerCase();

    if (mime.startsWith("image/") || /\.(png|jpe?g|gif|webp|bmp|svg)$/.test(nombre)) return "imagen";
    if (mime.startsWith("video/") || /\.(mp4|webm|ogg|mov|m4v)$/.test(nombre)) return "video";
    if (mime.startsWith("audio/") || /\.(mp3|wav|ogg|m4a|aac)$/.test(nombre)) return "audio";
    return "archivo";
}

// Crea un bloque de respaldo cuando la miniatura no puede cargarse.
function crearFallbackAdjunto(texto = "Vista previa no disponible") {
    const icono = document.createElement("span");
    icono.className = "file-icon";
    icono.textContent = texto;
    return icono;
}

// Construye la previsualizacion del adjunto dentro del historial del chat.
function crearVistaAdjunto(mensaje) {
    const tarjeta = document.createElement("div");
    const urlDirecta = mensaje.archivo_ruta || "";
    const urlPreview = urlDirecta || `download.php?mensaje_id=${encodeURIComponent(mensaje.id)}&preview=1`;
    const urlDescarga = `download.php?mensaje_id=${encodeURIComponent(mensaje.id)}`;
    const tipo = tipoVisualAdjunto(mensaje);

    tarjeta.className = `attachment-card ${tipo}`;

    if (tipo === "imagen") {
        const imagen = document.createElement("img");
        imagen.src = urlPreview;
        imagen.alt = "";
        imagen.loading = "lazy";
        imagen.addEventListener("error", () => imagen.replaceWith(crearFallbackAdjunto()));
        tarjeta.appendChild(imagen);
    } else if (tipo === "video") {
        const video = document.createElement("video");
        video.src = urlPreview;
        video.controls = true;
        video.preload = "metadata";
        video.addEventListener("error", () => video.replaceWith(crearFallbackAdjunto()));
        tarjeta.appendChild(video);
    } else if (tipo === "audio") {
        const audio = document.createElement("audio");
        audio.src = urlPreview;
        audio.controls = true;
        audio.addEventListener("error", () => audio.replaceWith(crearFallbackAdjunto()));
        tarjeta.appendChild(audio);
    } else {
        tarjeta.appendChild(crearFallbackAdjunto("FILE"));
    }

    const detalle = document.createElement("div");
    const nombre = document.createElement("strong");
    const descarga = document.createElement("a");

    detalle.className = "attachment-detail";
    nombre.textContent = mensaje.archivo_nombre;
    descarga.href = urlDescarga;
    descarga.textContent = `Descargar ${formatoTamano(mensaje.archivo_tamano)}`;
    descarga.setAttribute("download", mensaje.archivo_nombre);

    detalle.append(nombre, descarga);
    tarjeta.appendChild(detalle);

    return tarjeta;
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
    const archivo = ui.fileInput.files[0] || null;
    if (!contenido && !archivo) return;

    if (archivo && archivo.size > maximoAdjunto()) {
        alerta("error", "Archivo demasiado grande", "El tamano maximo permitido es 1GB.");
        return;
    }

    ui.sendBtn.disabled = true;
    const res = await post("crear_mensaje", { conversacion_id: estado.chatActivo.id, contenido, archivo });
    ui.sendBtn.disabled = false;

    if (!res.ok) {
        alerta("error", "No se envio el mensaje", res.mensaje);
        return;
    }

    ui.messageInput.value = "";
    limpiarAdjunto();
    estado.ultimoMensajeId = null;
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
    estado.ultimoMensajeId = null;
    ui.chatTitle.textContent = "Selecciona un chat";
    ui.chatSubtitle.textContent = "Abre una conversacion para ver el historial.";
    ui.messages.innerHTML = "<div class='empty-state'><strong>Sin chat activo</strong><span>Busca un correo o selecciona una conversacion existente.</span></div>";
    ui.messageInput.disabled = true;
    ui.sendBtn.disabled = true;
    ui.attachBtn.disabled = true;
    limpiarAdjunto();
    ui.deleteChatBtn.classList.add("hidden");
    await listarChats();
}

// Abre el selector nativo para escoger archivos del dispositivo local.
function seleccionarAdjunto() {
    if (!estado.chatActivo) return;
    ui.fileInput.click();
}

// Muestra una tarjeta compacta con el archivo seleccionado antes de enviarlo.
function pintarAdjuntoSeleccionado() {
    const archivo = ui.fileInput.files[0];
    ui.attachmentPreview.innerHTML = "";

    if (!archivo) {
        ui.attachmentPreview.classList.add("hidden");
        return;
    }

    if (archivo.size > maximoAdjunto()) {
        limpiarAdjunto();
        alerta("error", "Archivo demasiado grande", "Selecciona un archivo de 1GB o menos.");
        return;
    }

    if (estado.adjuntoUrl) {
        URL.revokeObjectURL(estado.adjuntoUrl);
        estado.adjuntoUrl = null;
    }

    const encabezado = document.createElement("div");
    const info = document.createElement("div");
    const miniatura = document.createElement(archivo.type.startsWith("image/") ? "img" : "span");
    const copia = document.createElement("div");
    const quitar = document.createElement("button");

    encabezado.className = "attachment-heading";
    encabezado.innerHTML = "<strong>Adjuntar</strong><span>Adjunto listo para enviar</span>";

    info.className = "selected-file";
    copia.className = "selected-file-copy";
    copia.innerHTML = `<strong>${escapar(archivo.name)}</strong><span>${archivo.type.startsWith("image/") ? "Imagen seleccionada" : archivo.type.startsWith("video/") ? "Video seleccionado" : "Archivo seleccionado"} - ${formatoTamano(archivo.size)}</span>`;

    if (archivo.type.startsWith("image/")) {
        estado.adjuntoUrl = URL.createObjectURL(archivo);
        miniatura.className = "selected-thumb";
        miniatura.src = estado.adjuntoUrl;
        miniatura.alt = archivo.name;
    } else {
        miniatura.className = "selected-thumb";
        miniatura.textContent = archivo.type.startsWith("video/") ? "VIDEO" : "FILE";
    }

    quitar.type = "button";
    quitar.textContent = "Quitar";
    quitar.addEventListener("click", limpiarAdjunto);

    info.append(miniatura, copia, quitar);
    ui.attachmentPreview.append(encabezado, info);
    ui.attachmentPreview.classList.remove("hidden");
}

// Limpia el archivo seleccionado y oculta su vista previa.
function limpiarAdjunto() {
    if (estado.adjuntoUrl) {
        URL.revokeObjectURL(estado.adjuntoUrl);
        estado.adjuntoUrl = null;
    }

    ui.fileInput.value = "";
    ui.attachmentPreview.innerHTML = "";
    ui.attachmentPreview.classList.add("hidden");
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
ui.attachBtn.addEventListener("click", seleccionarAdjunto);
ui.fileInput.addEventListener("change", pintarAdjuntoSeleccionado);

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
    reiniciarPanelChat();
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
    reiniciarPanelChat();
    pintarSesion();
    await listarChats();
    iniciarActualizacion();
});

// Cierra sesion y regresa a la pantalla de acceso.
ui.logoutBtn.addEventListener("click", async () => {
    await post("logout");
    estado.usuario = null;
    clearInterval(estado.intervalo);
    reiniciarPanelChat();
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






