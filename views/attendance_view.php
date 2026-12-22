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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../static/css/main_attendance_view.css?v=2">
</head>
<body>
    <div class="main-wrapper">
        <div class="split-card">

            <!-- Left: Branding -->
            <div class="brand-col">
                <div class="brand-decoration"></div>
                <img src="../static/img/logo_ser.png" alt="SER" class="brand-logo">
                <div class="brand-subtitle">Control de Asistencia Facial</div>

                    <div class="mt-4">
                        <form action="logout.php" method="post">
                            <input type="password" name="pass" id="pass" placeholder="Ingrese contraseña para cerrar registro de asistencia" class="form-control mb-2" required>
                            <button type="submit" class="btn btn-danger action-btn btn-logout" data-type="Cerrar Sesión">
                                Cerrar Registro de Asistencia
                            </button>
                        </form>
                    </div>
            </div>

            <!-- Right: Verification Interface -->
            <div class="content-col">
                <div class="content-panel">
                    <h4>Verificación de asistencia</h4>

                    <div id="loaderMessage" class="alert alert-info mb-3">
                        Iniciando cámara y cargando modelos de inteligencia artificial...
                    </div>

                    <div class="d-flex justify-content-center mb-3">
                        <div class="video-container" id="videoContainer">
                            <video id="videoElement" autoplay muted playsinline></video>
                            <div class="face-overlay"></div>
                        </div>
                    </div>

                    <div class="movement-label">Seleccione su movimiento:</div>
                    <div class="btn-grid mb-3">
                        <button class="btn btn-success action-btn btn-movement" data-type="Entrada" disabled>
                            Entrada
                        </button>
                        <button class="btn btn-danger action-btn btn-movement" data-type="Salida" disabled>
                            Salida
                        </button>
                    </div>
                    <div class="btn-grid mt-5">
                        <button class="btn btn-warning action-btn btn-movement text-white" data-type="Salida Comida" disabled>
                            Salida Comida
                        </button>
                        <button class="btn btn-info action-btn btn-movement text-white" data-type="Regreso Comida" disabled>
                            Regreso Comida
                        </button>
                        
                    </div>

                    <div id="statusMessage" class="mt-2" style="min-height: 44px;"></div>
                </div>
            </div>

        </div>
    </div>

    <script src="../Models/face-api.js/dist/face-api.min.js"></script>
    <script src="../static/js/biometrics.js?v=6"></script>
    <script>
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
                        <i class="bi bi-camera-video-fill"></i>
                        <h6 class="mb-1">Cámara Inactiva por Inactividad</h6>
                        <small class="text-white-50">Haga clic aquí para reactivar</small>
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
                    const type = e.target.getAttribute('data-type');
                    await verifyAndRegisterAttendance(video, type, e.target, statusMessage);
                });
            });
        });
    </script>
</body>
</html>
