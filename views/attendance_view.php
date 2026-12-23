<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/Session.php';

Api\Session::start();
if (!Api\Session::isKiosk()) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de Asistencia - SER</title>
    <link rel="shortcut icon" href="../static/img/favicon.png" type="image/png">
    <link rel="stylesheet" href="../static/vendor/materialize/materialize.min.css">
    <link rel="stylesheet" href="../static/vendor/material-icons/material-icons.css">
    <link rel="stylesheet" href="../static/css/main_attendance_view.css?v=5">
</head>
<body>
    <header class="kiosk-header">
        <div class="kiosk-brand">
            <img src="../static/img/logo_ser.png" alt="Logotipo SER" class="kiosk-logo">
            <div>
                <div class="kiosk-title">Registro de Asistencia</div>
                <div class="kiosk-subtitle">Consultorio de Medicina Alternativa SER</div>
            </div>
        </div>
        <div class="kiosk-clock" aria-live="off">
            <div id="clockTime" class="clock-time">--:--</div>
            <div id="clockDate" class="clock-date"></div>
        </div>
    </header>

    <main class="kiosk-main">
        <div id="loaderMessage" class="alert alert-info">
            <span class="spinner-border"></span>Preparando la cámara, espere un momento...
        </div>

        <div class="row kiosk-row">
            <!-- Paso 1: cámara -->
            <section class="col s12 l6">
                <div class="card kiosk-card">
                    <h2 class="step-title"><span class="step-number">1</span>Mire a la cámara</h2>
                    <div class="camera-frame" id="videoContainer">
                        <video id="videoElement" autoplay muted playsinline></video>
                        <div class="face-overlay"></div>
                    </div>
                    <p class="camera-tip">
                        <i class="material-icons">lightbulb_outline</i>
                        Ponga su cara dentro del óvalo, con buena luz de frente.
                    </p>
                </div>
            </section>

            <!-- Paso 2: movimiento -->
            <section class="col s12 l6">
                <div class="card kiosk-card">
                    <h2 class="step-title"><span class="step-number">2</span>Toque lo que va a registrar</h2>
                    <div class="movement-list">
                        <button class="btn movement-btn btn-movement mov-entrada" data-type="Entrada" disabled>
                            <i class="material-icons">wb_sunny</i>
                            <span class="movement-text"><strong>Entrada</strong><small>Al llegar</small></span>
                        </button>
                        <button class="btn movement-btn btn-movement mov-salida-comida" data-type="Salida Comida" disabled>
                            <i class="material-icons">restaurant</i>
                            <span class="movement-text"><strong>Salida a comer</strong><small>Al salir a comer</small></span>
                        </button>
                        <button class="btn movement-btn btn-movement mov-regreso-comida" data-type="Regreso Comida" disabled>
                            <i class="material-icons">work</i>
                            <span class="movement-text"><strong>Regreso de comer</strong><small>Al volver de comer</small></span>
                        </button>
                        <button class="btn movement-btn btn-movement mov-salida" data-type="Salida" disabled>
                            <i class="material-icons">home</i>
                            <span class="movement-text"><strong>Salida</strong><small>Al terminar su día</small></span>
                        </button>
                    </div>
                    <div id="statusMessage" role="status" aria-live="assertive"></div>
                </div>
            </section>
        </div>
    </main>

    <footer class="kiosk-footer">
        <details class="admin-close">
            <summary><i class="material-icons">lock_outline</i> Cerrar registro (solo administrador)</summary>
            <form action="logout.php" method="post" class="admin-form">
                <input type="password" name="pass" id="pass" placeholder="Contraseña del kiosco" autocomplete="off" required>
                <button type="submit" class="btn red darken-3">Cerrar registro</button>
            </form>
        </details>
    </footer>

    <script src="../Models/face-api.js/dist/face-api.min.js"></script>
    <script src="../static/js/biometrics.js?v=8"></script>
    <script>
        // Reloj grande: ayuda a confirmar la hora que se registra.
        function updateClock() {
            const now = new Date();
            document.getElementById('clockTime').textContent =
                now.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
            const date = now.toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long' });
            document.getElementById('clockDate').textContent = date.charAt(0).toUpperCase() + date.slice(1);
        }
        updateClock();
        setInterval(updateClock, 1000);

        document.addEventListener("DOMContentLoaded", async () => {
            const video = document.getElementById('videoElement');
            const btnsMovement = document.querySelectorAll('.btn-movement');
            const statusMessage = document.getElementById('statusMessage');
            const loaderMessage = document.getElementById('loaderMessage');

            let inactivityTimeout;
            const INACTIVITY_TIME = 120000; // 2 minutos
            let isCameraActive = true;

            function stopCamera() {
                if (video.srcObject) {
                    const stream = video.srcObject;
                    const tracks = stream.getTracks();
                    tracks.forEach(track => track.stop());
                    video.srcObject = null;
                }
                isCameraActive = false;
                document.getElementById('videoContainer').classList.remove('active-camera');
                btnsMovement.forEach(btn => btn.disabled = true);
                showReactivationOverlay();
            }

            async function restartCamera() {
                hideReactivationOverlay();
                loaderMessage.style.display = 'block';
                loaderMessage.className = "alert alert-info";
                loaderMessage.innerText = "Reactivando cámara...";
                
                const streamStarted = await startVideo(video);
                if (streamStarted) {
                    loaderMessage.style.display = 'none';
                    btnsMovement.forEach(btn => btn.disabled = false);
                    document.getElementById('videoContainer').classList.add('active-camera');
                    isCameraActive = true;
                    resetInactivityTimer();
                } else {
                    loaderMessage.className = "alert alert-danger";
                    loaderMessage.innerText = "No se pudo reactivar la cámara.";
                }
            }

            function resetInactivityTimer() {
                clearTimeout(inactivityTimeout);
                if (isCameraActive) {
                    inactivityTimeout = setTimeout(stopCamera, INACTIVITY_TIME);
                }
            }

            function showReactivationOverlay() {
                let overlay = document.getElementById('cameraReactivationOverlay');
                if (!overlay) {
                    overlay = document.createElement('div');
                    overlay.id = 'cameraReactivationOverlay';
                    overlay.className = 'reactivation-overlay';
                    overlay.innerHTML = `
                        <i class="material-icons">videocam_off</i>
                        <strong>Cámara en pausa</strong>
                        <span>Toque aquí para encenderla</span>
                    `;
                    overlay.addEventListener('click', restartCamera);
                    document.getElementById('videoContainer').appendChild(overlay);
                } else {
                    overlay.style.display = 'flex';
                }
            }

            function hideReactivationOverlay() {
                const overlay = document.getElementById('cameraReactivationOverlay');
                if (overlay) {
                    overlay.style.display = 'none';
                }
            }

            // Registrar eventos de interacción del usuario para resetear el temporizador
            const activityEvents = ['mousemove', 'mousedown', 'keypress', 'touchstart', 'scroll'];
            activityEvents.forEach(eventName => {
                document.addEventListener(eventName, resetInactivityTimer, true);
            });

            try {
                await loadModels();
                const streamStarted = await startVideo(video);
                
                if (streamStarted) {
                    loaderMessage.style.display = 'none';
                    btnsMovement.forEach(btn => btn.disabled = false);
                    document.getElementById('videoContainer').classList.add('active-camera');
                    resetInactivityTimer();
                } else {
                    loaderMessage.className = "alert alert-danger";
                    loaderMessage.innerText = "No se puede continuar sin acceso a la cámara.";
                }
            } catch (err) {
                loaderMessage.className = "alert alert-danger";
                loaderMessage.innerText = "Error al inicializar el módulo biométrico.";
            }

            btnsMovement.forEach(btn => {
                btn.addEventListener('click', async (e) => {
                    resetInactivityTimer();
                    // currentTarget: el clic puede caer en el ícono dentro del botón.
                    const button = e.currentTarget;
                    const type = button.getAttribute('data-type');
                    await verifyAndRegisterAttendance(video, type, button, statusMessage);
                });
            });
        });
    </script>
</body>
</html>
