<?php
// Inicia la sesion para que la interfaz pueda mostrar datos del usuario si ya inicio sesion.
session_start();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Mensajeria</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/styles.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <!-- Contenedor principal de la aplicacion de mensajeria. -->
    <main class="app-shell">
        <!-- Pantalla de autenticacion para crear cuenta o iniciar sesion. -->
        <section class="auth-view" id="authView">
            <div class="auth-panel">
                <div class="brand-block">
                    <span class="brand-mark">M</span>
                    <div>
                        <h1>Mensajeria</h1>
                        <p>Chats directos por cuenta y correo electronico.</p>
                    </div>
                </div>

                <div class="auth-tabs" role="tablist">
                    <button class="auth-tab active" id="loginTab" type="button">Iniciar sesion</button>
                    <button class="auth-tab" id="registerTab" type="button">Crear cuenta</button>
                </div>

                <form class="auth-form" id="loginForm">
                    <label>Correo electronico
                        <input type="email" name="correo" placeholder="tu@correo.com" required>
                    </label>
                    <label>Contrasena
                        <input type="password" name="clave" placeholder="Minimo 6 caracteres" required>
                    </label>
                    <button class="primary-btn" type="submit">Entrar</button>
                </form>

                <form class="auth-form hidden" id="registerForm">
                    <label>Nombre
                        <input type="text" name="nombre" placeholder="Tu nombre" required>
                    </label>
                    <label>Correo electronico
                        <input type="email" name="correo" placeholder="tu@correo.com" required>
                    </label>
                    <label>Contrasena
                        <input type="password" name="clave" placeholder="Minimo 6 caracteres" required>
                    </label>
                    <button class="primary-btn" type="submit">Crear cuenta</button>
                </form>
            </div>
        </section>

        <!-- Interfaz compacta tipo Messenger/Instagram para gestionar chats y mensajes. -->
        <section class="chat-view hidden" id="chatView">
            <aside class="sidebar">
                <header class="sidebar-header">
                    <div class="profile-pill">
                        <span class="avatar" id="userInitial">U</span>
                        <div>
                            <strong id="userName">Usuario</strong>
                            <small id="userEmail">correo</small>
                        </div>
                    </div>
                    <div class="header-actions">
                        <button class="icon-btn" id="themeBtn" type="button" title="Cambiar tema">◐</button>
                        <button class="icon-btn danger" id="logoutBtn" type="button" title="Cerrar sesion">⎋</button>
                    </div>
                </header>

                <div class="search-box">
                    <label for="emailSearch">Correo electronico</label>
                    <div class="search-row">
                        <input id="emailSearch" type="email" placeholder="Buscar contacto por correo">
                        <button id="searchBtn" type="button">Buscar</button>
                    </div>
                    <div class="results" id="searchResults"></div>
                </div>

                <nav class="chat-list" id="chatList" aria-label="Listado de chats"></nav>
            </aside>

            <section class="conversation">
                <header class="conversation-header">
                    <div>
                        <h2 id="chatTitle">Selecciona un chat</h2>
                        <p id="chatSubtitle">Abre una conversacion para ver el historial.</p>
                    </div>
                    <button class="ghost-btn hidden" id="deleteChatBtn" type="button">Eliminar chat</button>
                </header>

                <div class="messages" id="messages">
                    <div class="empty-state">
                        <strong>Sin chat activo</strong>
                        <span>Busca un correo o selecciona una conversacion existente.</span>
                    </div>
                </div>

                <footer class="composer-panel">
                    <div class="attachment-preview hidden" id="attachmentPreview"></div>
                    <form class="composer" id="messageForm">
                        <input class="file-input" id="fileInput" type="file" accept="image/*,video/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.rar,.7z,audio/*">
                        <button class="attach-btn" id="attachBtn" type="button" title="Adjuntar archivo" disabled>+</button>
                        <input id="messageInput" type="text" placeholder="Escribe un mensaje..." autocomplete="off" disabled>
                        <button type="submit" disabled id="sendBtn">Enviar</button>
                    </form>
                </footer>
            </section>
        </section>
    </main>

    <script src="assets/app.js"></script>
</body>
</html>
